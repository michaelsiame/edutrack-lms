<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'student_id',
        'course_id',
        'enrolled_at',
        'start_date',
        'progress',
        'final_grade',
        'enrollment_status',
        'payment_status',
        'amount_paid',
        'completion_date',
        'certificate_date',
        'certificate_issued',
        'certificate_blocked',
        'last_accessed',
        'total_time_spent',
        'intake_id',
        'mode',
        'funding_source',
        'cdf_constituency',
        'sponsor_reference',
    ];

    protected $casts = [
        'certificate_date' => 'date',
        'enrolled_at' => 'date',
        'start_date' => 'date',
        'completion_date' => 'date',
        'progress' => 'decimal:2',
        'final_grade' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'certificate_issued' => 'boolean',
        'certificate_blocked' => 'boolean',
        'funding_source' => 'string',
        'last_accessed' => 'datetime',
        'total_time_spent' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function intake()
    {
        return $this->belongsTo(Intake::class);
    }

    public function certificate()
    {
        return $this->hasOne(Certificate::class);
    }

    /** Marks typed on the course mark sheet, one per module (in-class marking). */
    public function moduleMarks()
    {
        return $this->hasMany(ModuleMark::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function lessonProgress()
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function paymentPlan()
    {
        return $this->hasOne(EnrollmentPaymentPlan::class);
    }

    public function acceptanceLetter()
    {
        return $this->hasOne(AcceptanceLetter::class);
    }

    public function scopeActive($query)
    {
        return $query->whereIn('enrollment_status', ['Enrolled', 'In Progress']);
    }

    public function scopeCompleted($query)
    {
        return $query->where('enrollment_status', 'Completed');
    }

    public function modeLabel(): string
    {
        return match ($this->mode) {
            'in_person' => 'In-Person',
            'hybrid' => 'Hybrid',
            default => 'Online',
        };
    }

    public function isInPerson(): bool
    {
        return in_array($this->mode, ['in_person', 'hybrid'], true);
    }

    public function effectivePrice(): float
    {
        return $this->intake?->effective_price ?? $this->course?->discount_price ?? $this->course?->price ?? 0;
    }

    public function totalDiscounts(): float
    {
        return (float) $this->payments()->where('payment_status', 'Completed')->sum('discount_amount');
    }

    public function isFullyPaid(): bool
    {
        return $this->payment_status === 'completed' || ($this->amount_paid + $this->totalDiscounts()) >= $this->effectivePrice();
    }

    /**
     * Outstanding balance for this enrollment, taking discounts into account.
     */
    public function balanceDue(): float
    {
        return max(0, $this->effectivePrice() - ($this->amount_paid + $this->totalDiscounts()));
    }

    /**
     * Determine if the enrolled student can access course content.
     *
     * Rules:
     * - Dropped or expired enrollments cannot access content.
     * - Access is blocked once the intake's learning deadline has passed.
     * - Free courses (effective price <= 0) are accessible.
     * - Paid courses require payment_status='completed' OR at least 30% deposit
     *   paid (discounts count toward the deposit).
     */
    public function canAccessContent(): bool
    {
        // Dropped or expired enrollments lose content access regardless of payment.
        if (in_array($this->enrollment_status, ['Dropped', 'Expired'], true)) {
            return false;
        }

        // Intake learning window has closed.
        if ($this->intake?->learning_deadline && $this->intake->learning_deadline->isPast()) {
            return false;
        }

        $coursePrice = $this->effectivePrice();

        // Free course
        if ($coursePrice <= 0) {
            return true;
        }

        // Fully paid
        if ($this->payment_status === 'completed') {
            return true;
        }

        // Minimum 30% deposit unlocks content access.
        // Discounts are counted toward the deposit so promotions are treated
        // consistently across recalculation, certificate blocking, and access.
        $minDeposit = $coursePrice * 0.30;
        return ($this->amount_paid + $this->totalDiscounts()) >= $minDeposit;
    }

    /**
     * Return the lesson a student should resume/start.
     * Prefers the first incomplete lesson in display order;
     * falls back to the last lesson when everything is completed.
     */
    public function resumeLesson(): ?Lesson
    {
        $this->loadMissing('course.modules.lessons');

        // Module order first, then lesson order inside the module (lesson display_order restarts in each module)
        $allLessons = $this->course?->modules?->sortBy('display_order')
            ->flatMap(fn ($module) => $module->lessons->sortBy('display_order'))->values();

        if (!$allLessons || $allLessons->isEmpty()) {
            return null;
        }

        $completedIds = $this->lessonProgress()
            ->where('status', 'Completed')
            ->pluck('lesson_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $next = $allLessons->first(fn ($lesson) => !in_array((int) $lesson->id, $completedIds, true));

        return $next ?? $allLessons->last();
    }
}
