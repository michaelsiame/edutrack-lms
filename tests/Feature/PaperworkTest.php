<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AcceptanceLetterService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Paperwork fixes of 7 Dec 2026: receipts download for their owner (payments
 * key on students.id, not users.id), and the CDF fee tables charge
 * accommodation at K500 a month over three-month terms.
 */
class PaperworkTest extends TestCase
{
    use DatabaseTransactions;

    private function studentUser(): array
    {
        DB::table('roles')->insertOrIgnore(['id' => Role::STUDENT, 'role_name' => 'Student']);
        $user = User::create(['username' => 'paper'.uniqid(), 'email' => 'paper-'.uniqid().'@example.com',
            'first_name' => 'Paper', 'last_name' => 'Test', 'password_hash' => bcrypt('x'), 'status' => 'active', 'email_verified' => true]);
        UserRole::create(['user_id' => $user->id, 'role_id' => Role::STUDENT]);
        $student = Student::create(['user_id' => $user->id, 'student_number' => 'P'.uniqid(), 'enrollment_date' => now()]);
        if ($student->id === $user->id) {
            $student->update(['user_id' => null]);
            $student = Student::create(['user_id' => $user->id, 'student_number' => 'P'.uniqid(), 'enrollment_date' => now()]);
        }
        return [$user, $student];
    }

    public function test_a_student_can_download_their_own_receipt_but_not_another(): void
    {
        [$owner, $student] = $this->studentUser();
        [$other] = $this->studentUser();
        $this->assertNotSame($owner->id, $student->id);

        $payment = Payment::create(['student_id' => $student->id, 'amount' => 1500, 'currency' => 'ZMW', 'payment_type' => 'course_fee',
            'payment_status' => 'Completed', 'transaction_id' => 'TEST-'.uniqid()]);

        $this->actingAs($other)->get(route('student.payments.receipt', $payment))->assertForbidden();

        $response = $this->actingAs($owner)->get(route('student.payments.receipt', $payment));
        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_cdf_fee_tables_charge_accommodation_by_the_month(): void
    {
        $s = new AcceptanceLetterService();
        $this->assertSame(1500, AcceptanceLetterService::accommodationPerTerm());

        $three = $s->threeMonthFeeStructure();
        $this->assertEquals(3000, $three['day']['Total']);
        $this->assertEquals(4500, $three['boarding']['Total']);

        $year = $s->oneYearFeeStructure();
        $this->assertCount(4, $year['day'], 'twelve months is four three-month terms');
        $this->assertEquals(11400, AcceptanceLetterService::dayTotal($year));
        $this->assertEquals(5800, AcceptanceLetterService::dayTotal($s->sixMonthFeeStructure()));
    }

    public function test_every_course_gets_the_standard_split_and_monthly_accommodation(): void
    {
        $three = AcceptanceLetterService::standardFeeStructure(3000, 12);
        $this->assertEquals(['Tuition Fees' => 2700, 'Identity Card' => 50, 'Internet' => 100, 'Exam Fees' => 150, 'Total' => 3000], $three['day']);
        $this->assertEquals(1500, $three['boarding']['Accommodation']);
        $this->assertEquals(4500, $three['boarding']['Total']);
        $this->assertSame('3 months', $three['duration']);

        $short = AcceptanceLetterService::standardFeeStructure(850, 2);
        $this->assertEquals(550, $short['day']['Tuition Fees']);
        $this->assertEquals(500, $short['boarding']['Accommodation'], 'a part month counts as a month');
        $this->assertEquals(1350, $short['boarding']['Total']);

        $this->assertSame([], AcceptanceLetterService::standardFeeStructure(0, 8)['day']);
    }
}
