<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use TCPDF;

class InvoiceService
{
    public function generateInvoice(Payment $payment): Invoice
    {
        return DB::transaction(function () use ($payment) {
            // What was paid is the total; a discount recorded on the payment is
            // shown on top of it. The course discount price is already in what
            // the student was asked to pay, so it is not taken off again.
            $paid = (float) $payment->amount;
            $discount = max(0, (float) ($payment->discount_amount ?? 0));

            return Invoice::create([
                'payment_id' => $payment->payment_id,
                'student_id' => $payment->student_id,
                'course_id' => $payment->course_id,
                'invoice_number' => $this->nextNumber(),
                'amount' => $paid + $discount,
                'discount' => $discount,
                'tax' => 0,
                'total' => $paid,
                'currency' => $payment->currency ?? 'ZMW',
                'payment_method' => $payment->payment_method ?? 'N/A',
                'description' => 'Payment for: ' . ($payment->course?->title ?? 'Course'),
                'invoice_date' => now(),
                'due_date' => null,
                'status' => 'paid',
            ]);
        });
    }

    /**
     * Next receipt number for this year, INV-YYYY-00001, from the highest one
     * issued (a count would repeat a number after any receipt is deleted).
     */
    protected function nextNumber(): string
    {
        $prefix = 'INV-' . now()->format('Y') . '-';

        $last = Invoice::where('invoice_number', 'like', $prefix . '%')
            ->lockForUpdate()
            ->selectRaw('MAX(CAST(SUBSTRING(invoice_number, ' . (strlen($prefix) + 1) . ') AS UNSIGNED)) as seq')
            ->value('seq');

        return $prefix . str_pad((string) (($last ?? 0) + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * Receipt for a registration fee. Invoices belong to a course, so this one
     * is drawn from the payment alone and not stored.
     */
    public function registrationReceiptPdf(Payment $payment): string
    {
        $invoice = new Invoice([
            'payment_id' => $payment->payment_id,
            'student_id' => $payment->student_id,
            'invoice_number' => 'REG-' . str_pad((string) $payment->payment_id, 5, '0', STR_PAD_LEFT),
            'amount' => (float) $payment->amount,
            'discount' => 0,
            'tax' => 0,
            'total' => (float) $payment->amount,
            'currency' => $payment->currency ?? 'ZMW',
            'payment_method' => $payment->payment_method ?? 'N/A',
            'description' => 'Registration fee',
            'invoice_date' => $payment->payment_date ?? $payment->created_at ?? now(),
            'status' => 'paid',
        ]);
        $invoice->setRelation('payment', $payment);
        $invoice->setRelation('student', $payment->student);
        $invoice->setRelation('course', null);

        return $this->generatePdf($invoice);
    }

    public function generatePdf(Invoice $invoice): string
    {
        $pdf = new TCPDF('P', 'mm', 'A4');
        $pdf->SetCreator('Edutrack LMS');
        $pdf->SetAuthor('Edutrack Computer Training College');
        $pdf->SetTitle('Receipt - ' . $invoice->invoice_number);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->SetFont('dejavuserif', '', 10);
        $pdf->AddPage();

        $data = $this->getInvoiceData($invoice);
        $html = view('invoices.pdf', $data)->render();
        $pdf->writeHTML($html, true, false, true, false, '');

        return $pdf->Output('', 'S');
    }

    public function getInvoiceData(Invoice $invoice): array
    {
        if ($invoice->exists) {
            $invoice->load(['student', 'course', 'payment']);
        }
        $isRegistration = !$invoice->course_id && $invoice->description === 'Registration fee';

        return [
            'invoice' => $invoice,
            'student_name' => $invoice->student?->full_name ?? 'Unknown',
            'student_email' => $invoice->student?->email ?? '',
            'student_phone' => $invoice->student?->phone ?? '',
            'course_title' => $isRegistration ? 'Registration fee' : ($invoice->course?->title ?? 'Unknown Course'),
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => $invoice->invoice_date?->format('F d, Y') ?? now()->format('F d, Y'),
            'amount' => $invoice->amount,
            'discount' => $invoice->discount,
            'tax' => $invoice->tax,
            'total' => $invoice->total,
            'currency' => $invoice->currency ?? 'ZMW',
            'payment_method' => ucfirst(str_replace('_', ' ', $invoice->payment_method ?? 'N/A')),
            'transaction_id' => $invoice->payment?->transaction_id ?? 'N/A',
            'description' => $invoice->description,
            'balance' => $isRegistration ? null : $invoice->payment?->enrollment?->balanceDue(),
        ];
    }
}
