<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Receipt - {{ $attendee->name ?: $attendee->uuid }}</title>
    <style>
        @page { margin: 34px 42px; }
        body { color: #202b36; font-family: DejaVu Sans, sans-serif; font-size: 10px; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .top { border-bottom: 2px solid #00629b; padding-bottom: 16px; }
        .brand { width: 65%; vertical-align: top; }
        .brand-logo { float: left; height: 52px; margin-right: 12px; width: 52px; }
        .brand-name { color: #003b63; font-size: 15px; font-weight: bold; padding-top: 5px; }
        .brand-detail { color: #687580; font-size: 9px; line-height: 1.5; }
        .invoice-head { text-align: right; vertical-align: top; }
        .invoice-title { color: #17823b; font-size: 23px; font-weight: bold; letter-spacing: .4px; }
        .invoice-meta { color: #4c5963; font-size: 9px; line-height: 1.6; }
        .section { color: #27343e; font-size: 10px; font-weight: bold; margin: 25px 0 7px; text-transform: uppercase; }
        .bill-to td { color: #5e6a73; line-height: 1.55; vertical-align: top; }
        .bill-to strong { color: #202b36; }
        .items { margin-top: 22px; }
        .items th { background: #e8f1ec; color: #202b36; font-size: 9px; padding: 8px 7px; text-align: left; }
        .items td { border-bottom: 1px solid #d8dee2; padding: 10px 7px; vertical-align: top; }
        .items .right { text-align: right; }
        .item-name { font-weight: bold; }
        .item-detail { color: #6f7a82; font-size: 9px; margin-top: 3px; }
        .totals { margin-top: 12px; width: 48%; }
        .totals td { padding: 4px 0; }
        .totals td:last-child { text-align: right; }
        .totals .balance td { border-top: 1px solid #aab4ba; color: #17823b; font-size: 12px; font-weight: bold; padding-top: 8px; }
        .delivery { margin-top: 26px; }
        .delivery th { color: #687580; font-size: 9px; font-weight: normal; padding: 6px 7px; text-align: left; }
        .delivery td { border-top: 1px solid #d8dee2; padding: 7px; }
        .muted { color: #687580; }
        .received { background: #e8f3eb; border: 1px solid #a6c9ae; color: #176b32; margin-top: 25px; padding: 10px 12px; }
        .pending { background: #f4f5f6; border: 1px solid #d4dadd; color: #56636c; margin-top: 25px; padding: 10px 12px; }
        .footer { color: #89939a; font-size: 8px; margin-top: 28px; text-align: center; }
    </style>
</head>
<body>
    <table class="top"><tr>
        <td class="brand">
            @if ($logoDataUri)<img class="brand-logo" src="{{ $logoDataUri }}" alt="IEEE AIUB logo">@endif
            <div class="brand-name">IEEE AIUB Student Branch</div>
            <div class="brand-detail">Member orientation and kit distribution<br>American International University-Bangladesh</div>
        </td>
        <td class="invoice-head"><div class="invoice-title">RECEIPT</div><div class="invoice-meta">{{ $attendee->uuid }}<br>ISSUED: {{ now()->format('Y-m-d') }}<br>RECORD: ATTENDEE</div></td>
    </tr></table>

    <div class="section">Bill to</div>
    <table class="bill-to"><tr>
        <td width="55%"><strong>{{ $attendee->name ?: 'Unnamed attendee' }}</strong><br>AIUB ID: {{ $attendee->aiub_id ?: '-' }}<br>{{ $attendee->email ?: 'No profile email recorded' }}</td>
        <td><strong>Receipt status</strong><br>{{ $attendee->received ? 'Received' : 'Pending' }}<br>{{ $attendee->received_at?->toDayDateTimeString() ?: 'No receipt timestamp' }}</td>
    </tr></table>

    <table class="items"><thead><tr><th width="7%">#</th><th>ITEM</th><th width="13%">UNIT</th><th class="right" width="13%">QTY</th><th class="right" width="18%">AMOUNT</th></tr></thead><tbody><tr>
        <td>1</td><td><div class="item-name">Member orientation kit</div><div class="item-detail">Receipt record for attendee collection</div></td><td>kit</td><td class="right">1</td><td class="right">{{ $attendee->amount_paid ?: ($attendee->membership_cost !== null ? number_format((float) $attendee->membership_cost, 2) : '-') }}</td>
    </tr></tbody></table>

    <table class="totals"><tr><td>SUBTOTAL</td><td>{{ $attendee->amount_paid ?: ($attendee->membership_cost !== null ? number_format((float) $attendee->membership_cost, 2) : '-') }}</td></tr><tr class="balance"><td>RECEIPT STATUS</td><td>{{ $attendee->received ? 'RECEIVED' : 'PENDING' }}</td></tr></table>

    <div class="section">Delivery record</div>
    <table class="delivery"><thead><tr><th width="22%">MESSAGE</th><th width="28%">STATUS</th><th>RECIPIENT</th><th width="22%">SENT AT</th></tr></thead>
        <tr><td>Invitation</td><td>{{ $attendee->invitation_email_status ? ucfirst($attendee->invitation_email_status) : 'Not sent' }}</td><td class="muted">{{ $attendee->invitation_email_recipient ?: '-' }}</td><td class="muted">{{ $attendee->invitation_email_sent_at?->toDayDateTimeString() ?: '-' }}</td></tr>
        <tr><td>Reminder</td><td>{{ $attendee->reminder_email_status ? ucfirst($attendee->reminder_email_status) : 'Not sent' }}</td><td class="muted">{{ $attendee->reminder_email_recipient ?: '-' }}</td><td class="muted">{{ $attendee->reminder_email_sent_at?->toDayDateTimeString() ?: '-' }}</td></tr>
    </table>

    @if ($attendee->received)<div class="received"><strong>Receipt received successfully.</strong> Recorded {{ $attendee->received_at?->toDayDateTimeString() ?: 'without a timestamp' }}.</div>@else<div class="pending"><strong>Receipt pending.</strong> No collection has been recorded for this attendee.</div>@endif
    <div class="footer">This document is an internal attendance and delivery record.</div>
</body>
</html>
