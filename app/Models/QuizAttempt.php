<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
    ];

    protected $casts = [
        'leave_count' => 'integer',
        'locked_out' => 'boolean',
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
}
