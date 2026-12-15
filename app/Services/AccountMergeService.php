<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Folds a duplicate account ("spare") into the one being kept: enrolments, payments, exam attempts, marks,
 * certificates, progress and messages all move across, and the spare is soft-deleted with merged_into_id set,
 * so its old email, password and Google sign-in still open the kept account (User::candidatesForLogin).
 *
 * Built 16 Dec 2026, when 7 students had 2 or 3 accounts each and 15 graduates had a second account from the
 * July list. Only student accounts can be merged; staff accounts are refused.
 */
class AccountMergeService
{
    /** Tables that point at an enrolment. Pinned by AccountMergeTest, so a new table cannot be forgotten. */
    public const ENROLLMENT_TABLES = ['acceptance_letters', 'certificates', 'enrollment_payment_plans', 'lenco_transactions',
        'lesson_progress', 'module_marks', 'payments', 'testimonials'];

    /** Tables that point at a student record. */
    public const STUDENT_TABLES = ['assignment_submissions', 'enrollments', 'invoices', 'payments', 'quiz_attempts',
        'registration_fees', 'student_achievements'];

    /** Tables that point at a user (students and enrollments are handled on their own first). */
    public const USER_TABLES = ['activity_logs', 'certificates', 'course_reviews', 'discussion_replies', 'enrollment_payment_plans',
        'instructors', 'lenco_collections', 'lenco_transactions', 'lesson_notes', 'lesson_progress', 'live_session_attendance',
        'notifications', 'registration_fees', 'remember_tokens', 'team_members', 'testimonials', 'user_profiles', 'user_roles',
        'user_sessions'];

    /** Other columns that hold a user id: [table, column]. */
    public const OTHER_USER_COLUMNS = [['discussions', 'created_by'], ['messages', 'sender_id'], ['messages', 'recipient_id'],
        ['testimonials', 'submitted_by']];

    public function __construct(private PaymentVerificationService $payments)
    {
    }

    public static function isStudentOnly(User $user): bool
    {
        return !$user->roles()->where('role_id', '!=', Role::STUDENT)->exists();
    }

    /** Why these two cannot be merged, or null when they can. */
    public function refusal(User $keep, User $spare): ?string
    {
        if ($keep->id === $spare->id) {
            return 'Pick two different accounts.';
        }
        if ($spare->trashed() || $keep->trashed()) {
            return 'One of these accounts was already merged or removed.';
        }
        foreach ([$keep, $spare] as $u) {
            if (!self::isStudentOnly($u)) {
                return $u->full_name.' ('.$u->email.') is a staff account. Only student accounts can be merged here.';
            }
        }

        return null;
    }

    public function merge(User $keep, User $spare): void
    {
        if ($why = $this->refusal($keep, $spare)) {
            throw new InvalidArgumentException($why);
        }

        DB::transaction(function () use ($keep, $spare) {
            $keepStudent = $this->mergeStudentRecords($keep, $spare);
            $joined = $this->mergeEnrollments($keep, $spare, $keepStudent);

            foreach (self::USER_TABLES as $table) {
                if ($table === 'user_profiles' && DB::table('user_profiles')->where('user_id', $keep->id)->exists()) {
                    DB::table('user_profiles')->where('user_id', $spare->id)->delete();
                    continue;
                }
                // IGNORE skips rows the kept account already has (one role, one review per course, one note per
                // lesson); the spare's copies of those are then removed.
                DB::statement("UPDATE IGNORE `{$table}` SET user_id = ? WHERE user_id = ?", [$keep->id, $spare->id]);
                DB::table($table)->where('user_id', $spare->id)->delete();
            }
            foreach (self::OTHER_USER_COLUMNS as [$table, $column]) {
                DB::table($table)->where($column, $spare->id)->update([$column => $keep->id]);
            }

            // Details the kept account lacks come from the spare.
            $fill = [];
            if (!$keep->phone && $spare->phone) {
                $fill['phone'] = $spare->phone;
            }
            if (!$keep->google_id && $spare->google_id) {
                $fill['google_id'] = $spare->google_id;
                $spare->forceFill(['google_id' => null])->saveQuietly();
            }
            if ($fill) {
                $keep->forceFill($fill)->save();
            }

            $spare->forceFill(['merged_into_id' => $keep->id])->saveQuietly();
            $spare->delete();

            // Fees are worked out again only where payments joined, and a "paid" mark is never taken away:
            // many graduates were marked paid by hand, with no payment records behind it.
            foreach ($joined as [$enrollment, $wasPaid]) {
                $this->payments->recalculateEnrollmentState($enrollment);
                if ($wasPaid) {
                    $enrollment->forceFill(['payment_status' => 'completed', 'certificate_blocked' => false])->save();
                    $enrollment->paymentPlan?->update(['payment_status' => 'completed', 'balance' => 0]);
                }
            }
        });

        Log::info('Accounts merged', ['kept' => $keep->id, 'merged' => $spare->id, 'by' => auth()->id()]);
    }

