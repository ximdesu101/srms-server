<?php

namespace App\Services;

use App\Models\Admin\DocumentRequest;
use App\Models\Admin\SchoolFormTemplate;
use App\Models\Admin\Staff;
use App\Models\Admin\SubmissionRequest;
use App\Models\Admin\Teacher;
use App\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Parse and validate date range from request params.
     * Returns [Carbon $from, Carbon $to] inclusive day bounds.
     */
    public function resolveDateRange(?string $from, ?string $to, string $preset = 'all'): array
    {
        $now = Carbon::now();

        if ($preset && $preset !== 'custom' && $preset !== 'all') {
            return match ($preset) {
                'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
                'this_week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
                'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
                'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
                'last_30' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
                'last_90' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
                default => [null, null],
            };
        }

        $fromDate = $from ? Carbon::parse($from)->startOfDay() : null;
        $toDate = $to ? Carbon::parse($to)->endOfDay() : null;

        if ($fromDate && $toDate && $fromDate->gt($toDate)) {
            throw new \InvalidArgumentException('Start date must be before or equal to end date.');
        }

        return [$fromDate, $toDate];
    }

    /**
     * Apply created_at date filter to a query builder when dates are set.
     */
    public function applyDateFilter($query, ?Carbon $from, ?Carbon $to, string $column = 'created_at')
    {
        if ($from) {
            $query->where($column, '>=', $from);
        }
        if ($to) {
            $query->where($column, '<=', $to);
        }
        return $query;
    }

    /**
     * Summary metrics for cards and overall report.
     *
     * Replaces 24 individual COUNT queries with 5 GROUP BY queries.
     */
    public function getSummaryMetrics(?Carbon $from = null, ?Carbon $to = null): array
    {
        $teacherQuery = Teacher::query();
        $staffQuery = Staff::query();
        $templateQuery = SchoolFormTemplate::query();
        $docReqQuery = DocumentRequest::query()->where('status', '!=', DocumentRequest::STATUS_DRAFT);
        $subReqQuery = SubmissionRequest::query()->where('status', '!=', SubmissionRequest::STATUS_DRAFT);

        $this->applyDateFilter($teacherQuery, $from, $to);
        $this->applyDateFilter($staffQuery, $from, $to);
        $this->applyDateFilter($templateQuery, $from, $to);
        $this->applyDateFilter($docReqQuery, $from, $to);
        $this->applyDateFilter($subReqQuery, $from, $to);

        $teacherCounts  = (clone $teacherQuery)->selectRaw('status, COUNT(*) as cnt')->groupBy('status')->pluck('cnt', 'status');
        $staffCounts    = (clone $staffQuery)->selectRaw('status, COUNT(*) as cnt')->groupBy('status')->pluck('cnt', 'status');
        $templateCounts = (clone $templateQuery)->selectRaw('status, COUNT(*) as cnt')->groupBy('status')->pluck('cnt', 'status');
        $docCounts      = (clone $docReqQuery)->selectRaw('status, COUNT(*) as cnt')->groupBy('status')->pluck('cnt', 'status');
        $subCounts      = (clone $subReqQuery)->selectRaw('status, COUNT(*) as cnt')->groupBy('status')->pluck('cnt', 'status');

        return [
            'teachers' => [
                'total'    => $teacherCounts->sum(),
                'active'   => (int) ($teacherCounts['active']   ?? 0),
                'inactive' => (int) ($teacherCounts['inactive'] ?? 0),
                'pending'  => (int) ($teacherCounts['pending']  ?? 0),
            ],
            'staff' => [
                'total'    => $staffCounts->sum(),
                'active'   => (int) ($staffCounts['active']   ?? 0),
                'inactive' => (int) ($staffCounts['inactive'] ?? 0),
                'pending'  => (int) ($staffCounts['pending']  ?? 0),
            ],
            'school_records' => [
                'total'    => $templateCounts->sum(),
                'current'  => (int) ($templateCounts[SchoolFormTemplate::STATUS_CURRENT]   ?? 0),
                'archived' => (int) ($templateCounts[SchoolFormTemplate::STATUS_ARCHIVED]  ?? 0),
            ],
            'document_requests' => [
                'total'       => $docCounts->sum(),
                'pending'     => (int) ($docCounts[DocumentRequest::STATUS_PENDING]     ?? 0),
                'processing'  => (int) ($docCounts[DocumentRequest::STATUS_PROCESSING]  ?? 0)
                    + (int) ($docCounts[DocumentRequest::STATUS_ACKNOWLEDGED] ?? 0),
                'fulfilled'   => (int) ($docCounts[DocumentRequest::STATUS_FULFILLED]   ?? 0),
                'unavailable' => (int) ($docCounts[DocumentRequest::STATUS_UNAVAILABLE] ?? 0),
                'cancelled'   => (int) ($docCounts[DocumentRequest::STATUS_CANCELLED]   ?? 0),
            ],
            'submission_requests' => [
                'total'        => $subCounts->sum(),
                'requested'    => (int) ($subCounts[SubmissionRequest::STATUS_REQUESTED]    ?? 0),
                'acknowledged' => (int) ($subCounts[SubmissionRequest::STATUS_ACKNOWLEDGED] ?? 0),
                'submitted'    => (int) ($subCounts[SubmissionRequest::STATUS_SUBMITTED]    ?? 0),
                'overdue'      => (int) ($subCounts[SubmissionRequest::STATUS_OVERDUE]      ?? 0),
                'cancelled'    => (int) ($subCounts[SubmissionRequest::STATUS_CANCELLED]    ?? 0),
            ],
        ];
    }

    /**
     * Document request status distribution for pie/doughnut chart.
     */
    public function getRequestStatusDistribution(?Carbon $from = null, ?Carbon $to = null): array
    {
        $query = DocumentRequest::query();
        $this->applyDateFilter($query, $from, $to);

        $counts = $query
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $result = [];
        foreach (DocumentRequest::STATUSES as $status) {
            if ($status === DocumentRequest::STATUS_DRAFT) {
                continue;
            }
            $result[] = [
                'name' => $status,
                'value' => (int) ($counts[$status] ?? 0),
            ];
        }
        return $result;
    }

    /**
     * Document request trends over time (grouped by day/week/month).
     * Returns per-period totals plus a status breakdown for richer visuals.
     */
    public function getRequestTrends(?Carbon $from = null, ?Carbon $to = null, string $groupBy = 'month'): array
    {
        $query = DocumentRequest::query()->where('status', '!=', DocumentRequest::STATUS_DRAFT);
        $this->applyDateFilter($query, $from, $to);

        $driver = DB::connection()->getDriverName();

        // Use driver-appropriate date formatting (SQLite vs MySQL/MariaDB)
        if ($driver === 'sqlite') {
            $periodExpr = match ($groupBy) {
                'day' => "strftime('%Y-%m-%d', created_at)",
                'week' => "strftime('%Y-%W', created_at)",
                default => "strftime('%Y-%m', created_at)",
            };
        } else {
            // MySQL / MariaDB / others with DATE_FORMAT
            $periodExpr = match ($groupBy) {
                'day' => "DATE_FORMAT(created_at, '%Y-%m-%d')",
                'week' => "DATE_FORMAT(created_at, '%x-%v')",
                default => "DATE_FORMAT(created_at, '%Y-%m')",
            };
        }

        $pending = DocumentRequest::STATUS_PENDING;
        $processing = DocumentRequest::STATUS_PROCESSING;
        $fulfilled = DocumentRequest::STATUS_FULFILLED;
        $unavailable = DocumentRequest::STATUS_UNAVAILABLE;
        $cancelled = DocumentRequest::STATUS_CANCELLED;
        $acknowledged = DocumentRequest::STATUS_ACKNOWLEDGED; // legacy, counted as processing

        $rows = $query
            ->selectRaw("{$periodExpr} as period")
            ->selectRaw("COUNT(*) as total")
            ->selectRaw("SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending", [$pending])
            ->selectRaw("SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as processing", [$processing, $acknowledged])
            ->selectRaw("SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as fulfilled", [$fulfilled])
            ->selectRaw("SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as unavailable", [$unavailable])
            ->selectRaw("SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled", [$cancelled])
            ->groupBy(DB::raw($periodExpr))
            ->orderBy('period')
            ->get();

        return $rows->map(fn ($r) => [
            'period'      => $r->period,
            'total'       => (int) $r->total,
            'Pending'     => (int) $r->pending,
            'Processing'  => (int) $r->processing,
            'Fulfilled'   => (int) $r->fulfilled,
            'Unavailable' => (int) $r->unavailable,
            'Cancelled'   => (int) $r->cancelled,
        ])->toArray();
    }

    /**
     * Most requested document types.
     */
    public function getMostRequestedDocuments(?Carbon $from = null, ?Carbon $to = null, int $limit = 10): array
    {
        $query = DocumentRequest::query()->where('status', '!=', DocumentRequest::STATUS_DRAFT);
        $this->applyDateFilter($query, $from, $to);

        $rows = $query
            ->select('document_code', 'document_name', DB::raw('count(*) as count'))
            ->groupBy('document_code', 'document_name')
            ->orderByDesc('count')
            ->limit($limit)
            ->get();

        return $rows->map(fn ($r) => [
            'code' => $r->document_code,
            'name' => $r->document_name ?: (DocumentRequest::DOCUMENT_MAP[$r->document_code] ?? $r->document_code),
            'count' => (int) $r->count,
        ])->toArray();
    }

    /**
     * Teacher / staff account overview.
     */
    public function getAccountOverview(): array
    {
        return [
            'teachers' => [
                'active' => Teacher::where('status', 'active')->count(),
                'inactive' => Teacher::where('status', 'inactive')->count(),
                'pending' => Teacher::where('status', 'pending')->count(),
            ],
            'staff' => [
                'active' => Staff::where('status', 'active')->count(),
                'inactive' => Staff::where('status', 'inactive')->count(),
                'pending' => Staff::where('status', 'pending')->count(),
            ],
        ];
    }

    /**
     * Paginated teacher accounts for report table.
     */
    public function getTeacherAccountsReport(array $filters = [], int $perPage = 20)
    {
        $query = Teacher::query()->orderByDesc('created_at');

        if (!empty($filters['status']) && $filters['status'] !== 'All') {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('first_name', 'like', "%{$s}%")
                    ->orWhere('last_name', 'like', "%{$s}%")
                    ->orWhere('teacher_id', 'like', "%{$s}%")
                    ->orWhere('username', 'like', "%{$s}%");
            });
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query->paginate($perPage);
    }

    /**
     * Paginated staff accounts.
     */
    public function getStaffAccountsReport(array $filters = [], int $perPage = 20)
    {
        $query = Staff::query()->orderByDesc('created_at');

        if (!empty($filters['status']) && $filters['status'] !== 'All') {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('first_name', 'like', "%{$s}%")
                    ->orWhere('last_name', 'like', "%{$s}%")
                    ->orWhere('staff_id', 'like', "%{$s}%")
                    ->orWhere('username', 'like', "%{$s}%");
            });
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query->paginate($perPage);
    }

    /**
     * School form templates / records.
     */
    public function getSchoolRecordsReport(array $filters = [], int $perPage = 20)
    {
        $query = SchoolFormTemplate::query()->orderByDesc('created_at');

        if (!empty($filters['status']) && $filters['status'] !== 'All') {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('form_code', 'like', "%{$s}%")
                    ->orWhere('original_name', 'like', "%{$s}%");
            });
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query->paginate($perPage);
    }

    /**
     * Document requests report.
     */
    public function getDocumentRequestsReport(array $filters = [], int $perPage = 20)
    {
        $query = DocumentRequest::query()
            ->with(['teacher:id,teacher_id,first_name,middle_name,last_name,suffix,username'])
            ->orderByDesc('created_at');

        $status = $filters['status'] ?? null;
        if ($status && $status !== 'All' && in_array($status, DocumentRequest::STATUSES, true) && $status !== DocumentRequest::STATUS_DRAFT) {
            $query->where('status', $status);
        } else {
            $query->where('status', '!=', DocumentRequest::STATUS_DRAFT);
        }
        if (!empty($filters['document_code']) && $filters['document_code'] !== 'All') {
            $query->where('document_code', $filters['document_code']);
        }
        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('request_code', 'like', "%{$s}%")
                    ->orWhere('document_name', 'like', "%{$s}%")
                    ->orWhereHas('teacher', function ($tq) use ($s) {
                        $tq->where('first_name', 'like', "%{$s}%")
                            ->orWhere('last_name', 'like', "%{$s}%")
                            ->orWhere('teacher_id', 'like', "%{$s}%");
                    });
            });
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query->paginate($perPage);
    }

    /**
     * Pending + unavailable requests.
     */
    public function getPendingUnavailableReport(array $filters = [], int $perPage = 20)
    {
        $filters['status'] = null; // override
        $query = DocumentRequest::query()
            ->with(['teacher:id,teacher_id,first_name,middle_name,last_name,suffix,username'])
            ->whereIn('status', [
                DocumentRequest::STATUS_PENDING,
                DocumentRequest::STATUS_ACKNOWLEDGED,
                DocumentRequest::STATUS_PROCESSING,
                DocumentRequest::STATUS_UNAVAILABLE,
            ])
            ->orderByDesc('created_at');

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('request_code', 'like', "%{$s}%")
                    ->orWhere('document_name', 'like', "%{$s}%")
                    ->orWhereHas('teacher', function ($tq) use ($s) {
                        $tq->where('first_name', 'like', "%{$s}%")
                            ->orWhere('last_name', 'like', "%{$s}%");
                    });
            });
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query->paginate($perPage);
    }

    /**
     * Fulfilled requests with duration.
     */
    public function getFulfillmentReport(array $filters = [], int $perPage = 20)
    {
        $query = DocumentRequest::query()
            ->with(['teacher:id,teacher_id,first_name,middle_name,last_name,suffix,username'])
            ->where('status', DocumentRequest::STATUS_FULFILLED)
            ->orderByDesc('fulfilled_at');

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('request_code', 'like', "%{$s}%")
                    ->orWhere('document_name', 'like', "%{$s}%");
            });
        }
        if (!empty($filters['from'])) {
            $query->where('fulfilled_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (!empty($filters['to'])) {
            $query->where('fulfilled_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query->paginate($perPage);
    }

    /**
     * System activity (audit logs).
     */
    public function getActivityReport(array $filters = [], int $perPage = 20)
    {
        $query = AuditLog::query()->orderByDesc('created_at');

        if (!empty($filters['category']) && $filters['category'] !== 'All') {
            $query->where('category', $filters['category']);
        }
        if (!empty($filters['search'])) {
            $query->where('actor_name', 'like', '%' . $filters['search'] . '%');
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query->paginate($perPage);
    }

    /**
     * Full dataset (no pagination) for export.
     */
    public function getExportData(string $reportType, array $filters = []): array
    {
        $filters['per_page'] = 10000; // practical upper bound for school data

        return match ($reportType) {
            'teachers' => $this->getTeacherAccountsReport($filters, 10000)->items(),
            'staff' => $this->getStaffAccountsReport($filters, 10000)->items(),
            'school_records' => $this->getSchoolRecordsReport($filters, 10000)->items(),
            'document_requests' => $this->getDocumentRequestsReport($filters, 10000)->items(),
            'pending_unavailable' => $this->getPendingUnavailableReport($filters, 10000)->items(),
            'fulfillment' => $this->getFulfillmentReport($filters, 10000)->items(),
            'activity' => $this->getActivityReport($filters, 10000)->items(),
            'summary' => [],
            default => [],
        };
    }
}