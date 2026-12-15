<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentPaymentPlan;
use App\Models\Intake;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\RegistrationFee;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use App\Services\InvoiceService;
use App\Services\PaymentVerificationService;
use App\Services\StudentNumberService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * "Register at the desk": one form for a student who comes to the office. It finds or makes the account,
 * records the registration fee, enrols them, books what they paid and any discount, and hands back the
 * sign-in details and receipt. Before (16 Dec 2026) this took three screens, and a waived fee could only be
 * entered as a payment of the full fee, which counted money that was never received.
 */
class DeskController extends Controller
{
    public function create(Request $request)
    {
        $courses = Course::with(['intakes' => fn ($q) => $q->orderBy('name')])->orderBy('title')->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'title' => $c->title,
                'price' => (float) ($c->discount_price ?? $c->price ?? 0),
                'intakes' => $c->intakes->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'price' => $i->effective_price !== null ? (float) $i->effective_price : null])->values(),
            ]);

        $paidReg = RegistrationFee::where('payment_status', 'completed')->pluck('user_id')->flip();
        $students = User::whereDoesntHave('roles', fn ($q) => $q->where('role_id', '!=', Role::STUDENT))
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'email', 'phone'])
            ->map(fn ($u) => [
                'id' => $u->id,
                'name' => trim($u->first_name.' '.$u->last_name),
                'detail' => trim(($u->phone ? $u->phone.' · ' : '').$u->email),
                'regPaid' => isset($paidReg[$u->id]),
            ]);

        return view('admin.desk.create', [
            'courses' => $courses,
            'students' => $students,
            'methods' => PaymentMethod::where('is_active', true)->orderBy('method_name')->get(),
            'regFee' => (float) setting('registration_fee', 150),
            'selected' => $request->integer('user') ?: null,
        ]);
    }

    public function store(Request $request, PaymentVerificationService $verifier)
    {
        $v = $request->validate([
            'who' => 'required|in:existing,new',
            'user_id' => 'required_if:who,existing|nullable|integer|exists:users,id',
            'first_name' => 'required_if:who,new|nullable|string|max:50',
            'last_name' => 'required_if:who,new|nullable|string|max:50',
            'phone' => ['required_if:who,new', 'nullable', 'string', 'max:20'],
            'email' => 'nullable|email:rfc,filter|max:100',
            'course_id' => 'required|integer|exists:courses,id',
            'intake_id' => 'nullable|integer|exists:intakes,id',
            'mode' => 'required|in:online,in_person,hybrid',
            'funding_source' => 'required|in:self,cdf,bursary,employer',
            'registration' => 'required|in:paid,already,waived',
            'amount' => 'nullable|numeric|min:0',
            'discount' => 'required|in:none,rest,amount',
            'discount_amount' => 'required_if:discount,amount|nullable|numeric|min:0',
            'discount_reason' => 'required_unless:discount,none|nullable|string|max:200',
            'payment_method_id' => 'required|exists:payment_methods,payment_method_id',
            'reference' => 'nullable|string|max:100',
            'confirmed_details' => 'nullable|boolean',
        ], [
            'user_id.required_if' => 'Choose the student, or switch to New student.',
            'phone.required_if' => 'Type the student\'s phone number. They sign in with it.',
            'discount_reason.required_unless' => 'Say why there is a discount, for example "December promotion".',
        ]);

        $course = Course::findOrFail($v['course_id']);
        $intake = !empty($v['intake_id']) ? Intake::find($v['intake_id'])
            : ($course->defaultIntake ?? ($course->intakes()->exists() ? null : $course->openIntake()));
        if (!$intake || $intake->course_id !== $course->id) {
            return back()->withInput()->with('error', 'Choose which intake of '.$course->title.' this student joins.');
        }

        // A new student: stop a second account before it is made (same checks as the public sign-up).
        if ($v['who'] === 'new') {
            $key = Phone::key($v['phone']);
            if (!$key) {
                return back()->withInput()->withErrors(['phone' => 'That phone number looks wrong. Type it like 0977 123 456.']);
            }
            if ($same = User::where('phone_key', $key)->first()) {
                return back()->withInput()->withErrors(['phone' => 'This phone number already has an account: '.$same->full_name.' ('.$same->email.'). Choose "Already has an account" and pick them.']);
            }
            if (!empty($v['email']) && ($same = User::candidatesForLogin($v['email'])->first())) {
                return back()->withInput()->withErrors(['email' => 'This email already has an account: '.$same->full_name.'. Choose "Already has an account" and pick them.']);
            }
            if (!$request->boolean('confirmed_details')) {
                $sameName = User::whereRaw('LOWER(TRIM(first_name)) = ? AND LOWER(TRIM(last_name)) = ?', [mb_strtolower(trim($v['first_name'])), mb_strtolower(trim($v['last_name']))])->first();
                $warnings = [];
                if ($sameName) {
                    $warnings[] = $sameName->full_name.' already has an account ('.($sameName->phone ?: 'no phone').', '.$sameName->email.'). If it is the same person, choose "Already has an account" instead.';
                }
                if (!empty($v['email']) && ($s = RegisterController::emailSuggestion($v['email']))) {
                    $warnings[] = 'Check the email: did they mean '.$s.'?';
                }
                if ($warnings) {
                    return back()->withInput()->with('desk_warnings', $warnings);
                }
            }
        }

        $password = null;
        $result = DB::transaction(function () use ($v, $course, $intake, $verifier, &$password) {
            // 1. The person.
            if ($v['who'] === 'existing') {
                $user = User::findOrFail($v['user_id']);
            } else {
                $password = 'Edu'.random_int(1000, 9999).Str::upper(Str::random(1)).'x';
                $email = ($v['email'] ?? null) ?: Phone::key($v['phone']).'.'.Str::lower(Str::random(4)).'@nomail.edutrackzambia.com';
                $user = User::create([
                    'first_name' => trim($v['first_name']), 'last_name' => trim($v['last_name']),
                    'username' => RegisterController::uniqueUsername($email), 'email' => $email, 'phone' => trim($v['phone']),
                    'password_hash' => Hash::make($password), 'status' => 'active', 'email_verified' => false,
                ]);
                UserRole::create(['user_id' => $user->id, 'role_id' => Role::STUDENT]);
            }
            $student = $user->student ?: Student::create([
                'user_id' => $user->id,
                'student_number' => StudentNumberService::generate((int) now()->year),
                'enrollment_date' => now(),
            ]);

            // 2. Registration fee.
            $regPayment = null;
            $hasReg = RegistrationFee::where('user_id', $user->id)->where('payment_status', 'completed')->exists();
            if (!$hasReg && $v['registration'] !== 'already') {
                $fee = (float) setting('registration_fee', 150);
                $regAmount = $v['registration'] === 'paid' ? $fee : 0;
                $reference = 'REG-DESK-'.$user->id.'-'.now()->format('YmdHis');
                // registration_fees.payment_method only knows three ways; the real one goes in the note.
                $methodName = (string) PaymentMethod::where('payment_method_id', $v['payment_method_id'])->value('method_name');
                RegistrationFee::create([
                    'user_id' => $user->id, 'student_id' => $student->id, 'amount' => $regAmount, 'currency' => 'ZMW',
                    'payment_status' => 'pending', 'reference' => $reference, 'phone_number' => $user->phone,
                    'payment_method' => match (true) {
                        str_contains(strtolower($methodName), 'mobile') => 'mobile_money',
                        str_contains(strtolower($methodName), 'transfer') => 'bank_transfer',
                        default => 'bank_deposit',
                    },
                    'notes' => $regAmount > 0 ? 'Paid at the desk ('.$methodName.')' : 'Waived at the desk',
                ]);
                $regPayment = Payment::create([
                    'student_id' => $student->id, 'course_id' => null, 'enrollment_id' => null, 'amount' => $regAmount,
                    'discount_amount' => $fee - $regAmount, 'currency' => 'ZMW', 'payment_type' => 'registration',
                    'payment_status' => 'Pending', 'transaction_id' => $reference, 'payment_method_id' => $v['payment_method_id'],
                    'notes' => $regAmount > 0 ? 'Registration fee paid at the desk' : 'Registration fee waived at the desk',
                ]);
                $verifier->verifyPayment($regPayment);
            }

            // 3. Enrolment (or the one they already have).
            $enrollment = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();
            if (!$enrollment) {
                $price = (float) ($intake->effective_price ?? $course->discount_price ?? $course->price ?? 0);
                $enrollment = Enrollment::create([
                    'user_id' => $user->id, 'student_id' => $student->id, 'course_id' => $course->id, 'intake_id' => $intake->id,
                    'enrolled_at' => now(), 'enrollment_status' => 'Enrolled', 'payment_status' => $price <= 0 ? 'completed' : 'pending',
                    'amount_paid' => 0, 'certificate_blocked' => $price > 0, 'mode' => $v['mode'], 'funding_source' => $v['funding_source'],
                ]);
                EnrollmentPaymentPlan::create([
                    'enrollment_id' => $enrollment->id, 'user_id' => $user->id, 'course_id' => $course->id, 'total_fee' => $price,
                    'total_paid' => 0, 'currency' => 'ZMW', 'payment_status' => $price <= 0 ? 'completed' : 'pending',
                ]);
            }

            // 4. The course fee paid now, and any discount (booked as a discount, never as money received).
            $amount = round((float) ($v['amount'] ?? 0), 2);
            $outstanding = $enrollment->fresh()->balanceDue();
            $discount = match ($v['discount']) {
                'rest' => max(0, round($outstanding - $amount, 2)),
                'amount' => min(round((float) $v['discount_amount'], 2), max(0, $outstanding - $amount)),
                default => 0,
            };
            $coursePayment = null;
            if ($amount > 0 || $discount > 0) {
                $coursePayment = Payment::create([
                    'student_id' => $student->id, 'course_id' => $course->id, 'enrollment_id' => $enrollment->id,
                    'amount' => $amount, 'discount_amount' => $discount, 'currency' => 'ZMW',
                    'payment_type' => ($amount + $discount) >= $outstanding ? 'course_fee' : 'partial_payment',
                    'payment_status' => 'Pending', 'payment_method_id' => $v['payment_method_id'],
                    'transaction_id' => ($v['reference'] ?? null) ?: null,
                    'notes' => trim('Desk. '.($discount > 0 ? 'Discount K'.number_format($discount, 2).': '.($v['discount_reason'] ?? '') : '')),
                ]);
                $verifier->verifyPayment($coursePayment);
            }

            return ['user' => $user, 'enrollment' => $enrollment->fresh(), 'reg' => $regPayment, 'course' => $coursePayment];
        });

        return redirect()->route('admin.desk.done', $result['enrollment'])->with('desk_done', [
            'password' => $password,
            'reg_payment' => $result['reg']?->payment_id,
            'course_payment' => $result['course']?->payment_id,
        ]);
    }

    /** What to tell the student, and the papers to print. */
    public function done(Enrollment $enrollment)
    {
        $enrollment->load(['user', 'course', 'intake']);
        $done = session('desk_done', []);

        return view('admin.desk.done', [
            'enrollment' => $enrollment,
            'user' => $enrollment->user,
            'password' => $done['password'] ?? null,
            'payments' => Payment::whereIn('payment_id', array_filter([$done['reg_payment'] ?? null, $done['course_payment'] ?? null]))->get(),
        ]);
    }

    /** The same receipt the student downloads, for the office to print. */
    public function receipt(Payment $payment, InvoiceService $service)
    {
        if (!$payment->course_id) {
            return response($service->registrationReceiptPdf($payment), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="receipt-REG-'.$payment->payment_id.'.pdf"',
            ]);
        }
        $invoice = $payment->invoice ?: $service->generateInvoice($payment);

        return response($service->generatePdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="receipt-'.$payment->payment_id.'.pdf"',
        ]);
    }
}
