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
    ];

    protected $casts = [
        'time_limit_minutes' => 'integer',
        'max_attempts' => 'integer',
        'passing_score' => 'decimal:2',
        'randomize_questions' => 'boolean',
        'show_correct_answers' => 'boolean',
        'is_published' => 'boolean',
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

    /** Not open yet: available_from is still ahead. */
    public function opensLater(): bool
    {
        return $this->available_from && $this->available_from->isFuture();
    }

    /** Closed: available_until has passed. */
    public function hasClosed(): bool
    {
        return $this->available_until && $this->available_until->isPast();
    }

    /** Why a student cannot start this quiz right now, or null when they can. */
    public function availabilityMessage(): ?string
    {
        if ($this->opensLater()) {
            return 'This opens on '.$this->available_from->format('l j F \a\t H:i').'.';
        }
        if ($this->hasClosed()) {
            return 'This closed on '.$this->available_until->format('l j F \a\t H:i').'.';
        }

        return null;
    }

    public function questions()
    {
        return $this->belongsToMany(Question::class, 'quiz_questions', 'quiz_id', 'question_id')
            ->withPivot('display_order')
            ->orderBy('quiz_questions.display_order');
    }
}
