<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1a1a1a; margin: 0; }
        h1 { font-size: 16px; margin: 0 0 4px 0; text-align: center; }
        h2 { font-size: 13px; margin: 0 0 8px 0; text-align: center; }
        .meta { text-align: center; font-size: 9px; color: #555; margin-bottom: 16px; }
        .section { margin-bottom: 14px; }
        .section-title { font-size: 11px; font-weight: bold; margin-bottom: 6px; border-bottom: 1px solid #ccc; padding-bottom: 2px; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        th, td { border: 1px solid #bbb; padding: 4px 6px; text-align: left; font-size: 8px; vertical-align: top; }
        th { background: #e8eef5; font-weight: bold; }
        .muted { color: #666; }
        .footer { position: fixed; bottom: 0; width: 100%; text-align: center; font-size: 8px; color: #888; }
        .empty { text-align: center; color: #666; font-style: italic; padding: 16px; }
        .small { font-size: 8px; }
    </style>
</head>
<body>
    <h1>{{ $systemName }}</h1>
    <h2>{{ $title }}</h2>
    <div class="meta">
        Reporting Period: {{ $period }} &nbsp;|&nbsp; Generated: {{ $generatedAt }}
    </div>

    @if($metrics)
        <div class="section">
            <div class="section-title">Overall Summary</div>
            <table>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Total</th>
                        <th>Breakdown</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Teachers</td>
                        <td>{{ $metrics['teachers']['total'] ?? 0 }}</td>
                        <td>Active: {{ $metrics['teachers']['active'] ?? 0 }}, Inactive: {{ $metrics['teachers']['inactive'] ?? 0 }}, Pending: {{ $metrics['teachers']['pending'] ?? 0 }}</td>
                    </tr>
                    <tr>
                        <td>Staff</td>
                        <td>{{ $metrics['staff']['total'] ?? 0 }}</td>
                        <td>Active: {{ $metrics['staff']['active'] ?? 0 }}, Inactive: {{ $metrics['staff']['inactive'] ?? 0 }}, Pending: {{ $metrics['staff']['pending'] ?? 0 }}</td>
                    </tr>
                    <tr>
                        <td>School Records</td>
                        <td>{{ $metrics['school_records']['total'] ?? 0 }}</td>
                        <td>Current: {{ $metrics['school_records']['current'] ?? 0 }}, Archived: {{ $metrics['school_records']['archived'] ?? 0 }}</td>
                    </tr>
                    <tr>
                        <td>Document Requests</td>
                        <td>{{ $metrics['document_requests']['total'] ?? 0 }}</td>
                        <td>
                            Pending: {{ $metrics['document_requests']['pending'] ?? 0 }},
                            Processing: {{ $metrics['document_requests']['processing'] ?? 0 }},
                            Fulfilled: {{ $metrics['document_requests']['fulfilled'] ?? 0 }},
                            Unavailable: {{ $metrics['document_requests']['unavailable'] ?? 0 }},
                            Cancelled: {{ $metrics['document_requests']['cancelled'] ?? 0 }}
                        </td>
                    </tr>
                    <tr>
                        <td>Submission Requests</td>
                        <td>{{ $metrics['submission_requests']['total'] ?? 0 }}</td>
                        <td>
                            Requested: {{ $metrics['submission_requests']['requested'] ?? 0 }},
                            Acknowledged: {{ $metrics['submission_requests']['acknowledged'] ?? 0 }},
                            Submitted: {{ $metrics['submission_requests']['submitted'] ?? 0 }},
                            Overdue: {{ $metrics['submission_requests']['overdue'] ?? 0 }},
                            Cancelled: {{ $metrics['submission_requests']['cancelled'] ?? 0 }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="section">
            <div class="section-title">Document Request Status Summary</div>
            <table>
                <thead>
                    <tr>
                        <th>Pending</th>
                        <th>Processing</th>
                        <th>Fulfilled</th>
                        <th>Unavailable</th>
                        <th>Cancelled</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ $metrics['document_requests']['pending'] ?? 0 }}</td>
                        <td>{{ $metrics['document_requests']['processing'] ?? 0 }}</td>
                        <td>{{ $metrics['document_requests']['fulfilled'] ?? 0 }}</td>
                        <td>{{ $metrics['document_requests']['unavailable'] ?? 0 }}</td>
                        <td>{{ $metrics['document_requests']['cancelled'] ?? 0 }}</td>
                        <td>{{ $metrics['document_requests']['total'] ?? 0 }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="section">
            <div class="section-title">Submission Request Status Summary</div>
            <table>
                <thead>
                    <tr>
                        <th>Requested</th>
                        <th>Acknowledged</th>
                        <th>Submitted</th>
                        <th>Overdue</th>
                        <th>Cancelled</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ $metrics['submission_requests']['requested'] ?? 0 }}</td>
                        <td>{{ $metrics['submission_requests']['acknowledged'] ?? 0 }}</td>
                        <td>{{ $metrics['submission_requests']['submitted'] ?? 0 }}</td>
                        <td>{{ $metrics['submission_requests']['overdue'] ?? 0 }}</td>
                        <td>{{ $metrics['submission_requests']['cancelled'] ?? 0 }}</td>
                        <td>{{ $metrics['submission_requests']['total'] ?? 0 }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    <div class="section">
        <div class="section-title">
            @if(($type ?? '') === 'summary')
                Report Notes
            @else
                Detailed Records
            @endif
        </div>

        @if(($type ?? '') === 'summary')
            <p class="small muted" style="margin: 6px 0 0 0;">
                This overall summary report provides a consolidated snapshot of system accounts, school records, document requests, and submission requests for the selected reporting period.
            </p>
        @elseif(empty($rows))
            <div class="empty">No records match the selected criteria.</div>
        @else
            <table>
                <thead>
                    <tr>
                        @foreach(array_keys($rows[0]) as $header)
                            <th>{{ ucwords(str_replace('_', ' ', $header)) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            @foreach($row as $cell)
                                <td>{{ is_array($cell) ? json_encode($cell) : ($cell ?? '—') }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="footer">
        {{ $systemName }} — Confidential
    </div>
</body>
</html>
