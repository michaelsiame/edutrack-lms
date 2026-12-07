<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Module;
use App\Models\ModuleMark;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Students taught in class (8 Dec 2026): the course's instructor or an admin
 * types one mark per module on the mark sheet; the final grade is the average
 * once every module has a mark, and the transcript lists the module marks.
 */
class MarkSheetTest extends TestCase
{
    use DatabaseTransactions;

    private function person(int $role, string $name): User
    {
        DB::table('roles')->insertOrIgnore(['id' => $role, 'role_name' => $name]);
        $user = User::create(['username' => strtolower($name).uniqid(), 'email' => strtolower($name).'-'.uniqid().'@example.com',
            'first_name' => $name, 'last_name' => 'Test', 'password_hash' => bcrypt('x'), 'status' => 'active', 'email_verified' => true]);
        UserRole::create(['user_id' => $user->id, 'role_id' => $role]);

        return $user;
    }

    /** A course with three modules, its instructor, and one in-person student. */
    private function classroom(): array
    {
        $teacher = $this->person(Role::INSTRUCTOR, 'Teacher');
        $instructor = Instructor::create(['user_id' => $teacher->id, 'is_verified' => true]);
        $category = CourseCategory::first() ?? CourseCategory::create(['name' => 'Test category', 'slug' => 'test-category-'.uniqid()]);
        $course = Course::create(['title' => 'Marked in class '.uniqid(), 'slug' => 'marked-'.uniqid(), 'category_id' => $category->id,
            'price' => 0, 'status' => 'published', 'instructor_id' => $instructor->id, 'duration_weeks' => 12]);
        $modules = collect([1, 2, 3])->map(fn ($i) => Module::create(['course_id' => $course->id, 'title' => "Module $i", 'display_order' => $i]));

        return [$teacher, $course, $modules, $this->enrol($course)];
    }

    private function enrol(Course $course): Enrollment
    {
        $user = $this->person(Role::STUDENT, 'Learner');
        $student = Student::create(['user_id' => $user->id, 'student_number' => 'M'.uniqid(), 'enrollment_date' => now()]);

        return Enrollment::create(['user_id' => $user->id, 'student_id' => $student->id, 'course_id' => $course->id,
            'enrolled_at' => now(), 'enrollment_status' => 'Enrolled', 'payment_status' => 'completed', 'amount_paid' => 0, 'mode' => 'in_person']);
    }

    private function marks(Enrollment $e, $modules, array $scores): array
    {
        return ['marks' => [$e->id => $modules->pluck('id')->combine($scores)->all()]];
    }

    public function test_the_grade_is_the_average_once_every_module_has_a_mark(): void
    {
        [$teacher, $course, $modules, $enrolment] = $this->classroom();

        $this->actingAs($teacher)->get(route('instructor.courses.marks', $course))->assertOk()->assertSee('Module 2')->assertSee('Not marked');

        // Two of three marked: no grade yet
        $this->actingAs($teacher)->post(route('instructor.courses.marks.update', $course), $this->marks($enrolment, $modules, [80, 70, '']))
            ->assertRedirect()->assertSessionHas('success', 'Marks saved.');
        $this->assertNull($enrolment->fresh()->final_grade);
        $this->actingAs($teacher)->get(route('instructor.courses.marks', $course))->assertSee('2 of 3 marked');

        // All three: the average, with its TEVETA grade
        $this->actingAs($teacher)->post(route('instructor.courses.marks.update', $course), $this->marks($enrolment, $modules, [80, 70, 60]));
        $this->assertEquals(70.0, (float) $enrolment->fresh()->final_grade);
        $this->actingAs($teacher)->get(route('instructor.courses.marks', $course))->assertSee('70%')->assertSee('Merit');
        $this->assertSame(3, ModuleMark::where('enrollment_id', $enrolment->id)->count());
    }

    public function test_marks_out_of_range_are_refused_and_nothing_is_saved(): void
    {
        [$teacher, $course, $modules, $enrolment] = $this->classroom();

        $this->actingAs($teacher)->post(route('instructor.courses.marks.update', $course), $this->marks($enrolment, $modules, [80, 120, 60]))
            ->assertSessionHasErrors();
        $this->assertSame(0, ModuleMark::where('enrollment_id', $enrolment->id)->count());
    }

