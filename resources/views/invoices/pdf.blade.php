<style>
body { font-family: Georgia, serif; color: #000; }
.header { border-bottom: 1px solid #000; padding-bottom: 10px; margin-bottom: 16px; }
.header h1 { color: #000; font-size: 20px; margin: 0; }
.header p { color: #000; font-size: 10px; margin: 0; }
.doc-title { font-size: 18px; color: #000; margin: 16px 0 8px; }
.details-table { width: 100%; margin-bottom: 16px; }
.details-table td { padding: 4px 0; font-size: 11px; }
.details-table td.label { font-weight: bold; width: 30%; }
.items-table { width: 100%; border-collapse: collapse; margin: 16px 0; }
.items-table th { border: 1px solid #000; padding: 8px; text-align: left; font-size: 11px; font-weight: bold; }
.items-table td { border: 1px solid #000; padding: 8px; font-size: 11px; }
.footer { margin-top: 32px; padding-top: 10px; border-top: 1px solid #000; font-size: 10px; color: #000; text-align: center; }
</style>

<table cellpadding="0" cellspacing="0" width="100%">
    <tr>
        <td width="18%">@if(is_file(public_path('assets/images/certificate/edutrack-logo.png')))<img src="{{ public_path('assets/images/certificate/edutrack-logo.png') }}" width="70">@endif</td>
        <td width="82%"><span style="font-size: 15px; font-weight: bold;">EDUTRACK COMPUTER TRAINING COLLEGE</span><br><span style="font-size: 10px;">A Skills Training College | Kalomo District, Southern Province<br>Tel: 0965992967 | 0770666937 | edutrackzambia@gmail.com</span></td>
    </tr>
</table>
<table cellpadding="0" cellspacing="0" width="100%"><tr><td style="border-bottom: 1px solid #000; height: 6px;"></td></tr><tr><td style="height: 14px;"></td></tr></table>
<div class="doc-title">RECEIPT</div>

<table class="details-table" cellpadding="3">
    <tr><td class="label">Receipt Number:</td><td>{{ $invoice_number }}</td></tr>
    <tr><td class="label">Date:</td><td>{{ $invoice_date }}</td></tr>
</table>

<br><div style="font-size: 11px; line-height: 1.5;">
    <strong>Received from:</strong><br>
    {{ $student_name }}<br>
    {{ $student_email }}<br>
    {{ $student_phone }}
</div>

<table class="items-table" cellpadding="7" border="1">
    <thead>
        <tr>
            <th width="72%">Description</th>
            <th width="28%" style="text-align: right;">Amount ({{ $currency }})</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td width="72%">{{ $course_title }}</td>
            <td width="28%" style="text-align: right;">{{ number_format($amount, 2) }}</td>
        </tr>
        @if($discount > 0)
        <tr>
            <td width="72%">Discount</td>
            <td width="28%" style="text-align: right;">-{{ number_format($discount, 2) }}</td>
        </tr>
        @endif
        <tr>
            <td width="72%" style="text-align: right;"><strong>AMOUNT PAID</strong></td>
            <td width="28%" style="text-align: right;"><strong>{{ number_format($total, 2) }}</strong></td>
        </tr>
        @if(!is_null($balance))
        <tr>
            <td width="72%" style="text-align: right;">Balance still to pay on this course</td>
            <td width="28%" style="text-align: right;">{{ number_format($balance, 2) }}</td>
        </tr>
        @endif
    </tbody>
</table>

<br><div style="font-size: 11px; line-height: 1.5;">
    <strong>Payment details:</strong><br>
    Method: {{ $payment_method }}<br>
    Transaction Reference: {{ $transaction_id }}
</div>

<div class="footer">
    <p>Thank you for choosing Edutrack Computer Training College</p>
    <p>This is a computer-generated receipt and does not require a signature.</p>
</div>
