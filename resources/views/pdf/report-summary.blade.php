<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>{{ $report['title'] }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #1f2937;
            font-size: 11px;
            margin: 18px;
        }
        .header {
            border-bottom: 2px solid #0f766e;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .logo {
            height: 48px;
            width: auto;
        }
        .company {
            font-size: 16px;
            font-weight: bold;
            color: #0f766e;
        }
        .title {
            font-size: 16px;
            font-weight: bold;
            text-align: right;
        }
        .muted {
            font-size: 10px;
            color: #6b7280;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .data-table th {
            background: #0f766e;
            color: #ffffff;
            text-align: left;
            padding: 6px;
            font-size: 10px;
        }
        .data-table td {
            border-bottom: 1px solid #e5e7eb;
            padding: 6px;
        }
        .totals-box {
            width: 45%;
            margin-left: auto;
            border: 1px solid #d1d5db;
            background: #f9fafb;
        }
        .totals-box td {
            padding: 5px 8px;
            border-bottom: 1px solid #e5e7eb;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td style="width: 60%; vertical-align: middle;">
                    @if (!empty($logoDataUri))
                        <img src="{{ $logoDataUri }}" alt="Anka Integrated Farms" class="logo" /><br />
                    @endif
                    <div class="company">Anka Integrated Farms Limited</div>
                    <div class="muted">Generated on {{ now()->format('d M Y H:i') }}</div>
                </td>
                <td style="width: 40%; vertical-align: middle;" class="title">
                    <div>{{ $report['title'] }}</div>
                    <div class="muted">{{ $report['subtitle'] }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="data-table">
        <thead>
            <tr>
                @foreach ($report['columns'] as $col)
                    <th>{{ $col }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($report['columns']) }}" style="text-align: center; padding: 14px;">
                        No records found for this date range.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if (!empty($report['totals']))
        <table class="totals-box">
            @foreach ($report['totals'] as $label => $value)
                <tr>
                    <td><strong>{{ $label }}</strong></td>
                    <td style="text-align: right;"><strong>{{ $value }}</strong></td>
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
