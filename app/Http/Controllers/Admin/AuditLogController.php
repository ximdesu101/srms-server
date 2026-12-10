<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    /**
     * Return a paginated list of the authenticated user's own audit log entries.
     * Owner-only: admins/staff can only view their own activities.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('admin') ?? $request->user('staff');
        $role = $this->resolveRole($request);

        $search   = (string) $request->query('search', '');
        $category = (string) $request->query('category', 'All');
        $status   = (string) $request->query('status', 'All');
        $perPage  = min((int) $request->query('per_page', 20), 100);
        $page     = max((int) $request->query('page', 1), 1);

        $query = AuditLog::query()->orderByDesc('created_at');
        $this->applyOwnerScope($query, $user, $role, $user?->username);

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

    /**
     * Available filter options for the current owner's logs.
     */
    public function meta(Request $request): JsonResponse
    {
        $user = $request->user('admin') ?? $request->user('staff');
        $role = $this->resolveRole($request);

        $query = AuditLog::query();
        $this->applyOwnerScope($query, $user, $role, $user?->username);

        $categories = (clone $query)
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->filter()
            ->values();

        return response()->json([
            'categories' => $categories,
            'roles'      => [$role],
            'statuses'   => [AuditLog::STATUS_SUCCESS, AuditLog::STATUS_FAILED],
        ]);
    }

    private function resolveRole(Request $request): string
    {
        if ($request->user('staff')) {
            return AuditLog::ROLE_STAFF;
        }
        return AuditLog::ROLE_ADMIN;
    }

    private function applyOwnerScope(Builder $query, $actor, string $role, ?string $username): void
    {
        $query->where(function (Builder $owner) use ($actor, $role, $username) {
            if ($actor) {
                $owner->where(function (Builder $q) use ($actor, $role) {
                    $q->where('actor_type', get_class($actor))
                        ->where('actor_id', $actor->id)
                        ->whereIn('actor_role', [$role, strtolower($role)]);
                });
            }

            if (!empty($username)) {
                $owner->orWhere(function (Builder $q) use ($role, $username) {
                    $q->whereNull('actor_id')
                        ->whereIn('actor_role', [$role, strtolower($role)])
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
