<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Standards 18.1: pressing Submit twice, or sending again after a slow upload, gives one attempt,
 * and the upload form gets answers it can show on the page.
 */
class AssignmentSubmitTest extends TestCase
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

    private function setUpAssignment(): array
    {
        $teacher = $this->person(Role::INSTRUCTOR, 'Teacher');
        $instructor = Instructor::create(['user_id' => $teacher->id, 'is_verified' => true]);
        $category = CourseCategory::first() ?? CourseCategory::create(['name' => 'Test category', 'slug' => 'test-category-'.uniqid()]);
        $course = Course::create(['title' => 'Work course '.uniqid(), 'slug' => 'work-'.uniqid(), 'category_id' => $category->id,
            'price' => 0, 'status' => 'published', 'instructor_id' => $instructor->id, 'duration_weeks' => 12]);

        $user = $this->person(Role::STUDENT, 'Learner');
        $student = Student::create(['user_id' => $user->id, 'student_number' => 'A'.uniqid(), 'enrollment_date' => now()]);
        Enrollment::create(['user_id' => $user->id, 'student_id' => $student->id, 'course_id' => $course->id,
            'enrolled_at' => now(), 'enrollment_status' => 'Enrolled', 'payment_status' => 'completed', 'amount_paid' => 0, 'mode' => 'in_person']);

        $assignment = Assignment::create(['course_id' => $course->id, 'title' => 'Letter in Word', 'max_points' => 100,
            'passing_points' => 50, 'due_date' => now()->addWeek(), 'allow_late_submission' => true]);

        return [$user, $student, $course, $assignment];
    }

    public function test_pressing_submit_twice_gives_one_attempt(): void
    {
        Storage::fake('local');
        [$user, $student, $course, $assignment] = $this->setUpAssignment();
        $url = route('student.assignments.submit', [$course, $assignment]);

        $this->actingAs($user)->post($url, ['submission_file' => UploadedFile::fake()->createWithContent('letter.pdf', "%PDF-1.4\nDear Sir, first letter")])
            ->assertRedirect(route('student.assignments.show', [$course, $assignment]))
            ->assertSessionHas('assignment_done', 'Your work was received. Your teacher will mark it.');

        $this->actingAs($user)->post($url, ['submission_file' => UploadedFile::fake()->createWithContent('letter.pdf', "%PDF-1.4\nDear Sir, first letter")])
            ->assertSessionHas('assignment_done', 'Your work was already received. Nothing was sent twice.');

        $this->assertSame(1, AssignmentSubmission::where('assignment_id', $assignment->id)->where('student_id', $student->id)->count());

        // A different file is a real new attempt.
        $this->actingAs($user)->post($url, ['submission_file' => UploadedFile::fake()->createWithContent('letter.pdf', "%PDF-1.4\nDear Sir, corrected letter")]);
        $this->assertSame(2, AssignmentSubmission::where('assignment_id', $assignment->id)->where('student_id', $student->id)->count());
    }

    public function test_the_upload_form_gets_json_it_can_show(): void
    {
        Storage::fake('local');
        [$user, , $course, $assignment] = $this->setUpAssignment();
        $url = route('student.assignments.submit', [$course, $assignment]);
        $headers = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

        $this->actingAs($user)->post($url, [], $headers)
            ->assertStatus(422)->assertJson(['message' => 'Type your answer or attach a file, then press Submit.']);

        $this->actingAs($user)->post($url, ['submission_text' => 'Dear Sir'], $headers)
            ->assertOk()->assertJson(['redirect' => route('student.assignments.show', [$course, $assignment])]);
    }

    public function test_the_page_shows_the_real_size_limit_and_counts_the_upload(): void
    {
        [$user, , $course, $assignment] = $this->setUpAssignment();
        $assignment->update(['max_file_size_mb' => 10]);

        $this->actingAs($user)->get(route('student.assignments.show', [$course, $assignment]))
            ->assertOk()->assertSee('Largest file: 10 MB', false)->assertSee('data-upload-progress', false);
    }
}