    private function mergeStudentRecords(User $keep, User $spare): ?Student
    {
        $keepStudent = Student::where('user_id', $keep->id)->first();
        $spareStudent = Student::where('user_id', $spare->id)->first();

        if (!$spareStudent) {
            return $keepStudent;
        }
        if (!$keepStudent) {
            $spareStudent->update(['user_id' => $keep->id]);

            return $spareStudent;
        }

        foreach (self::STUDENT_TABLES as $table) {
            DB::table($table)->where('student_id', $spareStudent->id)->update(['student_id' => $keepStudent->id]);
        }
        // Exam lists name students by id.
        $quizzes = Quiz::where(fn ($q) => $q->whereNotNull('excluded_student_ids')->orWhereNotNull('extended_until'))->get();
        foreach ($quizzes as $quiz) {
            $swap = fn ($id) => (int) $id === $spareStudent->id ? $keepStudent->id : (int) $id;
            $excluded = collect($quiz->excluded_student_ids ?? [])->map($swap)->unique()->values()->all();
            $extended = collect($quiz->extended_until ?? [])->mapWithKeys(fn ($until, $id) => [$swap($id) => $until])->all();
            $quiz->forceFill(['excluded_student_ids' => $excluded ?: null, 'extended_until' => $extended ?: null])->save();
        }
        $spareStudent->delete();

        return $keepStudent;
    }

