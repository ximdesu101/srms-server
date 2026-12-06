<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Staff;
use App\Models\AuditLog;
use App\Services\ActivationCodeService;
use App\Services\AuditLogService;
use App\Services\RecoveryCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class StaffController extends Controller
{
    private const SEXES = ['Male', 'Female'];
    private const SUFFIXES = ['none', 'Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];

    private const FUND_SOURCES = [
        'DepEd',
        'LGU',
        'National Fund',
        'School MOOE',
        'PTA',
        'Other',
    ];

    private const NATURE_OF_APPOINTMENTS = [
        'Original',
        'Promotion',
        'Reemployment',
        'Reinstatement',
        'Transfer',
        'Demotion',
        'Reclassification',
    ];

    private const HIRING_ARRANGEMENTS = [
        'Permanent',
        'Temporary',
        'Casual',
        'Contractual',
        'Substitute',
        'Job Order',
        'Contract of Service',
    ];

    private const ITEM_STATUSES = [
        'Item',
        'Non-Item',
    ];

    public function store(Request $request, ActivationCodeService $activationCodes): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'staffId'             => 'required|string|max:50',
            'firstName'           => 'required|string|max:100',
            'middleName'          => 'nullable|string|max:100',
            'lastName'            => 'required|string|max:100',
            'suffix'              => 'nullable|in:' . implode(',', self::SUFFIXES),
            'sex'                 => 'nullable|in:' . implode(',', self::SEXES),
            'religion'            => 'nullable|string|max:150',
            'ethnicGroup'         => 'nullable|string|max:150',
            'region'              => 'nullable|string|max:150',
            'province'            => 'nullable|string|max:150',
            'cityMunicipality'    => 'nullable|string|max:150',
            'barangay'            => 'nullable|string|max:150',

            'tin'                 => 'nullable|string|max:50',
            'fundSource'          => 'nullable|string|max:150',
            'position'            => 'nullable|string|max:150',
            'natureOfAppointment' => 'nullable|string|max:150',
            'hiringArrangement'   => 'nullable|string|max:150',
            'itemStatus'          => 'nullable|string|max:150',

            'degreeFinished'      => 'nullable|string|max:255',
            'minor'               => 'nullable|string|max:255',
            'postGraduate'        => 'nullable|string|max:255',
            'prcSpecialization'   => 'nullable|string|max:255',

            'username'            => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $existingStaffId = Staff::withTrashed()->where('staff_id', $data['staffId'])->first();
        if ($existingStaffId) {
            return response()->json([
                'message' => $existingStaffId->trashed()
                    ? 'A staff account with this Staff ID exists in Trash. Restore it instead of creating a new one.'
                    : 'The Staff ID has already been taken.',
                'errors' => ['staffId' => [$existingStaffId->trashed()
                    ? 'A staff account with this Staff ID exists in Trash. Restore it instead of creating a new one.'
                    : 'The Staff ID has already been taken.']],
            ], 422);
        }

        $existingUsername = Staff::withTrashed()->where('username', $data['username'])->first();
        if ($existingUsername) {
            return response()->json([
                'message' => $existingUsername->trashed()
                    ? 'A staff account with this username exists in Trash. Restore it instead of creating a new one.'
                    : 'The username has already been taken.',
                'errors' => ['username' => [$existingUsername->trashed()
                    ? 'A staff account with this username exists in Trash. Restore it instead of creating a new one.'
                    : 'The username has already been taken.']],
            ], 422);
        }

        $staff = Staff::create([
            'staff_id'              => $data['staffId'],
            'first_name'            => $data['firstName'],
            'middle_name'           => $data['middleName'] ?? null,
            'last_name'             => $data['lastName'],
            'suffix'                => ($data['suffix'] ?? 'none') === 'none' ? null : $data['suffix'],
            'sex'                   => $data['sex'] ?? null,
            'religion'              => $data['religion'] ?? null,
            'ethnic_group'          => $data['ethnicGroup'] ?? null,
            'region'                => $data['region'] ?? null,
            'province'              => $data['province'] ?? null,
            'city_municipality'     => $data['cityMunicipality'] ?? null,
            'barangay'              => $data['barangay'] ?? null,
            'tin'                   => $data['tin'] ?? null,
            'fund_source'           => $data['fundSource'] ?? null,
            'position'              => $data['position'] ?? null,
            'nature_of_appointment' => $data['natureOfAppointment'] ?? null,
            'hiring_arrangement'    => $data['hiringArrangement'] ?? null,
            'item_status'           => $data['itemStatus'] ?? null,
            'degree_finished'       => $data['degreeFinished'] ?? null,
            'minor'                 => $data['minor'] ?? null,
            'post_graduate'         => $data['postGraduate'] ?? null,
            'prc_specialization'    => $data['prcSpecialization'] ?? null,
            'username'              => $data['username'],
            'status'                => 'pending',
        ]);

        $activationCode = $activationCodes->generateForStaff($staff->id);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_STAFF_CREATED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin created staff account for "' . trim($staff->first_name . ' ' . $staff->last_name) . '" (' . $staff->staff_id . ').',
            subject: $staff,
            subjectLabel: $staff->staff_id,
        );

        return response()->json([
            'message' => 'Staff account created successfully. Provide the activation code to the staff member.',
            'staff' => $this->staffResource($staff),
            'activation_code' => $activationCode,
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $trashed = filter_var($request->query('trashed', false), FILTER_VALIDATE_BOOLEAN);

        $query = $trashed ? Staff::onlyTrashed() : Staff::query();
        $query->orderByDesc($trashed ? 'deleted_at' : 'created_at');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('staff_id', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%");
            });
        }

        $staffs = $query->paginate(10);

        $staffs->getCollection()->transform(function (Staff $item) {
            return $this->staffResource($item);
        });

        return response()->json($staffs);
    }

    public function metrics(): JsonResponse
    {
        // Single GROUP BY replaces 5 separate COUNT queries.
        $counts = Staff::withoutTrashed()
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        return response()->json([
            'total'    => $counts->sum(),
            'active'   => (int) ($counts['active']   ?? 0),
            'inactive' => (int) ($counts['inactive'] ?? 0),
            'pending'  => (int) ($counts['pending']  ?? 0),
            'trashed'  => Staff::onlyTrashed()->count(),
        ]);
    }

    public function update(Request $request, Staff $staff): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'staffId'             => 'required|string|max:50',
            'firstName'           => 'required|string|max:100',
            'middleName'          => 'nullable|string|max:100',
            'lastName'            => 'required|string|max:100',
            'suffix'              => 'nullable|in:' . implode(',', self::SUFFIXES),
            'sex'                 => 'nullable|in:' . implode(',', self::SEXES),
            'religion'            => 'nullable|string|max:150',
            'ethnicGroup'         => 'nullable|string|max:150',
            'region'              => 'nullable|string|max:150',
            'province'            => 'nullable|string|max:150',
            'cityMunicipality'    => 'nullable|string|max:150',
            'barangay'            => 'nullable|string|max:150',

            'tin'                 => 'nullable|string|max:50',
            'fundSource'          => 'nullable|string|max:150',
            'position'            => 'nullable|string|max:150',
            'natureOfAppointment' => 'nullable|string|max:150',
            'hiringArrangement'   => 'nullable|string|max:150',
            'itemStatus'          => 'nullable|string|max:150',

            'degreeFinished'      => 'nullable|string|max:255',
            'minor'               => 'nullable|string|max:255',
            'postGraduate'        => 'nullable|string|max:255',
            'prcSpecialization'   => 'nullable|string|max:255',

            'username'            => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $existingStaffId = Staff::withTrashed()->where('staff_id', $data['staffId'])->where('id', '!=', $staff->id)->first();
        if ($existingStaffId) {
            return response()->json([
                'message' => $existingStaffId->trashed()
                    ? 'A staff account with this Staff ID exists in Trash. Restore it instead of reusing the ID.'
                    : 'The Staff ID has already been taken.',
                'errors' => ['staffId' => [$existingStaffId->trashed()
                    ? 'A staff account with this Staff ID exists in Trash. Restore it instead of reusing the ID.'
                    : 'The Staff ID has already been taken.']],
            ], 422);
        }

        $existingUsername = Staff::withTrashed()->where('username', $data['username'])->where('id', '!=', $staff->id)->first();
        if ($existingUsername) {
            return response()->json([
                'message' => $existingUsername->trashed()
                    ? 'A staff account with this username exists in Trash. Restore it instead of reusing the username.'
                    : 'The username has already been taken.',
                'errors' => ['username' => [$existingUsername->trashed()
                    ? 'A staff account with this username exists in Trash. Restore it instead of reusing the username.'
                    : 'The username has already been taken.']],
            ], 422);
        }

        $staff->update([
            'staff_id'              => $data['staffId'],
            'first_name'            => $data['firstName'],
            'middle_name'           => $data['middleName'] ?? null,
            'last_name'             => $data['lastName'],
            'suffix'                => ($data['suffix'] ?? 'none') === 'none' ? null : $data['suffix'],
            'sex'                   => $data['sex'] ?? null,
            'religion'              => $data['religion'] ?? null,
            'ethnic_group'          => $data['ethnicGroup'] ?? null,
            'region'                => $data['region'] ?? null,
            'province'              => $data['province'] ?? null,
            'city_municipality'     => $data['cityMunicipality'] ?? null,
            'barangay'              => $data['barangay'] ?? null,
            'tin'                   => $data['tin'] ?? null,
            'fund_source'           => $data['fundSource'] ?? null,
            'position'              => $data['position'] ?? null,
            'nature_of_appointment' => $data['natureOfAppointment'] ?? null,
            'hiring_arrangement'    => $data['hiringArrangement'] ?? null,
            'item_status'           => $data['itemStatus'] ?? null,
            'degree_finished'       => $data['degreeFinished'] ?? null,
            'minor'                 => $data['minor'] ?? null,
            'post_graduate'         => $data['postGraduate'] ?? null,
            'prc_specialization'    => $data['prcSpecialization'] ?? null,
            'username'              => $data['username'],
        ]);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_STAFF_UPDATED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin updated staff account for "' . trim($staff->first_name . ' ' . $staff->last_name) . '" (' . $staff->staff_id . ').',
            subject: $staff,
            subjectLabel: $staff->staff_id,
        );

        return response()->json([
            'message' => 'Staff account updated successfully',
            'staff' => $this->staffResource($staff),
        ]);
    }

    public function destroy(Request $request, Staff $staff): JsonResponse
    {
        $staffLabel = $staff->staff_id;
        $staffName  = trim($staff->first_name . ' ' . $staff->last_name);

        $staff->tokens()->delete();
        $staff->delete();

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_STAFF_DELETED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin moved staff account for "' . $staffName . '" (' . $staffLabel . ') to Trash.',
            subjectLabel: $staffLabel,
        );

        return response()->json([
            'message' => 'Staff account moved to Trash successfully.',
        ]);
    }

    public function restore(Request $request, int $id): JsonResponse
    {
        $staff = Staff::withTrashed()->findOrFail($id);

        if (! $staff->trashed()) {
            return response()->json([
                'message' => 'Staff account is not in Trash.',
            ], 422);
        }

        $usernameConflict = Staff::where('username', $staff->username)->exists();
        $staffIdConflict = Staff::where('staff_id', $staff->staff_id)->exists();

        if ($usernameConflict || $staffIdConflict) {
            return response()->json([
                'message' => 'Cannot restore this account because its Staff ID or username is already in use by another active account.',
            ], 409);
        }

        $staff->restore();
        $staff->update(['status' => 'inactive']);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_STAFF_RESTORED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin restored staff account for "' . trim($staff->first_name . ' ' . $staff->last_name) . '" (' . $staff->staff_id . ') from Trash. Account set to inactive.',
            subject: $staff,
            subjectLabel: $staff->staff_id,
        );

        return response()->json([
            'message' => 'Staff account restored successfully. The account is inactive; activate it when ready.',
            'staff' => $this->staffResource($staff->fresh()),
        ]);
    }

    /**
     * Activate or deactivate a staff account.
     * Only active staff may be deactivated; only inactive staff may be reactivated.
     * Pending accounts cannot be toggled.
     */
    public function toggleStatus(Request $request, Staff $staff): JsonResponse
    {
        if ($staff->status === 'pending') {
            return response()->json([
                'message' => 'Cannot change the status of a pending account. The staff member must activate their account first.',
            ], 422);
        }

        if ($staff->status === 'active') {
            // Deactivate: revoke all tokens so the session is invalidated immediately
            $staff->tokens()->delete();
            $staff->update(['status' => 'inactive']);

            AuditLogService::log(
                actor: $request->user('admin'),
                role: AuditLog::ROLE_ADMIN,
                action: AuditLog::ACT_STAFF_DEACTIVATED,
                category: AuditLog::CAT_USER_MGMT,
                description: 'Admin deactivated staff account for "' . trim($staff->first_name . ' ' . $staff->last_name) . '" (' . $staff->staff_id . ').',
                subject: $staff,
                subjectLabel: $staff->staff_id,
            );

            return response()->json([
                'message' => 'Staff account deactivated successfully.',
                'status'  => 'inactive',
            ]);
        }

        // status === 'inactive' → reactivate
        $staff->update(['status' => 'active']);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_STAFF_REACTIVATED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin reactivated staff account for "' . trim($staff->first_name . ' ' . $staff->last_name) . '" (' . $staff->staff_id . ').',
            subject: $staff,
            subjectLabel: $staff->staff_id,
        );

        return response()->json([
            'message' => 'Staff account activated successfully.',
            'status'  => 'active',
        ]);
    }

    /**
     * Return the full profile of a staff member for admin viewing.
     */
    public function show(int $id): JsonResponse
    {
        $staff = Staff::withTrashed()->findOrFail($id);

        return response()->json([
            'staff' => $this->staffResource($staff),
        ]);
    }

    /**
     * Regenerate recovery codes for a staff member (admin fallback).
     * Invalidates unused codes and returns a fresh set (shown once).
     */
    public function regenerateRecoveryCodes(Request $request, Staff $staff, RecoveryCodeService $recoveryCodes): JsonResponse
    {
        if ($staff->status !== 'active') {
            return response()->json([
                'message' => 'Recovery codes can only be regenerated for active accounts.',
            ], 422);
        }

        $codes = $recoveryCodes->generateForStaff($staff->id);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_STAFF_RECOVERY_CODES_REGENERATED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin regenerated recovery codes for staff "' . trim($staff->first_name . ' ' . $staff->last_name) . '" (' . $staff->staff_id . ').',
            subject: $staff,
            subjectLabel: $staff->staff_id,
            metadata: ['count' => count($codes)],
        );

        return response()->json([
            'message' => 'Recovery codes regenerated successfully.',
            'recovery_codes' => $codes,
            'staff' => [
                'id' => $staff->id,
                'staff_id' => $staff->staff_id,
                'first_name' => $staff->first_name,
                'last_name' => $staff->last_name,
            ],
        ]);
    }

    private function staffResource(Staff $staff): array
    {
        return [
            'id'                     => $staff->id,
            'staff_id'               => $staff->staff_id,
            'first_name'             => $staff->first_name,
            'middle_name'            => $staff->middle_name,
            'last_name'              => $staff->last_name,
            'suffix'                 => $staff->suffix,
            'sex'                    => $staff->sex,
            'religion'               => $staff->religion,
            'ethnic_group'           => $staff->ethnic_group,
            'region'                 => $staff->region,
            'province'               => $staff->province,
            'city_municipality'      => $staff->city_municipality,
            'barangay'               => $staff->barangay,
            'tin'                    => $staff->tin,
            'fund_source'            => $staff->fund_source,
            'position'               => $staff->position,
            'nature_of_appointment'  => $staff->nature_of_appointment,
            'hiring_arrangement'     => $staff->hiring_arrangement,
            'item_status'            => $staff->item_status,
            'degree_finished'        => $staff->degree_finished,
            'minor'                  => $staff->minor,
            'post_graduate'          => $staff->post_graduate,
            'prc_specialization'     => $staff->prc_specialization,
            'username'               => $staff->username,
            'status'                 => $staff->status,
            'activated_at'           => $staff->activated_at,
            'created_at'             => $staff->created_at,
            'deleted_at'             => $staff->deleted_at,
        ];
    }
}
