<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Payment;
use App\Models\RegistrationFee;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AccountMergeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 16 Dec 2026. The office used three screens per walk-in student, and a waived fee could only be typed as a
 * payment of the full K3,000, so takings counted money never received. And 7 people had 2 or 3 accounts.
 */
class DeskAndMergeTest extends TestCase
{
    use DatabaseTransactions;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        \Illuminate\Support\Facades\Mail::fake();
        $this->cash = DB::table('payment_methods')->where('method_name', 'Cash')->value('payment_method_id')
            ?? DB::table('payment_methods')->insertGetId(['method_name' => 'Cash', 'is_active' => 1]);
    }

    private function person(int $role, array $extra = []): User
    {
        DB::table('roles')->insertOrIgnore(['id' => $role, 'role_name' => 'Role '.$role]);
        $user = User::create($extra + ['username' => 'u'.uniqid(), 'email' => 'u-'.uniqid().'@example.com',
            'first_name' => 'Test', 'last_name' => 'Person'.uniqid(), 'phone' => '09'.random_int(60000000, 69999999),
            'password_hash' => bcrypt('Learn2026x'), 'status' => 'active', 'email_verified' => true]);
        UserRole::create(['user_id' => $user->id, 'role_id' => $role]);

        return $user;
    }

    private function course(float $price = 3000): Course
    {
        $instructor = Instructor::create(['user_id' => $this->person(Role::INSTRUCTOR)->id, 'is_verified' => true]);
        $category = CourseCategory::first() ?? CourseCategory::create(['name' => 'Test category', 'slug' => 'test-category-'.uniqid()]);

        return Course::create(['title' => 'Microsoft suite '.uniqid(), 'slug' => 'ms-'.uniqid(), 'category_id' => $category->id,
            'price' => $price, 'status' => 'published', 'instructor_id' => $instructor->id]);
    }

    private function desk(User $admin, array $fields)
    {
        return $this->actingAs($admin)->post('/admin/desk', $fields + [
            'mode' => 'in_person', 'funding_source' => 'self', 'registration' => 'paid', 'discount' => 'none',
            'payment_method_id' => $this->cash,
        ]);
    }

    public function test_a_walk_in_paying_k150_with_the_rest_waived_is_booked_as_k150_and_a_discount(): void
    {
        $admin = $this->person(Role::ADMIN);
        $course = $this->course(3000);

        $this->desk($admin, ['who' => 'new', 'first_name' => 'Nancy', 'last_name' => 'Hanjola'.uniqid(), 'phone' => '0966 101 202',
            'course_id' => $course->id, 'registration' => 'waived', 'amount' => 150, 'discount' => 'rest', 'discount_reason' => 'December promotion'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $user = User::where('phone_key', '966101202')->firstOrFail();
        $this->assertStringEndsWith('@nomail.edutrackzambia.com', $user->email);
        $this->assertFalse($user->hasRealEmail());

        $enrollment = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertEquals(150.0, (float) $enrollment->amount_paid);
        $this->assertEquals(2850.0, $enrollment->totalDiscounts());
        $this->assertSame('completed', $enrollment->payment_status);
        $this->assertFalse((bool) $enrollment->certificate_blocked);
        // Money received is K150 only, never K3,000.
        $this->assertEquals(150.0, (float) Payment::where('student_id', $user->student->id)->where('payment_status', 'Completed')->sum('amount'));
        $this->assertTrue(RegistrationFee::where('user_id', $user->id)->where('payment_status', 'completed')->exists());
    }

    public function test_the_done_page_shows_the_phone_and_password_to_hand_over(): void
    {
        $admin = $this->person(Role::ADMIN);
        $course = $this->course(1000);

        $response = $this->desk($admin, ['who' => 'new', 'first_name' => 'Chanda', 'last_name' => 'Phiri'.uniqid(), 'phone' => '0955 303 404',
            'email' => 'chanda'.uniqid().'@gmail.com', 'course_id' => $course->id, 'amount' => 400]);
        $this->followRedirects($response)->assertOk()->assertSee('095 530 3404')->assertSee('Password')->assertSee('K600.00');
    }

    public function test_a_new_desk_student_whose_phone_already_has_an_account_is_stopped(): void
    {
        $admin = $this->person(Role::ADMIN);
        $this->person(Role::STUDENT, ['phone' => '0977 444 555']);

        $this->from('/admin/desk')->desk($admin, ['who' => 'new', 'first_name' => 'Shine', 'last_name' => 'M', 'phone' => '+260977444555',
            'course_id' => $this->course()->id])->assertSessionHasErrors('phone');
        $this->assertSame(1, User::where('phone_key', '977444555')->count());
    }

    public function test_an_existing_student_is_enrolled_and_paying_part_leaves_a_balance(): void
    {
        $admin = $this->person(Role::ADMIN);
        $student = $this->person(Role::STUDENT);
        $course = $this->course(3000);

        $this->desk($admin, ['who' => 'existing', 'user_id' => $student->id, 'course_id' => $course->id, 'amount' => 1000])
            ->assertSessionHasNoErrors()->assertRedirect();

        $enrollment = Enrollment::where('user_id', $student->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertEquals(2000.0, $enrollment->balanceDue());
        $this->assertSame('partial', $enrollment->payment_status);
    }

    public function test_merging_moves_enrolments_and_payments_and_the_old_login_still_works(): void
    {
        $admin = $this->person(Role::ADMIN);
        $course = $this->course(3000);
        $keep = $this->person(Role::STUDENT, ['first_name' => 'Shine', 'last_name' => 'Munsanje', 'email' => 'kin-'.uniqid().'@gmail.com']);
        $spare = $this->person(Role::STUDENT, ['first_name' => 'Shine', 'last_name' => 'Munsanje', 'email' => 'mun-'.uniqid().'@gmail.com',
            'phone' => null, 'google_id' => 'g'.uniqid(), 'password_hash' => bcrypt('Spare2026x')]);

        // Both were enrolled in the same course: K150 on one, the rest waived on the other.
        $this->desk($admin, ['who' => 'existing', 'user_id' => $keep->id, 'course_id' => $course->id, 'amount' => 150])->assertSessionHasNoErrors();
        $this->desk($admin, ['who' => 'existing', 'user_id' => $spare->id, 'course_id' => $course->id, 'registration' => 'already', 'amount' => 0,
            'discount' => 'amount', 'discount_amount' => 2850, 'discount_reason' => 'Promotion'])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/admin/duplicates')->assertOk()->assertSee($spare->email);
        $this->actingAs($admin)->post('/admin/duplicates/merge', ['keep_id' => $keep->id, 'merge_ids' => [$spare->id]])
            ->assertRedirect('/admin/duplicates');

        $this->assertSoftDeleted('users', ['id' => $spare->id]);
        $this->assertSame($keep->id, User::withTrashed()->find($spare->id)->merged_into_id);
        $this->assertSame(1, Enrollment::where('course_id', $course->id)->whereIn('user_id', [$keep->id, $spare->id])->count());

        $enrollment = Enrollment::where('user_id', $keep->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertEquals(150.0, (float) $enrollment->amount_paid);
        $this->assertEquals(2850.0, $enrollment->totalDiscounts());
        $this->assertSame('completed', $enrollment->payment_status);
        $this->assertSame(1, Student::where('user_id', $keep->id)->count());
        $this->assertSame(0, Student::where('user_id', $spare->id)->count());
        $this->assertNotNull($keep->fresh()->google_id);

        $this->post('/logout');
        $this->post('/login', ['email' => $spare->email, 'password' => 'Spare2026x'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($keep->fresh());
    }

    /** The July graduates were marked paid and Completed by hand, with no payments: a merge must not undo that. */
    public function test_a_graduate_marked_paid_and_completed_by_hand_stays_so_after_a_merge(): void
    {
        $course = $this->course(2500);
        $real = $this->person(Role::STUDENT, ['first_name' => 'Protest', 'last_name' => 'Munsanje']);
        $grad = $this->person(Role::STUDENT, ['first_name' => 'Protest', 'last_name' => 'Munsanje', 'email' => 'p.'.uniqid().'@graduates.edutrackzambia.com']);
        $mk = fn (User $u, array $f) => Enrollment::create($f + ['user_id' => $u->id, 'student_id' => Student::create(['user_id' => $u->id,
            'student_number' => 'T'.uniqid(), 'enrollment_date' => now()])->id, 'course_id' => $course->id, 'enrolled_at' => now(), 'amount_paid' => 0]);
        $kept = $mk($real, ['enrollment_status' => 'Enrolled', 'payment_status' => 'pending', 'certificate_blocked' => true]);
        $mk($grad, ['enrollment_status' => 'Completed', 'payment_status' => 'completed', 'certificate_blocked' => false,
            'completion_date' => '2026-07-01', 'certificate_issued' => true, 'final_grade' => 80]);

        app(AccountMergeService::class)->merge($real, $grad);

        $kept->refresh();
        $this->assertSame('Completed', $kept->enrollment_status);
        $this->assertSame('completed', $kept->payment_status);
        $this->assertFalse((bool) $kept->certificate_blocked);
        $this->assertTrue((bool) $kept->certificate_issued);
        $this->assertNotNull($kept->completion_date);
    }

    public function test_staff_accounts_are_never_merged(): void
    {
        $admin = $this->person(Role::ADMIN);
        $other = $this->person(Role::STUDENT);

        $this->actingAs($admin)->post('/admin/duplicates/merge', ['keep_id' => $other->id, 'merge_ids' => [$admin->id]])
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted('users', ['id' => $admin->id]);
    }

    /** A new table that points at a person must be added to the merge, or merged people lose it. */
    public function test_every_table_that_points_at_a_person_is_covered_by_the_merge(): void
    {
        $db = DB::getDatabaseName();
        $columns = fn (string $col) => collect(DB::select('SELECT table_name AS t FROM information_schema.columns WHERE table_schema = ? AND column_name = ?', [$db, $col]))
            ->pluck('t')->map(fn ($t) => strtolower($t))->values()->all();

        $this->assertEqualsCanonicalizing(array_merge(AccountMergeService::USER_TABLES, ['students', 'enrollments']), $columns('user_id'));
        $this->assertEqualsCanonicalizing(AccountMergeService::STUDENT_TABLES, $columns('student_id'));
        $this->assertEqualsCanonicalizing(AccountMergeService::ENROLLMENT_TABLES, $columns('enrollment_id'));
    }
}