    public function test_only_admins_and_the_course_instructor_can_enter_marks(): void
    {
        [, $course, $modules, $enrolment] = $this->classroom();
        $stranger = $this->person(Role::INSTRUCTOR, 'Other');
        Instructor::create(['user_id' => $stranger->id, 'is_verified' => true]);

        $this->actingAs($stranger)->get(route('instructor.courses.marks', $course))->assertForbidden();
        $this->actingAs($stranger)->post(route('instructor.courses.marks.update', $course), $this->marks($enrolment, $modules, [90, 90, 90]))->assertForbidden();
        $this->actingAs($enrolment->user)->get(route('instructor.courses.marks', $course))->assertForbidden();

        $admin = $this->person(Role::ADMIN, 'Admin');
        $this->actingAs($admin)->post(route('instructor.courses.marks.update', $course), $this->marks($enrolment, $modules, [90, 90, 90]))->assertRedirect();
        $this->assertEquals(90.0, (float) $enrolment->fresh()->final_grade);
    }

    public function test_a_student_on_another_course_cannot_be_marked_through_this_sheet(): void
    {
        [$teacher, $course, $modules] = $this->classroom();
        [, , , $elsewhere] = $this->classroom();

        $this->actingAs($teacher)->post(route('instructor.courses.marks.update', $course), $this->marks($elsewhere, $modules, [10, 10, 10]));
        $this->assertSame(0, ModuleMark::where('enrollment_id', $elsewhere->id)->count());
    }

    public function test_saving_the_sheet_keeps_a_grade_the_office_typed_for_an_unmarked_student(): void
    {
        [$teacher, $course, $modules, $enrolment] = $this->classroom();
        $enrolment->update(['final_grade' => 77]);
        $other = $this->enrol($course);

        $this->actingAs($teacher)->post(route('instructor.courses.marks.update', $course), ['marks' => [
            $enrolment->id => $modules->pluck('id')->mapWithKeys(fn ($id) => [$id => ''])->all(),
            $other->id => $modules->pluck('id')->combine([50, 60, 70])->all(),
        ]]);

        $this->assertEquals(77.0, (float) $enrolment->fresh()->final_grade);
        $this->assertEquals(60.0, (float) $other->fresh()->final_grade);
    }

    public function test_no_certificate_while_modules_are_still_unmarked(): void
    {
        [$teacher, $course, $modules, $enrolment] = $this->classroom();
        $enrolment->update(['enrollment_status' => 'Completed', 'certificate_blocked' => false]);
        $this->actingAs($teacher)->post(route('instructor.courses.marks.update', $course), $this->marks($enrolment, $modules, [80, 70, '']));

        $this->assertNull((new CertificateService())->issueCertificate($enrolment->fresh()));
        $this->assertNull($enrolment->fresh()->certificate);
    }

    public function test_the_office_downloads_a_transcript_that_lists_the_module_marks(): void
    {
        [$teacher, $course, $modules, $enrolment] = $this->classroom();
        $this->actingAs($teacher)->post(route('instructor.courses.marks.update', $course), $this->marks($enrolment, $modules, [80, 70, 60]));

        $admin = $this->person(Role::ADMIN, 'Admin');
        $response = $this->actingAs($admin)->get(route('admin.users.transcript', $enrolment->user));
        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());

        // The rows behind the PDF: one per module with its mark and grade, not lesson progress
        $data = (new class extends \App\Http\Controllers\Student\TranscriptController {
            public function data($u) { return $this->buildTranscriptData($u); }
        })->data($enrolment->user);
        $rows = collect($data['enrollments'])->firstWhere('course_title', $course->title)['assessments'];
        $this->assertSame(['80%', '70%', '60%'], array_column($rows, 'percentage'));
        $this->assertSame(['Merit', 'Merit', 'Credit'], array_column($rows, 'grade'));

        // Students cannot open the office's download
        $this->actingAs($enrolment->user)->get(route('admin.users.transcript', $admin))->assertForbidden();
    }
}