    /** @return array<int, array{0: Enrollment, 1: bool}> joined enrolments that took the spare's payments, and whether either was marked paid */
    private function mergeEnrollments(User $keep, User $spare, ?Student $keepStudent): array
    {
        $joined = [];
        foreach (Enrollment::where('user_id', $spare->id)->get() as $spareEnrollment) {
            $keepEnrollment = Enrollment::where('user_id', $keep->id)->where('course_id', $spareEnrollment->course_id)->first();

            if (!$keepEnrollment) {
                $spareEnrollment->update(['user_id' => $keep->id, 'student_id' => $keepStudent?->id ?? $spareEnrollment->student_id]);
                continue;
            }

            // Both were enrolled in this course: everything on the spare's enrolment joins the kept one, and the
            // kept one takes whichever is further along (a graduate's "Completed", date and grade must not be lost).
            $rank = fn ($s) => ['Completed' => 4, 'In Progress' => 3, 'Active' => 3, 'Enrolled' => 2][$s] ?? 1;
            $better = [];
            if ($rank($spareEnrollment->enrollment_status) > $rank($keepEnrollment->enrollment_status)) {
                $better['enrollment_status'] = $spareEnrollment->enrollment_status;
            }
            foreach (['completion_date', 'certificate_date', 'final_grade', 'intake_id'] as $col) {
                if ($keepEnrollment->{$col} === null && $spareEnrollment->{$col} !== null) {
                    $better[$col] = $spareEnrollment->{$col};
                }
            }
            if ($spareEnrollment->certificate_issued && !$keepEnrollment->certificate_issued) {
                $better['certificate_issued'] = true;
            }
            if ((float) $spareEnrollment->progress > (float) $keepEnrollment->progress) {
                $better['progress'] = $spareEnrollment->progress;
            }
            $wasPaid = $keepEnrollment->payment_status === 'completed' || $spareEnrollment->payment_status === 'completed';
            if ($wasPaid) {
                $better += ['payment_status' => 'completed', 'certificate_blocked' => false];
            }
            if ($better) {
                $keepEnrollment->forceFill($better)->save();
            }
            $paymentsMove = DB::table('payments')->where('enrollment_id', $spareEnrollment->id)->exists();

            DB::table('enrollment_payment_plans')->where('enrollment_id', $spareEnrollment->id)->delete();
            foreach (array_diff(self::ENROLLMENT_TABLES, ['enrollment_payment_plans']) as $table) {
                DB::statement("UPDATE IGNORE `{$table}` SET enrollment_id = ? WHERE enrollment_id = ?", [$keepEnrollment->id, $spareEnrollment->id]);
                DB::table($table)->where('enrollment_id', $spareEnrollment->id)->delete();
            }
            $spareEnrollment->delete();
            if ($paymentsMove) {
                $joined[] = [$keepEnrollment->fresh(), $wasPaid];
            }
        }

        return $joined;
    }

    /**
     * Groups of live student accounts that look like one person: same phone number, or same first and last name.
     *
     * @return array<int, array{reason: string, users: \Illuminate\Support\Collection}>
     */
    public function suspectedDuplicates(): array
    {
        $groups = [];

        foreach (User::whereNotNull('phone_key')->groupBy('phone_key')->havingRaw('COUNT(*) > 1')->pluck('phone_key') as $key) {
            $groups[] = ['reason' => 'Same phone number', 'ids' => User::where('phone_key', $key)->orderBy('id')->pluck('id')->all()];
        }
        $names = User::selectRaw('LOWER(TRIM(first_name)) f, LOWER(TRIM(last_name)) l')
            ->groupByRaw('LOWER(TRIM(first_name)), LOWER(TRIM(last_name))')->havingRaw('COUNT(*) > 1')->get();
        foreach ($names as $n) {
            $groups[] = ['reason' => 'Same name', 'ids' => User::whereRaw('LOWER(TRIM(first_name)) = ? AND LOWER(TRIM(last_name)) = ?', [$n->f, $n->l])
                ->orderBy('id')->pluck('id')->all()];
        }

        // Groups that share an account are one person: Mary with the same phone on two accounts and the same
        // name on a third is one card, not two.
        $merged = [];
        foreach ($groups as $g) {
            $hit = array_keys(array_filter($merged, fn ($m) => array_intersect($m['ids'], $g['ids'])));
            $ids = $g['ids'];
            $reasons = [$g['reason']];
            foreach ($hit as $i) {
                $ids = array_merge($ids, $merged[$i]['ids']);
                $reasons = array_merge($reasons, $merged[$i]['reasons']);
                unset($merged[$i]);
            }
            $merged[] = ['ids' => array_values(array_unique($ids)), 'reasons' => array_values(array_unique($reasons))];
        }

        $out = [];
        foreach ($merged as $g) {
            $users = User::with(['student', 'enrollments.course'])->whereIn('id', $g['ids'])->orderBy('id')->get();
            // Staff accounts (test logins, teachers) are not students to merge.
            if (!$users->every(fn ($u) => self::isStudentOnly($u))) {
                continue;
            }
            $reason = count($g['reasons']) > 1 ? 'Same name and phone number' : $g['reasons'][0];
            $out[] = ['reason' => $reason, 'users' => $users];
        }

        return $out;
    }
}
