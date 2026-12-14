<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Instructor;
use App\Models\Quiz;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * 14 Dec 2026: the admin quiz list shows the newest first and can be searched,
 * and a "Page Expired" (419) sends the person back to try again instead of
 * stopping on an error page.
 */
class QuizListAndExpiredPageTest extends TestCase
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

    public function test_admin_quiz_list_is_newest_first_and_searchable(): void
    {
        $admin = $this->person(Role::ADMIN, 'Admin');
        $teacher = $this->person(Role::INSTRUCTOR, 'Teacher');
        $instructor = Instructor::create(['user_id' => $teacher->id, 'is_verified' => true]);
        $category = CourseCategory::first() ?? CourseCategory::create(['name' => 'Test category', 'slug' => 'test-category-'.uniqid()]);
        $course = Course::create(['title' => 'Aaa first course '.uniqid(), 'slug' => 'q-'.uniqid(), 'category_id' => $category->id,
            'price' => 0, 'status' => 'published', 'instructor_id' => $instructor->id, 'duration_weeks' => 12]);

        $old = Quiz::create(['course_id' => $course->id, 'title' => 'Old quiz '.uniqid(), 'quiz_type' => 'Graded', 'passing_score' => 50, 'is_published' => true]);
        $old->forceFill(['created_at' => now()->addYears(5)->subDay()])->save();
        $new = Quiz::create(['course_id' => $course->id, 'title' => 'Fresh exam '.uniqid(), 'quiz_type' => 'Graded', 'passing_score' => 50,
            'is_published' => true, 'exam_mode' => true, 'available_from' => now()->addYears(5)->setTime(18, 0)]);
        $new->forceFill(['created_at' => now()->addYears(5)])->save();

        $page = $this->actingAs($admin)->get(route('instructor.quizzes.index'))->assertOk();
        $page->assertSeeInOrder([$new->title, $old->title])->assertSee('Exam, opens')->assertSee('Added');

        $this->actingAs($admin)->get(route('instructor.quizzes.index', ['q' => $new->title]))
            ->assertOk()->assertSee($new->title)->assertDontSee($old->title);

        $this->actingAs($admin)->get(route('instructor.quizzes.index', ['q' => 'no-such-quiz-zzz']))
            ->assertOk()->assertSee('No quizzes match');
    }

    public function test_page_expired_goes_back_with_a_note_and_without_the_password(): void
    {
        Route::middleware('web')->post('/_test/expired', fn () => abort(419));

        $this->from('/login')
            ->post('/_test/expired', ['email' => 'student@example.com', 'password' => 'secret-pass'])
            ->assertRedirect('/login')
            ->assertSessionHas('warning')
            ->assertSessionHasInput('email', 'student@example.com')
            ->assertSessionMissing('_old_input.password');

        // The login form posts to its own address: back to /login, not home.
        Route::middleware('web')->post('/_test/form', fn () => abort(419));
        $this->from('/_test/form')->post('/_test/form', ['email' => 'a@example.com'])
            ->assertRedirect('/_test/form')->assertSessionHas('warning');

        // An app or script asking for JSON still gets the plain 419.
        $this->postJson('/_test/expired')->assertStatus(419);
    }
}
