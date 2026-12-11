<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Invoice {{ $sale->invoice_number }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #1f2937;
            font-size: 12px;
            margin: 24px;
        }
        .header {
            width: 100%;
            border-bottom: 2px solid #0f766e;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .logo {
            height: 60px;
            width: auto;
        }
        .company-name {
            font-size: 18px;
            font-weight: bold;
            color: #0f766e;
        }
        .muted {
            color: #6b7280;
            font-size: 11px;
        }
        .invoice-title {
            text-align: right;
        }
        .invoice-title h1 {
            margin: 0;
            font-size: 20px;
            color: #111827;
        }
        .info-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .info-grid td {
            vertical-align: top;
            width: 50%;
            padding: 6px 8px;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .items-table th {
            background: #0f766e;
            color: #ffffff;
            text-align: left;
            padding: 8px;
            font-size: 11px;
        }
        .items-table td {
            border-bottom: 1px solid #e5e7eb;
            padding: 8px;
        }
        .text-right {
            text-align: right;
        }
        .totals-table {
            width: 45%;
            margin-left: auto;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 5px 8px;
            border-bottom: 1px solid #e5e7eb;
        }
        .totals-table .grand td {
            font-weight: bold;
            font-size: 13px;
            background: #f0fdfa;
            border-top: 2px solid #0f766e;
        }
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: bold;
            background: #e5e7eb;
            color: #111827;
        }
        .footer {
            margin-top: 28px;
            padding-top: 10px;
            border-top: 1px solid #e5e7eb;
            font-size: 10px;
            color: #6b7280;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td style="width: 65%; vertical-align: middle;">
                    @if (!empty($logoDataUri))
                        <img src="{{ $logoDataUri }}" alt="Anka Integrated Farms" class="logo" /><br />
                    @endif
                    <div class="company-name">Anka Integrated Farms Limited</div>
                    <div class="muted">{{ $sale->farm->name }} ({{ $sale->farm->code }})@if ($sale->farm->location) &mdash; {{ $sale->farm->location }}@endif</div>
                </td>
                <td class="invoice-title" style="width: 35%; vertical-align: middle;">
                    <h1>SALES INVOICE</h1>
                    <div><strong>{{ $sale->invoice_number }}</strong></div>
                    <div class="muted">Date: {{ $sale->sale_date->format('d M Y') }}</div>
                    <div style="margin-top: 4px;">
                        <span class="badge">{{ strtoupper($sale->payment_status->label()) }}</span>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table class="info-grid">
        <tr>
            <td>
                <strong>Customer</strong><br />
                {{ $sale->customer->name }}<br />
                @if ($sale->customer->phone)Phone: {{ $sale->customer->phone }}<br />@endif
                @if ($sale->customer->email)Email: {{ $sale->customer->email }}<br />@endif
                @if ($sale->customer->address){{ $sale->customer->address }}@endif
            </td>
            <td>
                <strong>Sale Details</strong><br />
                Farm: {{ $sale->farm->name }}<br />
                Status: {{ $sale->status->label() }}<br />
                @if ($sale->notes)Notes: {{ $sale->notes }}@endif
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th>Item</th>
                <th>Unit</th>
                <th class="text-right">Qty</th>
                <th class="text-right">Unit Price (NGN)</th>
                <th class="text-right">Total (NGN)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sale->items as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td>{{ ucfirst($item->unit) }}</td>
                    <td class="text-right">{{ number_format((float) $item->quantity, 2) }}</td>
                    <td class="text-right">{{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="text-right">{{ number_format((float) $item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals-table">
        <tr>
            <td>Subtotal</td>
            <td class="text-right">NGN {{ number_format((float) $sale->subtotal, 2) }}</td>
        </tr>
        @if ((float) $sale->discount_amount > 0)
            <tr>
                <td>Discount</td>
                <td class="text-right">- NGN {{ number_format((float) $sale->discount_amount, 2) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Total Bill</td>
            <td class="text-right">NGN {{ number_format((float) $sale->total_amount, 2) }}</td>
        </tr>
        <tr>
            <td>Amount Paid</td>
            <td class="text-right">NGN {{ number_format((float) $sale->amount_paid, 2) }}</td>
        </tr>
        <tr>
            <td><strong>Balance Owed</strong></td>
            <td class="text-right"><strong>NGN {{ number_format((float) $sale->balance_due, 2) }}</strong></td>
        </tr>
    </table>

    <div class="footer">
        Thank you for doing business with Anka Integrated Farms Limited.
    </div>
</body>
</html>
