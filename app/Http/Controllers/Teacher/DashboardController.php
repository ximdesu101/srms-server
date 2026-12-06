<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Admin\DocumentRequest;
use App\Models\Admin\SubmissionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    /**
     * Calendar events for the authenticated teacher.
     *
     * - incoming: admin→teacher submission requests (scheduled by admin), positioned by due_date
     * - outgoing: teacher→admin document requests, positioned by created_at
     */
    public function calendarEvents(Request $request): JsonResponse
    {
        $teacher = $request->user('teacher');
        $from = $request->query('from');
        $to = $request->query('to');

        // Refresh overdue status for this teacher's open requests only.
        SubmissionRequest::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', [
                SubmissionRequest::STATUS_REQUESTED,
                SubmissionRequest::STATUS_ACKNOWLEDGED,
            ])
            ->whereDate('due_date', '<', now()->toDateString())
            ->update(['status' => SubmissionRequest::STATUS_OVERDUE]);

        // Incoming: admin-scheduled submission requests assigned to this teacher.
        $subQuery = SubmissionRequest::query()
            ->select([
                'id',
                'request_code',
                'document_code',
                'document_name',
                'notes',
                'due_date',
                'status',
                'created_at',
                'acknowledged_at',
                'submitted_at',
                'cancelled_at',
            ])
            ->where('teacher_id', $teacher->id)
            ->whereNotIn('status', [
                SubmissionRequest::STATUS_DRAFT,
                SubmissionRequest::STATUS_CANCELLED,
            ])
            ->whereNotNull('due_date');

        if ($from) {
            $subQuery->whereDate('due_date', '>=', $from);
        }
        if ($to) {
            $subQuery->whereDate('due_date', '<=', $to);
        }

        $submissionEvents = $subQuery
            ->orderBy('due_date')
            ->get()
            ->map(function (SubmissionRequest $item) {
                $dueDate = $item->due_date ? Carbon::parse($item->due_date)->toDateString() : null;

                return [
                    'id' => 'sr-' . $item->id,
                    'raw_id' => $item->id,
                    'type' => 'incoming',
                    'request_code' => $item->request_code,
                    'document_code' => $item->document_code,
                    'document_name' => $item->document_name,
                    'notes' => $item->notes,
                    'due_date' => $dueDate,
                    'calendar_date' => $dueDate,
                    'status' => $item->status,
                    'request_date' => $item->created_at?->toDateString(),
                    'acknowledged_at' => $item->acknowledged_at?->toIso8601String(),
                    'submitted_at' => $item->submitted_at?->toIso8601String(),
                    'cancelled_at' => $item->cancelled_at?->toIso8601String(),
                    'teacher' => null,
                ];
            });

        // Outgoing: teacher's own document requests to admin.
        $docQuery = DocumentRequest::query()
            ->select([
                'id',
                'request_code',
                'document_code',
                'document_name',
                'purpose',
                'status',
                'created_at',
                'acknowledged_at',
                'fulfilled_at',
                'cancelled_at',
            ])
            ->where('teacher_id', $teacher->id)
            ->whereNotIn('status', [
                DocumentRequest::STATUS_DRAFT,
                DocumentRequest::STATUS_CANCELLED,
            ]);

        if ($from) {
            $docQuery->whereDate('created_at', '>=', $from);
        }
        if ($to) {
            $docQuery->whereDate('created_at', '<=', $to);
        }

        $documentEvents = $docQuery
            ->orderBy('created_at')
            ->get()
            ->map(function (DocumentRequest $item) {
                $requestDate = $item->created_at?->toDateString();

                return [
                    'id' => 'dr-' . $item->id,
                    'raw_id' => $item->id,
                    'type' => 'outgoing',
                    'request_code' => $item->request_code,
                    'document_code' => $item->document_code,
                    'document_name' => $item->document_name,
                    'notes' => $item->purpose,
                    'due_date' => null,
                    'calendar_date' => $requestDate,
                    'status' => $item->status,
                    'request_date' => $requestDate,
                    'acknowledged_at' => $item->acknowledged_at?->toIso8601String(),
                    'fulfilled_at' => $item->fulfilled_at?->toIso8601String(),
                    'cancelled_at' => $item->cancelled_at?->toIso8601String(),
                    'teacher' => null,
                ];
            });

        $events = $submissionEvents
            ->concat($documentEvents)
            ->sortBy('calendar_date')
            ->values();

        return response()->json([
            'events' => $events,
        ]);
    }
}
