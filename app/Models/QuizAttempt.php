<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class QuizAttempt extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'quiz_id',
        'student_id',
        'attempt_number',
        'started_at',
        'submitted_at',
        'completed_at',
        'score',
        'status',
        'time_spent_minutes',
        'ip_address',
        'source',
        'leave_count',
        'locked_out',
        'draft_answers',
        'draft_saved_at',
    ];

    protected $casts = [
        'leave_count' => 'integer',
        'locked_out' => 'boolean',
        'draft_answers' => 'array',
        'draft_saved_at' => 'datetime',
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'completed_at' => 'datetime',
        'score' => 'decimal:2',
        'attempt_number' => 'integer',
        'time_spent_minutes' => 'integer',
    ];

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function answers()
    {
        return $this->hasMany(QuizAnswer::class, 'attempt_id');
    }

    public function isPassed(): bool
    {
        return $this->score !== null && $this->score >= $this->quiz->passing_score;
    }

    public function getPassedAttribute(): bool
    {
        return $this->isPassed();
    }

    /**
     * The answers to mark: what the page sent, with any question it sent blank filled from the
     * answers saved as the student went. A send that lost its answers (a phone that cleared
     * them, a page reopened late) still counts every answer that reached the server.
     */
    public function answersToMark(array $sent): array
    {
        $sent = array_filter($sent, fn ($v) => is_string($v) ? trim($v) !== '' : $v !== null);

        return array_replace($this->draft_answers ?? [], $sent);
    }

    /**
     * Mark this attempt and close it. Returns false if it was already closed (two sends at once).
     */
    public function finish(array $answers, ?int $timeSpentMinutes = null): bool
    {
        $quiz = $this->quiz()->with('questions.options')->first();
        $done = false;

        DB::transaction(function () use ($quiz, $answers, $timeSpentMinutes, &$done) {
            if (static::whereKey($this->id)->lockForUpdate()->value('status') !== 'In Progress') {
                return;
            }

            QuizAnswer::where('attempt_id', $this->id)->delete();

            $result = $quiz->mark($answers);
            foreach ($result['rows'] as $row) {
                QuizAnswer::create([
                    'attempt_id' => $this->id,
                    'question_id' => $row['question']->question_id,
                    'selected_option_id' => $row['selected_option_id'],
                    'answer_text' => $row['answer_text'],
                    'is_correct' => $row['is_correct'],
                    'points_earned' => $row['points_earned'],
                ]);
            }

            $this->update([
                'submitted_at' => now(),
                'completed_at' => now(),
                'status' => $result['has_essay'] ? 'Submitted' : 'Graded',
                'score' => $result['score'],
                'time_spent_minutes' => $timeSpentMinutes ?? (int) round($this->started_at->diffInMinutes(now())),
            ]);

            $enrollment = Enrollment::where('student_id', $this->student_id)
                ->where('course_id', $quiz->course_id)
                ->first();
            if ($enrollment) {
                app(\App\Services\GradeAggregationService::class)->recalculateFinalGrade($enrollment);
            }
            $done = true;
        });

        return $done;
    }
}
