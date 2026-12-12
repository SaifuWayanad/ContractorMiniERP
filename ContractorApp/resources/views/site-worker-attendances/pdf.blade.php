<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<title>Attendance Report – {{ $monthLabel }}</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #1e293b; }

/* Header */
.header { border-bottom: 2px solid #1a3a5c; padding-bottom: 8px; margin-bottom: 10px; }
.company { font-size: 14px; font-weight: 700; color: #1a3a5c; }
.report-title { font-size: 11px; font-weight: 600; color: #374151; margin-top: 2px; }
.meta { font-size: 8px; color: #6b7280; margin-top: 1px; }

/* Legend */
.legend { display: inline-block; margin-bottom: 8px; }
.legend span { display: inline-block; margin-right: 10px; }
.badge-p { background: #dcfce7; color: #166534; padding: 1px 5px; border-radius: 3px; }
.badge-h { background: #fef9c3; color: #854d0e; padding: 1px 5px; border-radius: 3px; }
.badge-a { background: #fee2e2; color: #991b1b; padding: 1px 5px; border-radius: 3px; }
.badge-dash { color: #9ca3af; }

/* Table */
table { width: 100%; border-collapse: collapse; }
th, td { border: 1px solid #e2e8f0; padding: 3px 4px; text-align: center; }
th { background: #1a3a5c; color: #fff; font-size: 8px; font-weight: 600; }
th.name-col { text-align: left; }
td.name-col { text-align: left; font-weight: 600; white-space: nowrap; }
td.trade { color: #64748b; font-size: 7.5px; }
tr:nth-child(even) { background: #f8fafc; }

/* Status cells */
.s-full  { background: #dcfce7; color: #166534; font-weight: 700; }
.s-half  { background: #fef9c3; color: #854d0e; font-weight: 700; }
.s-absent{ background: #fee2e2; color: #991b1b; font-weight: 700; }
.s-none  { color: #d1d5db; }

/* Summary columns */
.sum-p { color: #166534; font-weight: 700; }
.sum-h { color: #854d0e; font-weight: 700; }
.sum-a { color: #991b1b; font-weight: 700; }
.sum-amt{ color: #1a3a5c; font-weight: 700; }

/* Footer */
.footer { margin-top: 12px; font-size: 7.5px; color: #9ca3af; border-top: 1px solid #e2e8f0; padding-top: 5px; }
</style>
</head>
<body>

<div class="header">
    <div class="company">{{ $contractor?->company_name ?? config('app.name') }}</div>
    <div class="report-title">Site Worker Attendance Report — {{ $monthLabel }}</div>
    <div class="meta">Generated on {{ now()->format('d M Y, h:i A') }}</div>
</div>

<div class="legend">
    <span><span class="badge-p">P</span> Present (Full)</span>
    <span><span class="badge-h">H</span> Half Day</span>
    <span><span class="badge-a">A</span> Absent</span>
    <span><span class="badge-dash">–</span> Not recorded</span>
</div>

@if($byWorker->isEmpty())
    <p style="color:#6b7280;margin-top:12px;">No attendance records for {{ $monthLabel }}.</p>
@else
<table>
    <thead>
        <tr>
            <th class="name-col" style="min-width:90px;">Worker</th>
            <th style="min-width:50px;">Trade</th>
            @foreach($days as $d)
                <th style="min-width:14px;">{{ $d }}</th>
            @endforeach
            <th style="min-width:20px;">P</th>
            <th style="min-width:20px;">H</th>
            <th style="min-width:20px;">A</th>
            <th style="min-width:40px;">Earned (₹)</th>
        </tr>
    </thead>
    <tbody>
        @foreach($byWorker as $row)
        <tr>
            <td class="name-col">{{ $row['worker']?->name ?? '–' }}</td>
            <td class="trade">{{ $row['worker']?->trade ?? '–' }}</td>
            @foreach($days as $d)
                @php $att = $row['byDate'][$d] ?? null; @endphp
                @if($att)
                    @if($att->status->value === 'full')
                        <td class="s-full">P</td>
                    @elseif($att->status->value === 'half')
                        <td class="s-half">H</td>
                    @else
                        <td class="s-absent">A</td>
                    @endif
                @else
                    <td class="s-none">–</td>
                @endif
            @endforeach
            <td class="sum-p">{{ $row['present'] }}</td>
            <td class="sum-h">{{ $row['half'] }}</td>
            <td class="sum-a">{{ $row['absent'] }}</td>
            <td class="sum-amt">{{ number_format($row['earned'], 2) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

<div class="footer">
    Total workers in report: {{ $byWorker->count() }}
    &nbsp;|&nbsp;
    Total days in month: {{ $days->count() }}
    &nbsp;|&nbsp;
    {{ config('app.name') }} – Attendance PDF
</div>

</body>
</html>
