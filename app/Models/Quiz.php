<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class Quiz extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'course_id',
        'lesson_id',
        'title',
        'description',
        'quiz_type',
        'time_limit_minutes',
        'max_attempts',
        'passing_score',
        'randomize_questions',
        'show_correct_answers',
        'available_from',
        'available_until',
        'is_published',
        'exam_mode',
        'excluded_student_ids',
        'extended_until',
    ];

    /** Exam mode: warnings for leaving the page; the leave after the last warning submits the exam. */
    public const EXAM_WARNINGS = 3;

    protected $casts = [
        'time_limit_minutes' => 'integer',
        'max_attempts' => 'integer',
        'passing_score' => 'decimal:2',
        'randomize_questions' => 'boolean',
        'show_correct_answers' => 'boolean',
        'is_published' => 'boolean',
        'exam_mode' => 'boolean',
        'excluded_student_ids' => 'array',
        'extended_until' => 'array',
        'available_from' => 'datetime',
        'available_until' => 'datetime',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }

    public function attempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }

    /** Whether this student is on the course but not sitting this quiz. */
    public function excludes(?int $studentId): bool
    {
        return $studentId !== null && in_array($studentId, array_map('intval', $this->excluded_student_ids ?? []), true);
    }

    /** Not open yet: available_from is still ahead. */
    public function opensLater(): bool
    {
        return $this->available_from && $this->available_from->isFuture();
    }

    /**
     * When this quiz closes for one student: their own later time from extended_until (given by staff, e.g. to a
     * student who could not log in on exam night) when there is one, otherwise available_until for everyone.
     */
    public function closesAtFor(?int $studentId): ?\Illuminate\Support\Carbon
    {
        $own = $studentId !== null ? ($this->extended_until[(string) $studentId] ?? null) : null;
        if ($own) {
            $own = \Illuminate\Support\Carbon::parse($own);
            if (! $this->available_until || $own->greaterThan($this->available_until)) {
                return $own;
            }
        }

        return $this->available_until;
    }

    /** The last moment anyone can still be sitting it (the class close or the latest extension). */
    public function lastClosesAt(): ?\Illuminate\Support\Carbon
    {
        $last = $this->available_until;
        foreach (array_keys($this->extended_until ?? []) as $studentId) {
            $close = $this->closesAtFor((int) $studentId);
            if ($close && (! $last || $close->greaterThan($last))) {
                $last = $close;
            }
        }

        return $last;
    }

    /** Closed: the closing time (this student's own, if they have one) has passed. */
    public function hasClosed(?int $studentId = null): bool
    {
        $close = $this->closesAtFor($studentId);

        return $close && $close->isPast();
    }

    /** Why a student cannot start this quiz right now, or null when they can. */
    public function availabilityMessage(?int $studentId = null): ?string
    {
        if ($this->opensLater()) {
            return 'This opens on '.$this->available_from->format('l j F \a\t H:i').'.';
        }
        if ($this->hasClosed($studentId)) {
            return 'This closed on '.$this->closesAtFor($studentId)->format('l j F \a\t H:i').'.';
        }

        return null;
    }

    /**
     * Mark a set of answers (question_id => option id or typed text) without
     * saving anything. Used by the student submit and by the staff preview.
     *
     * @return array{rows: array, total: int, earned: int, has_essay: bool, score: float}
     */
    public function mark(array $answers): array
    {
        $this->loadMissing('questions.options');
        $rows = [];
        $total = 0;
        $earned = 0;
        $hasEssay = false;

        foreach ($this->questions as $question) {
            $total += $question->points;
            $value = $answers[$question->question_id] ?? null;
            $isCorrect = false;
            $selectedOptionId = null;
            $answerText = null;

            if ($question->question_type === 'Multiple Choice') {
                $selectedOptionId = is_numeric($value) ? (int) $value : null;
                $correct = $question->options->firstWhere('is_correct', true);
                $isCorrect = $selectedOptionId && $correct && $correct->id == $selectedOptionId;
            } elseif ($question->question_type === 'True/False') {
                $answerText = is_string($value) ? $value : null;
                $correct = $question->options->firstWhere('is_correct', true);
                $isCorrect = $correct && $answerText !== null && strtolower($correct->option_text) === strtolower($answerText);
            } elseif (in_array($question->question_type, ['Short Answer', 'Fill in Blank'], true)) {
                $answerText = is_string($value) ? $value : null;
                $isCorrect = $question->acceptsAnswer($answerText);
            } elseif ($question->question_type === 'Essay') {
                $answerText = is_string($value) ? $value : null;
                $hasEssay = true; // marked by hand
            }

            $points = ($question->question_type !== 'Essay' && $isCorrect) ? $question->points : 0;
            $earned += $points;
            $rows[] = ['question' => $question, 'selected_option_id' => $selectedOptionId, 'answer_text' => $answerText,
                'is_correct' => (bool) $isCorrect, 'points_earned' => $points];
        }

        return ['rows' => $rows, 'total' => $total, 'earned' => $earned, 'has_essay' => $hasEssay,
            'score' => $total > 0 ? round($earned / $total * 100, 2) : 0];
    }

    public function questions()
    {
        return $this->belongsToMany(Question::class, 'quiz_questions', 'quiz_id', 'question_id')
            ->withPivot('display_order')
            ->orderBy('quiz_questions.display_order');
    }
}
