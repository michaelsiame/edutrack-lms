<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'username',
        'email',
        'google_id',
        'password_hash',
        'first_name',
        'last_name',
        'phone',
        'avatar_url',
        'status',
        'email_verified',
        // Set by registration and "resend"; without these the verification link never matches.
        'email_verification_token',
        'email_verification_expires',
        'merged_into_id',
    ];

    protected static function booted(): void
    {
        // phone_key is never typed: it follows the phone, so every way of writing a number finds the person.
        static::saving(function (User $user) {
            if ($user->isDirty('phone') || $user->phone_key === null) {
                $user->phone_key = \App\Support\Phone::key($user->phone);
            }
        });
    }

    /**
     * Accounts a sign-in name could mean: an email, a phone number (any way it is written) or a username.
     * Merged duplicates are included, so the email and password someone used before a merge still work;
     * see accountToSignIn().
     */
    public static function candidatesForLogin(string $login)
    {
        $login = trim($login);
        $query = static::withTrashed()->where(fn ($q) => $q->whereNull('deleted_at')->orWhereNotNull('merged_into_id'));

        if (str_contains($login, '@')) {
            return $query->where('email', $login)->get();
        }

        if (\App\Support\Phone::looksLikePhone($login)) {
            $key = \App\Support\Phone::key($login);

            return $key ? $query->where('phone_key', $key)->orderBy('id')->get() : collect();
        }

        return $query->where('username', $login)->get();
    }

    /** The live account this one stands for: itself, or the account it was merged into. */
    public function accountToSignIn(): ?User
    {
        return $this->merged_into_id ? static::find($this->merged_into_id) : ($this->trashed() ? null : $this);
    }

    /** si***@gmail.com: enough for the owner to recognise, not enough to give the address away. */
    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', (string) $this->email, 2), 2, '');

        return mb_substr($local, 0, 2).'***@'.$domain;
    }

    /** Placeholder addresses given to people with no email (desk sign-ups, the July graduates list): never mailed. */
    public function hasRealEmail(): bool
    {
        return $this->email && !preg_match('/@[a-z0-9-]+\.edutrackzambia\.com$/i', $this->email)
            && !str_ends_with(strtolower($this->email), '@student.edutrack.edu');
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password_hash',
        'email_verification_token',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified' => 'boolean',
        'email_verification_expires' => 'datetime',
        'last_login' => 'datetime',
        'account_locked_until' => 'datetime',
        'failed_login_attempts' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | Role Checks
    |--------------------------------------------------------------------------
    */

    public function isAdmin(): bool
    {
        return $this->roles()->whereIn('role_id', [Role::SUPER_ADMIN, Role::ADMIN])->exists();
    }

    public function isInstructor(): bool
    {
        return $this->roles()->where('role_id', Role::INSTRUCTOR)->exists();
    }

    public function isFinance(): bool
    {
        return $this->roles()->where('role_id', Role::FINANCE)->exists();
    }

    public function isStudent(): bool
    {
        return $this->roles()->where('role_id', Role::STUDENT)->exists();
    }

    public function student()
    {
        return $this->hasOne(Student::class);
    }

    public function hasRole(int $roleId): bool
    {
        return $this->roles()->where('role_id', $roleId)->exists();
    }

    public function isEnrolledIn(int $courseId): bool
    {
        return $this->enrollments()->where('course_id', $courseId)->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function roles()
    {
        return $this->hasMany(UserRole::class);
    }

    public function profile()
    {
        return $this->hasOne(UserProfile::class);
    }

    public function instructor()
    {
        return $this->hasOne(Instructor::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    // Payments belong to the student record (payments.student_id = students.id), not to the user.
    // The old hasMany keyed payments.student_id on users.id, which matched nothing whenever the
    // two ids differ (for every student), so "My Payments" and the dashboard showed K0 paid.
    public function payments()
    {
        return $this->hasManyThrough(Payment::class, Student::class, 'user_id', 'student_id');
    }

    public function certificates()
    {
        return $this->hasMany(Certificate::class);
    }

    public function quizAttempts()
    {
        return $this->hasMany(QuizAttempt::class, 'student_id');
    }

    public function assignmentSubmissions()
    {
        return $this->hasMany(AssignmentSubmission::class, 'student_id');
    }

    public function announcements()
    {
        return $this->hasMany(Announcement::class, 'posted_by');
    }

    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function lessonProgress()
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function courseReviews()
    {
        return $this->hasMany(CourseReview::class);
    }

    public function liveSessionAttendance()
    {
        return $this->hasMany(LiveSessionAttendance::class, 'user_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function getNationalIdAttribute(): ?string
    {
        return $this->profile?->nrc_number;
    }

    public function getDateOfBirthAttribute(): ?string
    {
        return $this->profile?->date_of_birth?->format('F d, Y');
    }

    public function getPasswordAttribute(): string
    {
        return $this->password_hash;
    }

    public function setPasswordAttribute(string $value): void
    {
        $this->attributes['password_hash'] = bcrypt($value);
    }
}
