<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;

class AuditLogController extends Controller
{
    /**
     * Return a paginated list of the authenticated teacher's own audit logs.
     */
    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user('teacher');

        $search   = (string) $request->query('search', '');
        $category = (string) $request->query('category', 'All');
        $status   = (string) $request->query('status', 'All');
        $perPage  = min((int) $request->query('per_page', 20), 100);
        $page     = max((int) $request->query('page', 1), 1);

        $query = AuditLog::query()->orderByDesc('created_at');
        $this->applyOwnerScope($query, $teacher, AuditLog::ROLE_TEACHER, $teacher?->username);

        if ($category !== '' && $category !== 'All') {
            $query->where('category', $category);
        }

        if ($status !== 'All' && in_array($status, [AuditLog::STATUS_SUCCESS, AuditLog::STATUS_FAILED], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('description', 'like', '%' . $search . '%')
                    ->orWhere('subject_label', 'like', '%' . $search . '%')
                    ->orWhere('action', 'like', '%' . $search . '%')
                    ->orWhere('actor_name', 'like', '%' . $search . '%');
            });
        }

        $logs = $query->paginate($perPage, ['*'], 'page', $page);
        $logs->getCollection()->transform(fn (AuditLog $log) => $this->format($log));

        return response()->json($logs);
    }

    public function meta(Request $request): JsonResponse
    {
        $teacher = $request->user('teacher');
        $query = AuditLog::query();
        $this->applyOwnerScope($query, $teacher, AuditLog::ROLE_TEACHER, $teacher?->username);

        $categories = (clone $query)
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->filter()
            ->values();

        return response()->json([
            'categories' => $categories,
            'statuses'   => [AuditLog::STATUS_SUCCESS, AuditLog::STATUS_FAILED],
        ]);
    }

    private function applyOwnerScope(Builder $query, $actor, string $role, ?string $username): void
    {
        $query->where(function (Builder $owner) use ($actor, $role, $username) {
            if ($actor) {
                $owner->where(function (Builder $q) use ($actor, $role) {
                    $q->where('actor_type', get_class($actor))
                        ->where('actor_id', $actor->id)
                        ->where('actor_role', $role);
                });
            }

            // Include unauthenticated failed login attempts for this same owner.
            if (!empty($username)) {
                $owner->orWhere(function (Builder $q) use ($role, $username) {
                    $q->whereNull('actor_id')
                        ->where('actor_role', $role)
                        ->where('metadata->attempted_username', $username);
                });
            }
        });
    }

    private function format(AuditLog $log): array
    {
        $actorName = $log->actor_name;
        if (!$actorName && is_array($log->metadata)) {
            $actorName = $log->metadata['attempted_username'] ?? null;
        }

        return [
            'id'            => $log->id,
            'actor_name'    => $actorName,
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
