<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAnswer;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QuizController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $instructor = $user->instructor;
        if (!$user->isAdmin() && !$instructor) {
            abort(403, 'Instructor profile not found.');
        }

        $quizzes = Quiz::when(!$user->isAdmin(), function ($query) use ($instructor) {
                $query->whereHas('course', fn ($q) => $q->where('instructor_id', $instructor->id));
            })
            ->join('courses', 'courses.id', '=', 'quizzes.course_id')
            ->when(trim((string) $request->query('q')) !== '', function ($query) use ($request) {
                $term = '%'.trim((string) $request->query('q')).'%';
                $query->where(fn ($q) => $q->where('quizzes.title', 'like', $term)
                    ->orWhere('courses.title', 'like', $term));
            })
            // Newest first, so what was added yesterday is at the top.
            ->orderByDesc('quizzes.created_at')
            ->orderByDesc('quizzes.id')
            ->select('quizzes.*')
            ->with('course')->withCount('questions')->paginate(15)->withQueryString();

        return view('instructor.quizzes.index', compact('quizzes'));
    }

    public function create()
    {
        $instructor = auth()->user()->instructor;
        if (!$instructor) {
            abort(403, 'Instructor profile not found.');
        }

        $courses = $instructor->courses()->orderBy('title')->get();
        return view('instructor.quizzes.create', compact('courses'));
    }

    public function store(Request $request)
    {
        $instructor = auth()->user()->instructor;
        if (!$instructor) {
            abort(403, 'Instructor profile not found.');
        }

        $validated = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'passing_score' => 'required|numeric|min:0|max:100',
            'time_limit' => 'nullable|integer|min:1',
            'max_attempts' => 'nullable|integer|min:1',
            'is_published' => 'boolean',
        ]);

        // Verify course belongs to instructor
        $course = Course::where('id', $validated['course_id'])
            ->where('instructor_id', $instructor->id)
            ->firstOrFail();

        $quiz = Quiz::create([
            'course_id' => $course->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'passing_score' => $validated['passing_score'],
            'time_limit_minutes' => $validated['time_limit'] ?? null,
            'max_attempts' => $validated['max_attempts'] ?? 1,
            'is_published' => $request->boolean('is_published'),
            'exam_mode' => $request->boolean('exam_mode'),
        ]);

        return redirect()->route('instructor.quizzes.show', $quiz)
            ->with('success', 'Quiz created successfully.');
    }

    public function show(Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);
        $quiz->load(['course', 'questions.options']);
        return view('instructor.quizzes.show', compact('quiz'));
    }

    public function edit(Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);
        $instructor = auth()->user()->instructor;
        $courses = $instructor->courses()->orderBy('title')->get();
        return view('instructor.quizzes.edit', compact('quiz', 'courses'));
    }

    public function update(Request $request, Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);

        $validated = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'passing_score' => 'required|numeric|min:0|max:100',
            'time_limit' => 'nullable|integer|min:1',
            'max_attempts' => 'nullable|integer|min:1',
            'is_published' => 'boolean',
        ]);

        if (isset($validated['course_id'])) {
            $newCourse = Course::find($validated['course_id']);
            if (!$newCourse || $newCourse->instructor_id !== auth()->user()->instructor->id) {
                abort(403, 'You do not own this course.');
            }
        }

        $quiz->update([
            'course_id' => $validated['course_id'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'passing_score' => $validated['passing_score'],
            'time_limit_minutes' => $validated['time_limit'] ?? null,
            'max_attempts' => $validated['max_attempts'] ?? 1,
            'is_published' => $request->boolean('is_published'),
            'exam_mode' => $request->boolean('exam_mode'),
        ]);

        return redirect()->route('instructor.quizzes.show', $quiz)
            ->with('success', 'Quiz updated successfully.');
    }

    public function destroy(Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);
        $quiz->delete();
        return redirect()->route('instructor.quizzes.index')
            ->with('success', 'Quiz deleted successfully.');
    }

    public function attempts(Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);
        $attempts = QuizAttempt::where('quiz_id', $quiz->id)
            ->with(['student.user', 'answers.question'])
            ->orderBy('submitted_at', 'desc')
            ->paginate(20);

        $enrolledStudents = $quiz->course->enrollments()
            ->where('enrollment_status', '!=', 'Dropped')
            ->with('user')
            ->get();

        return view('instructor.quizzes.attempts', compact('quiz', 'attempts', 'enrolledStudents'));
    }

    /**
     * Staff preview: the quiz exactly as students see it, with no attempt
     * saved and the dates ignored, so it can be tried before the students sit it.
     */
    public function preview(Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);
        $quiz->load(['questions.options', 'course']);

        return view('student.learning.quiz', [
            'quiz' => $quiz,
            'questions' => $quiz->questions,
            'attempt' => new QuizAttempt(['started_at' => now()]),
            'remainingSeconds' => $quiz->time_limit_minutes ? $quiz->time_limit_minutes * 60 : null,
            'preview' => true,
        ]);
    }

    /** Mark a preview without saving it. */
    public function checkPreview(Request $request, Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);
        $result = $quiz->mark((array) $request->input('answers', []));

        return view('instructor.quizzes.preview-result', compact('quiz', 'result'));
    }

    /**
     * Mark schedule: every student on the course with their mark for this
     * quiz (best finished attempt), ready to print or download as CSV.
     */
    public function markSchedule(Request $request, Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);
        $quiz->load(['course', 'questions']);
        $totalMarks = (int) $quiz->questions->sum('points');

        $enrollments = $quiz->course->enrollments()
            ->where('enrollment_status', '!=', 'Dropped')
            ->with(['user', 'student'])
            ->get()
            ->sortBy(fn ($e) => mb_strtolower(trim($e->user?->full_name ?? '')))
            ->values();

        $attempts = QuizAttempt::where('quiz_id', $quiz->id)
            ->whereIn('student_id', $enrollments->pluck('student_id'))
            ->get()
            ->groupBy('student_id');

        $rows = $enrollments->map(function ($e) use ($attempts, $quiz, $totalMarks) {
            $mine = $attempts->get($e->student_id, collect());
            $done = $mine->whereIn('status', ['Graded', 'Submitted'])->sortByDesc('score')->first();
            $open = $mine->firstWhere('status', 'In Progress');
            $shown = $done ?? $open;
            $score = $done ? (float) $done->score : null;

            if ($quiz->excludes($e->student_id)) {
                return ['student_number' => $e->student?->student_number, 'name' => trim($e->user?->full_name ?? ''), 'marks' => null,
                    'score' => null, 'result' => 'Not sitting', 'minutes' => null, 'left_page' => 0, 'locked_out' => false, 'submitted_at' => null];
            }

            return [
                'student_number' => $e->student?->student_number,
                'name' => trim($e->user?->full_name ?? ''),
                'marks' => $score === null ? null : round($score * $totalMarks / 100, 1),
                'score' => $score,
                'result' => $done
                    ? ($done->status === 'Submitted' ? 'To be marked' : ($score >= (float) ($quiz->passing_score ?? 60) ? 'Pass' : 'Fail'))
                    : ($open ? 'Still writing' : 'Did not write'),
                'minutes' => $done?->time_spent_minutes,
                'left_page' => $shown?->leave_count ?? 0,
                'locked_out' => (bool) ($shown?->locked_out),
                'submitted_at' => $done?->submitted_at,
            ];
        });

        if ($request->query('format') === 'csv') {
            $filename = \Illuminate\Support\Str::slug($quiz->title).'-mark-schedule.csv';

            return response()->streamDownload(function () use ($rows, $totalMarks) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['No.', 'Student number', 'Name', "Marks (out of $totalMarks)", 'Score %', 'Result', 'Minutes taken', 'Times left the page', 'Submitted']);
                foreach ($rows as $i => $r) {
                    fputcsv($out, [$i + 1, $r['student_number'], $r['name'], $r['marks'], $r['score'], $r['result'], $r['minutes'],
                        $r['left_page'].($r['locked_out'] ? ' (submitted for leaving)' : ''), $r['submitted_at']?->format('Y-m-d H:i')]);
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv']);
        }

        $written = $rows->whereNotNull('score');
        $summary = [
            'students' => $rows->where('result', '!=', 'Not sitting')->count(),
            'written' => $written->count(),
            'passed' => $rows->where('result', 'Pass')->count(),
            'average' => $written->count() ? round($written->avg('score'), 1) : null,
            'highest' => $written->max('score'),
            'lowest' => $written->min('score'),
        ];

        return view('instructor.quizzes.mark-schedule', compact('quiz', 'rows', 'summary', 'totalMarks'));
    }

    /**
     * Record an offline quiz score for an enrolled student.
     */
    public function recordScore(Request $request, Quiz $quiz)
    {
        $this->authorizeInstructor($quiz);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'score' => 'required|numeric|min:0|max:100',
        ]);

        $user = User::findOrFail($validated['user_id']);

        $enrollment = Enrollment::where('user_id', $user->id)
            ->where('course_id', $quiz->course_id)
            ->where('enrollment_status', '!=', 'Dropped')
            ->first();

        if (!$enrollment) {
            return back()->with('error', 'Selected user is not enrolled in this course.');
        }

        $student = $user->student;
        if (!$student) {
            $student = Student::create([
                'user_id' => $user->id,
                'student_number' => StudentNumberService::generate((int) now()->year),
                'enrollment_date' => now(),
            ]);
        }

        $attempt = DB::transaction(function () use ($quiz, $student, $validated) {
            $nextAttemptNumber = QuizAttempt::where('quiz_id', $quiz->id)
                ->where('student_id', $student->id)
                ->lockForUpdate()
                ->max('attempt_number') + 1;

            return QuizAttempt::create([
                'quiz_id' => $quiz->id,
                'student_id' => $student->id,
                'attempt_number' => $nextAttemptNumber,
                'started_at' => now(),
                'submitted_at' => now(),
                'completed_at' => now(),
                'score' => $validated['score'],
                'status' => 'Graded',
                'time_spent_minutes' => 0,
                'source' => 'offline',
            ]);
        });

        app(\App\Services\GradeAggregationService::class)->recalculateFinalGrade($enrollment);

        // Notify the student their result was recorded (in-app + email, matching assignment marks).
        try {
            $emailService = app(\App\Services\EmailQueueService::class);
            $passed = $validated['score'] >= ($quiz->passing_score ?? 60);

            $emailService->sendNotification(
                $user->id,
                'Quiz Result Recorded',
                "Your result for \"{$quiz->title}\" has been recorded: {$validated['score']}% (" . ($passed ? 'Passed' : 'Not passed') . ').',
                'grade',
                route('student.quizzes.attempts', $quiz)
            );

            if ($user->email) {
                $body = view('emails.quiz-result', [
                    'studentName' => $user->first_name ?? $user->full_name,
                    'quizTitle' => $quiz->title,
                    'courseTitle' => $quiz->course->title ?? 'your course',
                    'score' => $validated['score'],
                    'passingScore' => $quiz->passing_score ?? 60,
                    'passed' => $passed,
                ])->render();
                $emailService->queue($user->email, "Quiz Result: {$quiz->title}", $body);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Quiz offline-score notification failed: ' . $e->getMessage());
        }

        return back()->with('success', "Offline score recorded for {$user->full_name}.");
    }

    public function grade(Quiz $quiz, QuizAttempt $attempt)
    {
        $this->authorizeInstructor($quiz);
        if ($attempt->quiz_id !== $quiz->id) {
            abort(404);
        }
        $attempt->load(['student.user', 'answers.question.options']);

        // Find next and previous ungraded attempts for navigation
        // Ordered by submitted_at to match the attempts list display order
        $nextAttempt = QuizAttempt::where('quiz_id', $quiz->id)
            ->where('submitted_at', '>', $attempt->submitted_at ?? $attempt->created_at)
            ->where('status', '!=', 'Graded')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->first();

        $prevAttempt = QuizAttempt::where('quiz_id', $quiz->id)
            ->where('submitted_at', '<', $attempt->submitted_at ?? $attempt->created_at)
            ->where('status', '!=', 'Graded')
            ->orderBy('submitted_at', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        return view('instructor.quizzes.grade', compact('quiz', 'attempt', 'nextAttempt', 'prevAttempt'));
    }

    public function saveGrades(Request $request, Quiz $quiz, QuizAttempt $attempt)
    {
        $this->authorizeInstructor($quiz);
        if ($attempt->quiz_id !== $quiz->id) {
            abort(404);
        }

        $request->validate([
            'grades' => 'required|array',
        ]);

        foreach ($attempt->answers as $answer) {
            $question = $answer->question;
            if (isset($request->grades[$answer->id])) {
                $gradeValue = $request->grades[$answer->id];
                if (!is_numeric($gradeValue) || $gradeValue < 0 || $gradeValue > $question->points) {
                    return redirect()->back()->withInput()->withErrors([
                        'grades.' . $answer->id => "Grade must be between 0 and {$question->points}."
                    ]);
                }
            }
        }

        $totalPoints = 0;
        $earnedPoints = 0;

        foreach ($attempt->answers as $answer) {
            $question = $answer->question;
            $totalPoints += $question->points;

            if (isset($request->grades[$answer->id])) {
                $manualPoints = (float) $request->grades[$answer->id];
                $answer->update([
                    'points_earned' => $manualPoints,
                    'is_correct' => $manualPoints >= $question->points,
                ]);
                $earnedPoints += $manualPoints;
            } else {
                $earnedPoints += $answer->points_earned;
            }
        }

        $score = $totalPoints > 0 ? round(($earnedPoints / $totalPoints) * 100, 2) : 0;

        $attempt->update([
            'score' => $score,
            'status' => 'Graded',
            'completed_at' => now(),
        ]);

        $enrollment = \App\Models\Enrollment::where('user_id', $attempt->student?->user_id)
            ->where('course_id', $quiz->course_id)
            ->first();
        if ($enrollment) {
            app(\App\Services\GradeAggregationService::class)->recalculateFinalGrade($enrollment);
        }

        return redirect()->route('instructor.quizzes.attempts', $quiz)
            ->with('success', 'Grades saved successfully.');
    }

    protected function authorizeInstructor(Quiz $quiz): void
    {
        if (auth()->user()?->isAdmin()) {
            return;
        }

        $instructor = auth()->user()->instructor;
        if (!$instructor || $quiz->course->instructor_id !== $instructor->id) {
            abort(403, 'You do not own this quiz.');
        }
    }
}
