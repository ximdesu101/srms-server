<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Staff;
use App\Models\AuditLog;
use App\Services\ActivationCodeService;
use App\Services\AuditLogService;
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
            'staffId'             => 'required|string|max:50|unique:staffs,staff_id',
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

            'username'            => 'required|string|max:50|unique:staffs,username',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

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

        $query = Staff::query()->orderByDesc('created_at');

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
        return response()->json([
            'total'    => Staff::count(),
            'active'   => Staff::where('status', 'active')->count(),
            'inactive' => Staff::where('status', 'inactive')->count(),
            'pending'  => Staff::where('status', 'pending')->count(),
        ]);
    }

    public function update(Request $request, Staff $staff): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'staffId'             => 'required|string|max:50|unique:staffs,staff_id,' . $staff->id,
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

            'username'            => 'required|string|max:50|unique:staffs,username,' . $staff->id,
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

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

        $staff->delete();

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_STAFF_DELETED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin deleted staff account for "' . $staffName . '" (' . $staffLabel . ').',
            subjectLabel: $staffLabel,
        );

        return response()->json([
            'message' => 'Staff account deleted successfully',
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
    public function show(Staff $staff): JsonResponse
    {
        return response()->json([
            'staff' => $this->staffResource($staff),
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
        ];
    }
}
