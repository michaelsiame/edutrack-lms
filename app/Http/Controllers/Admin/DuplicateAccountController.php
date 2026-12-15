<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use App\Services\AccountMergeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * People with two or three accounts (they could not get in, so they signed up again). Admin picks the account to
 * keep and folds the others into it; see AccountMergeService.
 */
class DuplicateAccountController extends Controller
{
    public function index(AccountMergeService $merger)
    {
        $groups = collect($merger->suspectedDuplicates())->map(function ($group) {
            $rows = $group['users']->map(fn (User $u) => $this->summary($u));
            // Suggest keeping the account with the most on it: money, exams, enrolments, a real email, a recent sign-in.
            $suggested = $rows->sortByDesc(fn ($r) => [$r['paid'] > 0 || $r['discount'] > 0, $r['attempts'], $r['enrolments'], $r['real_email'], $r['last_login']?->timestamp ?? 0])->first();

            return ['reason' => $group['reason'], 'rows' => $rows, 'suggested' => $suggested['user']->id];
        });

        return view('admin.duplicates.index', ['groups' => $groups]);
    }

    public function merge(Request $request, AccountMergeService $merger)
    {
        $validated = $request->validate([
            'keep_id' => 'required|integer|exists:users,id',
            'merge_ids' => 'required|array|min:1',
            'merge_ids.*' => 'integer|exists:users,id',
        ], [
            'merge_ids.required' => 'Tick at least one account to fold into the one you keep.',
        ]);

        $keep = User::findOrFail($validated['keep_id']);
        $spares = User::whereIn('id', array_diff($validated['merge_ids'], [$keep->id]))->get();
        if ($spares->isEmpty()) {
            return back()->with('error', 'Tick at least one account other than the one you keep.');
        }

        foreach ($spares as $spare) {
            if ($why = $merger->refusal($keep, $spare)) {
                return back()->with('error', $why);
            }
        }
        foreach ($spares as $spare) {
            $merger->merge($keep, $spare);
        }

        return redirect()->route('admin.duplicates.index')->with('success',
            $keep->full_name.': '.$spares->count().' '.($spares->count() === 1 ? 'account' : 'accounts').' folded into '.$keep->email.'. '
            .'Their old email and password still sign them in.');
    }

    private function summary(User $u): array
    {
        $studentId = $u->student?->id;

        return [
            'user' => $u,
            'real_email' => $u->hasRealEmail(),
            'last_login' => $u->last_login,
            'enrolments' => $u->enrollments->count(),
            'courses' => $u->enrollments->map(fn ($e) => $e->course?->title)->filter()->implode(', '),
            'paid' => $studentId ? (float) Payment::where('student_id', $studentId)->where('payment_status', 'Completed')->sum('amount') : 0,
            'discount' => $studentId ? (float) Payment::where('student_id', $studentId)->where('payment_status', 'Completed')->sum('discount_amount') : 0,
            'attempts' => $studentId ? DB::table('quiz_attempts')->where('student_id', $studentId)->count() : 0,
        ];
    }
}
