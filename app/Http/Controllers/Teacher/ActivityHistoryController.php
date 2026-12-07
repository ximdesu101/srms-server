<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityHistoryController extends Controller
{
    /**
     * Transaction-related action constants (teacher-actor only).
     * These are the activities we want to show in the teacher's activity history.
     */
    private const TRANSACTION_ACTIONS = [
        // Document Requests
        AuditLog::ACT_DOC_REQ_CREATED,
        AuditLog::ACT_DOC_REQ_CANCELLED,
        // Submission Requests / Submissions
        AuditLog::ACT_SUBMISSION_REQ_ACKNOWLEDGED,
        AuditLog::ACT_SUBMISSION_REQ_SUBMITTED,
        AuditLog::ACT_SUBMISSION_RESUBMITTED,
        // Direct submission (custom action, not in AuditLog constants yet)
        'document_submission.direct_submitted',
    ];

    /**
     * Return a paginated list of the authenticated teacher's document-transaction activities.
     *
     * Query parameters:
     *   search    string   Searches description / subject_label
     *   category  string   'All' | 'Document Requests' | 'Submission Requests'
     *   status    string   'All' | 'success' | 'failed'
     *   per_page  int      Rows per page (default 20, max 100)
     *   page      int      Page number
     */
    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user('teacher');

        $search   = $request->query('search', '');
        $category = $request->query('category', 'All');
        $status   = $request->query('status', 'All');
        $perPage  = min((int) ($request->query('per_page', 20)), 100);
        $page     = (int) ($request->query('page', 1));

        $query = AuditLog::query()
            ->where('actor_type', get_class($teacher))
            ->where('actor_id', $teacher->id)
            ->whereIn('action', self::TRANSACTION_ACTIONS)
            ->orderByDesc('created_at');

        // Category filter: map category label to action sets
        if ($category !== 'All') {
            $categoryActions = $this->getActionsForCategory($category);
            if (!empty($categoryActions)) {
                $query->whereIn('action', $categoryActions);
            }
        }

        // Status filter
        if ($status !== 'All' && in_array($status, [AuditLog::STATUS_SUCCESS, AuditLog::STATUS_FAILED], true)) {
            $query->where('status', $status);
        }

        // Search by description or subject_label
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', '%' . $search . '%')
                  ->orWhere('subject_label', 'like', '%' . $search . '%');
            });
        }

        $logs = $query->paginate($perPage, ['*'], 'page', $page);

        // Format each entry for the API response (consistent with Admin\AuditLogController)
        $logs->getCollection()->transform(fn (AuditLog $log) => $this->format($log));

        return response()->json($logs);
    }

    /**
     * Get available filter options for the activity history.
     */
    public function meta(): JsonResponse
    {
        return response()->json([
            'categories' => ['All', 'Document Requests', 'Submission Requests'],
            'statuses'   => [AuditLog::STATUS_SUCCESS, AuditLog::STATUS_FAILED],
        ]);
    }

    /**
     * Map category label to the relevant action constants.
     */
    private function getActionsForCategory(string $category): array
    {
        return match ($category) {
            'Document Requests' => [
                AuditLog::ACT_DOC_REQ_CREATED,
                AuditLog::ACT_DOC_REQ_CANCELLED,
            ],
            'Submission Requests' => [
                AuditLog::ACT_SUBMISSION_REQ_ACKNOWLEDGED,
                AuditLog::ACT_SUBMISSION_REQ_SUBMITTED,
                AuditLog::ACT_SUBMISSION_RESUBMITTED,
                'document_submission.direct_submitted',
            ],
            default => [],
        };
    }

    private function format(AuditLog $log): array
    {
        return [
            'id'            => $log->id,
            'actor_name'    => $log->actor_name,
            'actor_role'    => $log->actor_role,
            'action'        => $log->action,
            'category'      => $log->category,
            'description'   => $log->description,
            'subject_label' => $log->subject_label,
            'status'        => $log->status,
            'metadata'      => $log->metadata,
            'created_at'    => $log->created_at?->toIso8601String(),
        ];
    }
}