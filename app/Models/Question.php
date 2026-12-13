<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Question extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $primaryKey = 'question_id';
    public $incrementing = true;

    protected $fillable = [
        'question_type',
        'question_text',
        'points',
        'explanation',
        'correct_answer',
    ];

    protected $casts = [
        'points' => 'integer',
    ];

    public function options()
    {
        return $this->hasMany(QuestionOption::class, 'question_id');
    }

    public function quizzes()
    {
        return $this->belongsToMany(Quiz::class, 'quiz_questions', 'question_id', 'quiz_id')
            ->withPivot('display_order');
    }

    public function answers()
    {
        return $this->hasMany(QuizAnswer::class, 'question_id');
    }

    /**
     * The accepted answers for a Short Answer or Fill in Blank question.
     * correct_answer may hold several, separated by "|" (e.g. "Margin|Margins").
     */
    public function acceptedAnswers(): array
    {
        return array_values(array_filter(array_map('trim', explode('|', (string) $this->correct_answer)), 'strlen'));
    }

    /**
     * Whether a typed answer matches one of the accepted answers. Capitals,
     * extra spaces, a trailing full stop and a plural "s" do not matter.
     */
    public function acceptsAnswer(?string $answer): bool
    {
        $given = self::normaliseAnswer($answer);
        if ($given === '') {
            return false;
        }

        foreach ($this->acceptedAnswers() as $accepted) {
            $want = self::normaliseAnswer($accepted);
            if ($want !== '' && ($given === $want || $given === $want.'s' || $given.'s' === $want)) {
                return true;
            }
        }

        return false;
    }

    public static function normaliseAnswer(?string $text): string
    {
        $text = mb_strtolower(trim((string) $text));
        $text = str_replace(['&', '‘', '’', '“', '”'], [' and ', "'", "'", '"', '"'], $text);
        $text = preg_replace('/\s*([+\-\/])\s*/u', '$1', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim($text, " .,;:!?\"'");
    }
}
