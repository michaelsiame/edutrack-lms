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
 * Class exams (13 Dec 2026): an exam with set dates cannot be started early,
 * and a one-word answer is marked right for any accepted spelling.
 */
class ExamAvailabilityTest extends TestCase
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

        return [$user, $student, $exam, $choice, $right, $word];
    }

    public function test_an_exam_cannot_be_started_before_it_opens(): void
    {
        [$user, $student, $exam] = $this->exam(['available_from' => now()->addDay()->setTime(6, 0)]);

        $this->actingAs($user)->get(route('student.quizzes.index'))->assertOk()
            ->assertSee('This opens on')->assertDontSee(route('student.quizzes.take', $exam));

        $this->actingAs($user)->get(route('student.quizzes.take', $exam))
            ->assertRedirect(route('student.quizzes.index'))->assertSessionHas('error');
        $this->assertSame(0, QuizAttempt::where('quiz_id', $exam->id)->count());
    }

    public function test_an_exam_can_be_started_once_open_and_not_after_it_closes(): void
    {
        [$user, , $exam] = $this->exam(['available_from' => now()->subMinute(), 'available_until' => now()->addHours(3)]);
        $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertOk()->assertSee('Which copies formatting?');

        [$late, , $closed] = $this->exam(['available_from' => now()->subDays(2), 'available_until' => now()->subDay()]);
        $this->actingAs($late)->get(route('student.quizzes.take', $closed))->assertRedirect(route('student.quizzes.index'));
    }

    public function test_one_word_answers_accept_any_listed_spelling(): void
    {
        $q = new Question(['question_type' => 'Short Answer', 'correct_answer' => 'Merge|Merge & Center|Merge and Centre']);
        foreach (['merge', ' Merge. ', 'MERGE & CENTER', 'merge and center', 'Merge and Centre'] as $ok) {
            $this->assertTrue($q->acceptsAnswer($ok), $ok);
        }
        foreach (['', 'Mergee', 'Wrap Text', null] as $wrong) {
            $this->assertFalse($q->acceptsAnswer($wrong), (string) $wrong);
        }

        $plural = new Question(['correct_answer' => 'Margin']);
        $this->assertTrue($plural->acceptsAnswer('Margins'));
        $keys = new Question(['correct_answer' => 'Ctrl+S|Control+S']);
        $this->assertTrue($keys->acceptsAnswer('ctrl + s'));
        $star = new Question(['correct_answer' => '*|asterisk']);
        $this->assertTrue($star->acceptsAnswer('*'));
        $this->assertTrue($star->acceptsAnswer('Asterisk'));
    }

    public function test_a_submitted_exam_is_marked_with_points_per_question(): void
    {
        [$user, $student, $exam, $choice, $right, $word] = $this->exam();
        $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertOk();
        $attempt = QuizAttempt::where('quiz_id', $exam->id)->where('student_id', $student->id)->firstOrFail();

        $this->actingAs($user)->post(route('student.quizzes.submit', $exam), [
            'attempt_id' => $attempt->id,
            'answers' => [$choice->question_id => $right->id, $word->question_id => 'margins'],
        ])->assertRedirect(route('student.quizzes.attempt', $attempt));

        $this->assertEquals(100.0, (float) $attempt->fresh()->score);
    }
}
