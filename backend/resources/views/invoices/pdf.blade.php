{{--
    The invoice as a PDF (rendered by dompdf). dompdf understands simple HTML and
    CSS 2: tables for layout, no flexbox or grid. {{ }} escapes everything, so a
    description like "<script>" prints as text.
--}}
@php
    use App\Support\Money;
    $sections = [
        'fees' => 'Legal fees',
        'expenses' => 'Expenses',
        'pass_through' => 'Pass-through costs (paid on your behalf, billed at cost)',
    ];
    $lines = collect($invoice['lines']);
    $firm = $invoice['firm'] ?? [];
    $date = fn (?string $value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('M j, Y') : '';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice['label'] }}</title>
    <style>
        @page { margin: 48px 52px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1a1a1a; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 11px; margin: 18px 0 6px; text-transform: uppercase; letter-spacing: 0.04em; color: #555; }
        table { width: 100%; border-collapse: collapse; }
        .muted { color: #666; }
        .right { text-align: right; }
        .head td { vertical-align: top; }
        .lines th { text-align: left; font-weight: bold; border-bottom: 1px solid #999; padding: 4px 4px; font-size: 9px; color: #444; }
        .lines td { padding: 5px 4px; border-bottom: 1px solid #e5e5e5; vertical-align: top; }
        .lines .num { text-align: right; white-space: nowrap; }
        .subtotal td { font-weight: bold; border-bottom: none; }
        .totals { width: 45%; margin-left: 55%; margin-top: 14px; }
        .totals td { padding: 3px 4px; }
        .grand td { font-size: 13px; font-weight: bold; border-top: 2px solid #1a1a1a; padding-top: 6px; }
        .stamp { position: fixed; top: 300px; left: 60px; font-size: 96px; font-weight: bold; color: #c00; opacity: 0.12; transform: rotate(-30deg); }
        .footer { margin-top: 28px; padding-top: 10px; border-top: 1px solid #ddd; white-space: pre-line; }
    </style>
</head>
<body>
    @if ($invoice['status'] === 'draft')
        <div class="stamp">DRAFT</div>
    @elseif ($invoice['status'] === 'void')
        <div class="stamp">VOID</div>
    @endif

    <table class="head">
        <tr>
            <td style="width: 55%">
                <h1>{{ $firm['name'] ?? '' }}</h1>
                @if (! empty($firm['address']))<div style="white-space: pre-line">{{ $firm['address'] }}</div>@endif
                <div class="muted">{{ collect([$firm['phone'] ?? null, $firm['email'] ?? null])->filter()->join(' · ') }}</div>
            </td>
            <td class="right">
                <h1>Invoice</h1>
                <div><strong>{{ $invoice['number'] ?? 'Draft (not yet issued)' }}</strong></div>
                @if ($invoice['issued_on'])<div>Issued {{ $date($invoice['issued_on']) }}</div>@endif
                @if ($invoice['due_on'])<div>Due {{ $date($invoice['due_on']) }}</div>@endif
            </td>
        </tr>
    </table>

    <table class="head" style="margin-top: 22px">
        <tr>
            <td style="width: 55%">
                <div class="muted">Bill to</div>
                <div style="white-space: pre-line">{{ $invoice['bill_to'] }}</div>
            </td>
            <td class="right">
                <div class="muted">Matter</div>
                <div>{{ $invoice['matter']['reference'] }} · {{ $invoice['matter']['title'] }}</div>
            </td>
        </tr>
    </table>

    @foreach ($sections as $section => $title)
        @php $rows = $lines->where('section', $section); @endphp
        @continue($rows->isEmpty())

        <h2>{{ $title }}</h2>
        <table class="lines">
            <thead>
                <tr>
                    <th style="width: 70px">Date</th>
                    <th>Description</th>
                    @if ($section === 'fees')
                        <th class="num">Hours</th>
                        <th class="num">Rate</th>
                    @endif
                    <th class="num" style="width: 80px">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $line)
                    <tr>
                        <td>{{ $date($line['date']) }}</td>
                        <td>
                            {{ $line['description'] }}
                            @if ($line['timekeeper'])<div class="muted">{{ $line['timekeeper'] }}</div>@endif
                        </td>
                        @if ($section === 'fees')
                            <td class="num">{{ $line['hours'] ?? '' }}</td>
                            <td class="num">{{ $line['rate_cents'] !== null ? Money::format($line['rate_cents']).'/h' : '' }}</td>
                        @endif
                        <td class="num">{{ Money::format($line['amount_cents']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <table class="totals">
        @if ($invoice['fees_cents'])<tr><td>Legal fees</td><td class="right">{{ Money::format($invoice['fees_cents']) }}</td></tr>@endif
        @if ($invoice['expenses_cents'])<tr><td>Expenses</td><td class="right">{{ Money::format($invoice['expenses_cents']) }}</td></tr>@endif
        @if ($invoice['pass_through_cents'])<tr><td>Pass-through costs</td><td class="right">{{ Money::format($invoice['pass_through_cents']) }}</td></tr>@endif
        @if ($invoice['paid_cents'] > 0)
            <tr class="grand"><td>Total</td><td class="right">{{ Money::format($invoice['total_cents']) }}</td></tr>
            @foreach ($invoice['payments'] ?? [] as $payment)
                <tr><td>Payment received {{ $date($payment['received_on']) }} ({{ $payment['method_label'] }})</td><td class="right">−{{ Money::format($payment['amount_cents']) }}</td></tr>
            @endforeach
            <tr class="grand"><td>{{ $invoice['balance_cents'] === 0 ? 'Paid in full' : 'Balance due' }}</td><td class="right">{{ Money::format($invoice['balance_cents']) }}</td></tr>
        @else
            <tr class="grand"><td>Total due</td><td class="right">{{ Money::format($invoice['total_cents']) }}</td></tr>
        @endif
    </table>

    @if ($invoice['notes'])
        <div style="margin-top: 18px; white-space: pre-line">{{ $invoice['notes'] }}</div>
    @endif

    @if ($invoice['status'] === 'void')
        <p style="color: #c00; margin-top: 18px">This invoice was voided: {{ $invoice['void_reason'] }}</p>
    @endif

    @if (! empty($firm['footer']))
        <div class="footer muted">{{ $firm['footer'] }}</div>
    @endif
</body>
</html>
