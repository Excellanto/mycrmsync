<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Talk Time Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; margin: 28px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 22px 0 8px; border-bottom: 1px solid #e5e7eb; padding-bottom: 4px; }
        .meta { color: #6b7280; margin-bottom: 16px; line-height: 1.5; }
        .cards { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .cards td { width: 25%; vertical-align: top; padding: 0 6px 8px 0; }
        .card { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 10px; }
        .card .label { color: #6b7280; font-size: 10px; text-transform: uppercase; letter-spacing: 0.03em; }
        .card .value { font-size: 15px; font-weight: bold; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #e5e7eb; padding: 6px 8px; text-align: left; }
        table.data th { background: #f9fafb; font-weight: 600; }
        table.data td.num, table.data th.num { text-align: right; }
        .footer { margin-top: 24px; color: #9ca3af; font-size: 9px; }
    </style>
</head>
<body>
    @php
        $fmt = function (int $seconds): string {
            if ($seconds <= 0) {
                return '0s';
            }
            $h = intdiv($seconds, 3600);
            $m = intdiv($seconds % 3600, 60);
            $s = $seconds % 60;
            if ($h > 0) {
                return sprintf('%dh %dm %ds', $h, $m, $s);
            }
            if ($m > 0) {
                return sprintf('%dm %ds', $m, $s);
            }

            return sprintf('%ds', $s);
        };
        $summary = $report['summary'];
    @endphp

    <h1>Talk Time Report</h1>
    <div class="meta">
        <div><strong>Company:</strong> {{ $companyName }}</div>
        <div><strong>User:</strong> {{ $subject->name }} ({{ $subject->email }})</div>
        <div><strong>Period:</strong> {{ $start->format('d M Y') }} – {{ $end->format('d M Y') }}</div>
        <div><strong>Generated:</strong> {{ $generatedAt->format('d M Y H:i') }}</div>
    </div>

    <h2>Summary</h2>
    <table class="cards">
        <tr>
            <td><div class="card"><div class="label">Total talk time</div><div class="value">{{ $fmt($summary['total_talk_time_sec']) }}</div></div></td>
            <td><div class="card"><div class="label">Average duration</div><div class="value">{{ $fmt($summary['avg_duration_sec']) }}</div></div></td>
            <td><div class="card"><div class="label">Incoming talk time</div><div class="value">{{ $fmt($summary['incoming_talk_time_sec']) }}</div></div></td>
            <td><div class="card"><div class="label">Outgoing talk time</div><div class="value">{{ $fmt($summary['outgoing_talk_time_sec']) }}</div></div></td>
        </tr>
        <tr>
            <td><div class="card"><div class="label">Total calls</div><div class="value">{{ number_format($summary['total_calls']) }}</div></div></td>
            <td><div class="card"><div class="label">Incoming calls</div><div class="value">{{ number_format($summary['incoming_calls']) }}</div></div></td>
            <td><div class="card"><div class="label">Outgoing calls</div><div class="value">{{ number_format($summary['outgoing_calls']) }}</div></div></td>
            <td><div class="card"><div class="label">Missed calls</div><div class="value">{{ number_format($summary['missed_calls']) }}</div></div></td>
        </tr>
    </table>

    <h2>Talk time by day</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Date</th>
                <th class="num">Calls</th>
                <th class="num">Talk time</th>
                <th class="num">Incoming</th>
                <th class="num">Outgoing</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['by_day'] as $day)
                <tr>
                    <td>{{ $day['label'] }}</td>
                    <td class="num">{{ $day['calls'] }}</td>
                    <td class="num">{{ $fmt($day['talk_time_sec']) }}</td>
                    <td class="num">{{ $fmt($day['incoming_sec']) }}</td>
                    <td class="num">{{ $fmt($day['outgoing_sec']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5">No calls in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Longest calls</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Started</th>
                <th>Direction</th>
                <th>Contact / number</th>
                <th class="num">Duration</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['longest_calls'] as $call)
                <tr>
                    <td>{{ $call['started_at'] ? \Carbon\Carbon::parse($call['started_at'])->format('d M Y H:i') : '—' }}</td>
                    <td>{{ $call['direction'] }}</td>
                    <td>{{ $call['contact_name'] ?: $call['phone'] }}</td>
                    <td class="num">{{ $fmt($call['duration_sec']) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No timed calls in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">SalesCaller · Talk Time Report</div>
</body>
</html>
