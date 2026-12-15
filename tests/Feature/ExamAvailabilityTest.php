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

        $this->teacher = $teacher;

        return [$user, $student, $exam, $choice, $right, $word];
    }

    private ?User $teacher = null;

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

    public function test_exam_mode_warns_three_times_then_locks_and_a_locked_attempt_is_submitted(): void
    {
        [$user, $student, $exam, $choice, $right, $word] = $this->exam(['exam_mode' => true]);
        $page = $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertOk();
        $page->assertSee('Exam rules')->assertSee('Warnings used:');
        $attempt = QuizAttempt::where('quiz_id', $exam->id)->firstOrFail();

        foreach ([1, 2, 3] as $n) {
            $this->actingAs($user)->postJson(route('student.quizzes.left', [$exam, $attempt]))
                ->assertOk()->assertJson(['count' => $n, 'locked' => false]);
        }
        $this->actingAs($user)->postJson(route('student.quizzes.left', [$exam, $attempt]))
            ->assertOk()->assertJson(['count' => 4, 'locked' => true]);
        $this->assertTrue($attempt->fresh()->locked_out);

        // A locked attempt can still be submitted, even with nothing answered
        $this->actingAs($user)->post(route('student.quizzes.submit', $exam), ['attempt_id' => $attempt->id])
            ->assertRedirect(route('student.quizzes.attempt', $attempt));
        $this->assertSame('Graded', $attempt->fresh()->status);

        // Another student cannot count leaves on this attempt
        [$other] = $this->exam();
        $this->actingAs($other)->postJson(route('student.quizzes.left', [$exam, $attempt]))->assertForbidden();
    }

    public function test_a_student_not_sitting_the_exam_cannot_see_or_open_it(): void
    {
        [$user, $student, $exam] = $this->exam();
        $exam->update(['excluded_student_ids' => [$student->id]]);

        $this->actingAs($user)->get(route('student.quizzes.index'))->assertOk()->assertDontSee('Word Examination');
        $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertRedirect(route('student.quizzes.index'));
        $this->assertSame(0, QuizAttempt::where('quiz_id', $exam->id)->count());

        $this->actingAs($this->teacher)->get(route('instructor.quizzes.mark-schedule', $exam))->assertOk()->assertSee('Not sitting');
    }

    public function test_staff_can_try_the_exam_without_it_counting(): void
    {
        [, , $exam, $choice, $right, $word] = $this->exam(['exam_mode' => true, 'available_from' => now()->addDay()]);

        $this->actingAs($this->teacher)->get(route('instructor.quizzes.preview', $exam))->assertOk()
            ->assertSee('Staff preview')->assertSee('Which copies formatting?');
        $this->actingAs($this->teacher)->post(route('instructor.quizzes.preview.check', $exam), [
            'answers' => [$choice->question_id => $right->id, $word->question_id => 'wrong'],
        ])->assertOk()->assertSee('2 of 5 marks')->assertSee('Accepted:');
        $this->assertSame(0, QuizAttempt::where('quiz_id', $exam->id)->count());
    }

    public function test_the_mark_schedule_lists_every_student_with_their_mark(): void
    {
        [$user, $student, $exam, $choice, $right, $word] = $this->exam();
        $this->actingAs($user)->get(route('student.quizzes.take', $exam));
        $attempt = QuizAttempt::where('quiz_id', $exam->id)->firstOrFail();
        $this->actingAs($user)->post(route('student.quizzes.submit', $exam), [
            'attempt_id' => $attempt->id, 'answers' => [$choice->question_id => $right->id, $word->question_id => 'x'],
        ]);

        $this->actingAs($this->teacher)->get(route('instructor.quizzes.mark-schedule', $exam))->assertOk()
            ->assertSee('Learner Test')->assertSee('40%')->assertSee('Fail')->assertSee('1 of 1');

        $csv = $this->actingAs($this->teacher)->get(route('instructor.quizzes.mark-schedule', [$exam, 'format' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('Learner Test', $csv->streamedContent());

        // A student on another course cannot open it
        [$stranger] = $this->exam();
        $this->actingAs($stranger)->get(route('instructor.quizzes.mark-schedule', $exam))->assertForbidden();
    }

    /** 15 Dec 2026: a student locked out on exam night gets the exam again, without reopening it for the class. */
    public function test_a_closed_exam_can_be_reopened_for_one_student(): void
    {
        [$user, $student, $exam] = $this->exam(['available_from' => now()->subDays(2), 'available_until' => now()->subDay()]);

        $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertRedirect(route('student.quizzes.index'));

        // Someone else's extension does not open it for this student.
        $exam->update(['extended_until' => [(string) ($student->id + 1000) => now()->addDay()->format('Y-m-d H:i:s')]]);
        $this->actingAs($user)->get(route('student.quizzes.take', $exam->fresh()))->assertRedirect(route('student.quizzes.index'));

        $exam->update(['extended_until' => [(string) $student->id => now()->addDay()->format('Y-m-d H:i:s')]]);
        $exam = $exam->fresh();
        $this->assertFalse($exam->hasClosed($student->id));
        $this->assertTrue($exam->hasClosed(null));
        $this->assertTrue($exam->lastClosesAt()->isFuture());
        $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertOk()->assertSee('Which copies formatting?');
    }

    /** 15 Dec 2026: students tapped Submit again on a slow connection and got "Not Found". */
    public function test_sending_the_same_exam_twice_shows_the_first_result(): void
    {
        [$user, $student, $exam, $choice, $right, $word] = $this->exam();
        $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertOk();
        $attempt = QuizAttempt::where('quiz_id', $exam->id)->where('student_id', $student->id)->firstOrFail();
        $send = fn (array $answers) => $this->actingAs($user)->post(route('student.quizzes.submit', $exam), ['attempt_id' => $attempt->id, 'answers' => $answers]);

        $send([$choice->question_id => $right->id, $word->question_id => 'margin'])->assertRedirect(route('student.quizzes.attempt', $attempt));
        // The second send (different answers even) changes nothing and lands on the same result.
        $send([$word->question_id => 'wrong'])->assertRedirect(route('student.quizzes.attempt', $attempt))->assertSessionHas('success');

        $this->assertEquals(100.0, (float) $attempt->fresh()->score);
        $this->assertSame(1, QuizAttempt::where('quiz_id', $exam->id)->count());
    }

    /** The page sends by itself when time runs out; a slow network must not turn that into a zero. */
    public function test_a_send_that_arrives_a_little_after_the_time_limit_is_still_marked(): void
    {
        [$user, $student, $exam, $choice, $right, $word] = $this->exam();
        $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertOk();
        $attempt = QuizAttempt::where('quiz_id', $exam->id)->where('student_id', $student->id)->firstOrFail();
        $attempt->update(['started_at' => now()->subMinutes(90)->subSeconds(180)]);

        $this->actingAs($user)->post(route('student.quizzes.submit', $exam), [
            'attempt_id' => $attempt->id, 'answers' => [$choice->question_id => $right->id, $word->question_id => 'margin'],
        ])->assertRedirect(route('student.quizzes.attempt', $attempt));

        $this->assertSame('Graded', $attempt->fresh()->status);
        $this->assertEquals(100.0, (float) $attempt->fresh()->score);
    }

    public function test_the_exam_page_sends_once_and_shows_that_it_is_sending(): void
    {
        [$user, , $exam] = $this->exam();
        $this->actingAs($user)->get(route('student.quizzes.take', $exam))->assertOk()
            ->assertSee('Sending your answers')
            ->assertSee('function sendNow', false)
            ->assertSee('clearInterval(timerHandle)', false)
            ->assertSee('assets/js/feedback.js', false);
    }
}
