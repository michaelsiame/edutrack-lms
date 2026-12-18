<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 18 Dec 2026: an exam arrived blank. The answers lived only on the student's phone, and when she
 * came back after the time limit the server marked 0%. Answers are now saved as she goes.
 */
class ExamAnswersSavedAsYouGoTest extends TestCase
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

    /** A free course, one student on it, and an exam with one choice question and one one-word question. */
    private function exam(array $quiz = []): array
    {
        $teacher = $this->person(Role::INSTRUCTOR, 'Teacher');
        $instructor = Instructor::create(['user_id' => $teacher->id, 'is_verified' => true]);
        $category = CourseCategory::first() ?? CourseCategory::create(['name' => 'Test category', 'slug' => 'test-category-'.uniqid()]);
        $course = Course::create(['title' => 'Exam course '.uniqid(), 'slug' => 'exam-'.uniqid(), 'category_id' => $category->id,
            'price' => 0, 'status' => 'published', 'instructor_id' => $instructor->id, 'duration_weeks' => 12]);

        $user = $this->person(Role::STUDENT, 'Learner');
        $student = Student::create(['user_id' => $user->id, 'student_number' => 'E'.uniqid(), 'enrollment_date' => now()]);
        Enrollment::create(['user_id' => $user->id, 'student_id' => $student->id, 'course_id' => $course->id,
            'enrolled_at' => now(), 'enrollment_status' => 'Enrolled', 'payment_status' => 'completed', 'amount_paid' => 0, 'mode' => 'in_person']);

        $exam = Quiz::create(array_merge(['course_id' => $course->id, 'title' => 'Word Examination', 'quiz_type' => 'Graded',
            'time_limit_minutes' => 90, 'max_attempts' => 1, 'passing_score' => 50, 'is_published' => true], $quiz));

        $choice = Question::create(['question_type' => 'Multiple Choice', 'question_text' => 'Which copies formatting?', 'points' => 2]);
        $right = QuestionOption::create(['question_id' => $choice->question_id, 'option_text' => 'Format Painter', 'is_correct' => true, 'display_order' => 1]);
        QuestionOption::create(['question_id' => $choice->question_id, 'option_text' => 'Word Count', 'is_correct' => false, 'display_order' => 2]);
        $word = Question::create(['question_type' => 'Short Answer', 'question_text' => 'The space at the page edge?', 'points' => 3, 'correct_answer' => 'Margin']);
        $exam->questions()->attach($choice->question_id, ['display_order' => 1]);
        $exam->questions()->attach($word->question_id, ['display_order' => 2]);

        $this->teacher = $teacher;

        return [$user, $student, $exam, $choice, $right, $word];
    }

    private ?User $teacher = null;

    private function startedAttempt(Student $student, Quiz $exam, int $minutesAgo): QuizAttempt
    {
        return QuizAttempt::create(['quiz_id' => $exam->id, 'student_id' => $student->id, 'attempt_number' => 1,
            'started_at' => now()->subMinutes($minutesAgo), 'status' => 'In Progress']);
    }

    public function test_answers_are_saved_while_the_exam_is_open(): void
    {
        [$user, $student, $exam, $choice, $right, $word] = $this->exam();
        $attempt = $this->startedAttempt($student, $exam, 10);

        $this->actingAs($user)->postJson(route('student.quizzes.save', [$exam, $attempt]), ['answers' => [
            $choice->question_id => (string) $right->id, $word->question_id => 'margin', 99999 => 'not in this exam',
        ]])->assertOk()->assertJson(['saved' => true, 'count' => 2]);

        $this->assertSame([(string) $choice->question_id => (string) $right->id, (string) $word->question_id => 'margin'],
            $attempt->fresh()->draft_answers);

        if ($out = getenv('EXAM_PAGE_OUT')) {
            file_put_contents($out, $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertOk()->assertSee('js-saved', false)->getContent());
        }
    }

    public function test_reopening_after_the_time_limit_marks_the_saved_answers_not_zero(): void
    {
        [$user, $student, $exam, $choice, $right, $word] = $this->exam();
        $attempt = $this->startedAttempt($student, $exam, 91);
        $attempt->update(['draft_answers' => [(string) $choice->question_id => (string) $right->id, (string) $word->question_id => 'Margin']]);

        $this->actingAs($user)->get(route('student.quizzes.take', $exam))
            ->assertRedirect(route('student.quizzes.attempt', $attempt));

        $attempt->refresh();
        $this->assertSame('Graded', $attempt->status);
        $this->assertEquals(100, (float) $attempt->score);
    }

    public function test_a_send_that_lost_its_answers_still_counts_the_saved_ones(): void
    {
        [$user, $student, $exam, $choice, $right, $word] = $this->exam(['exam_mode' => true]);
        $attempt = $this->startedAttempt($student, $exam, 30);
        $attempt->update(['draft_answers' => [(string) $choice->question_id => (string) $right->id]]);

        $this->actingAs($user)->post(route('student.quizzes.submit', $exam), [
            'attempt_id' => $attempt->id, 'answers' => [$word->question_id => 'Margin'],
        ])->assertRedirect(route('student.quizzes.attempt', $attempt));

        $this->assertEquals(100, (float) $attempt->fresh()->score);
    }

    public function test_a_send_after_the_grace_marks_the_saved_answers(): void
    {
        [$user, $student, $exam, $choice, $right] = $this->exam(['exam_mode' => true]);
        $attempt = $this->startedAttempt($student, $exam, 100);
        $attempt->update(['draft_answers' => [(string) $choice->question_id => (string) $right->id]]);

        $this->actingAs($user)->post(route('student.quizzes.submit', $exam), ['attempt_id' => $attempt->id, 'answers' => []]);

        $attempt->refresh();
        $this->assertSame('Graded', $attempt->status);
        $this->assertEquals(40, (float) $attempt->score);
    }

    public function test_nothing_can_be_saved_after_the_time_limit(): void
    {
        [$user, $student, $exam, $choice, $right] = $this->exam();
        $attempt = $this->startedAttempt($student, $exam, 100);

        $this->actingAs($user)->postJson(route('student.quizzes.save', [$exam, $attempt]), ['answers' => [$choice->question_id => (string) $right->id]])
            ->assertStatus(409);
        $this->assertNull($attempt->fresh()->draft_answers);
    }

    public function test_another_student_cannot_save_into_an_attempt(): void
    {
        [, $student, $exam, $choice, $right] = $this->exam();
        $attempt = $this->startedAttempt($student, $exam, 5);
        $other = $this->person(Role::STUDENT, 'Other');
        Student::create(['user_id' => $other->id, 'student_number' => 'O'.uniqid(), 'enrollment_date' => now()]);

        $this->actingAs($other)->postJson(route('student.quizzes.save', [$exam, $attempt]), ['answers' => [$choice->question_id => (string) $right->id]])
            ->assertForbidden();
    }

    public function test_the_sweep_closes_attempts_left_open_past_their_time(): void
    {
        [, $student, $exam, $choice, $right] = $this->exam();
        $old = $this->startedAttempt($student, $exam, 120);
        $old->update(['draft_answers' => [(string) $choice->question_id => (string) $right->id]]);

        [, $student2, $exam2] = $this->exam();
        $running = $this->startedAttempt($student2, $exam2, 30);

        $this->artisan('quiz-attempts:close-expired')->assertSuccessful();

        $this->assertSame('Graded', $old->fresh()->status);
        $this->assertEquals(40, (float) $old->fresh()->score);
        $this->assertSame('In Progress', $running->fresh()->status);
    }
}
