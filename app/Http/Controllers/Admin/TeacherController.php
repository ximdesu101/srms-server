<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\SubmissionRequest;
use App\Models\Admin\Teacher;
use App\Models\AuditLog;
use App\Services\ActivationCodeService;
use App\Services\AuditLogService;
use App\Services\RecoveryCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class TeacherController extends Controller
{
    private const POSITIONS = [
        'Teacher I',
        'Teacher II',
        'Teacher III',
        'Teacher IV',
        'Teacher V',
        'Teacher VI',
        'Teacher VII',
        'Master Teacher I',
        'Master Teacher II',
        'Master Teacher III',
        'Master Teacher IV',
        'Master Teacher V',
    ];

    private const CLASS_ADVISORIES = ['Grade 1', 'Grade 2', 'Grade 3', 'Grade 4', 'Grade 5', 'Grade 6'];
    private const SUFFIXES = ['none', 'Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];
    private const SEXES = ['Male', 'Female'];

    public function store(Request $request, ActivationCodeService $activationCodes): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'teacherId'           => 'required|string|max:50',
            'firstName'           => 'required|string|max:100',
            'middleName'          => 'nullable|string|max:100',
            'lastName'            => 'required|string|max:100',
            'suffix'              => 'nullable|in:' . implode(',', self::SUFFIXES),
            'sex'                 => 'nullable|in:' . implode(',', self::SEXES),
            'religion'            => 'nullable|string|max:150',
            'ethnicGroup'         => 'nullable|string|max:150',

            'tin'                 => 'nullable|string|max:50',
            'fundSource'          => 'nullable|string|max:150',
            'position'            => 'required|in:' . implode(',', self::POSITIONS),
            'natureOfAppointment' => 'nullable|string|max:150',
            'hiringArrangement'   => 'nullable|string|max:150',
            'itemStatus'          => 'nullable|string|max:150',

            'degreeFinished'      => 'nullable|string|max:255',
            'minor'               => 'nullable|string|max:255',
            'postGraduate'        => 'nullable|string|max:255',
            'prcSpecialization'   => 'nullable|string|max:255',

            'classAdvisory'       => 'required|in:' . implode(',', self::CLASS_ADVISORIES),
            'region'              => 'required|string|max:150',
            'province'            => 'required|string|max:150',
            'cityMunicipality'    => 'required|string|max:150',
            'barangay'            => 'required|string|max:150',
            'contactNumber'       => ['required', 'string', 'max:20', 'regex:/^[\d\s\+\-\(\)]+$/'],
            'username'            => 'required|string|max:50',
        ], [
            'contactNumber.regex' => 'Contact number may only contain digits, spaces, +, -, and parentheses.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $existingTeacherId = Teacher::withTrashed()->where('teacher_id', $data['teacherId'])->first();
        if ($existingTeacherId) {
            return response()->json([
                'message' => $existingTeacherId->trashed()
                    ? 'A teacher account with this Teacher ID exists in Trash. Restore it instead of creating a new one.'
                    : 'The Teacher ID has already been taken.',
                'errors' => ['teacherId' => [$existingTeacherId->trashed()
                    ? 'A teacher account with this Teacher ID exists in Trash. Restore it instead of creating a new one.'
                    : 'The Teacher ID has already been taken.']],
            ], 422);
        }

        $existingUsername = Teacher::withTrashed()->where('username', $data['username'])->first();
        if ($existingUsername) {
            return response()->json([
                'message' => $existingUsername->trashed()
                    ? 'A teacher account with this username exists in Trash. Restore it instead of creating a new one.'
                    : 'The username has already been taken.',
                'errors' => ['username' => [$existingUsername->trashed()
                    ? 'A teacher account with this username exists in Trash. Restore it instead of creating a new one.'
                    : 'The username has already been taken.']],
            ], 422);
        }

        $teacher = Teacher::create([
            'teacher_id'            => $data['teacherId'],
            'tin'                   => $data['tin'] ?? null,
            'first_name'            => $data['firstName'],
            'middle_name'           => $data['middleName'] ?? null,
            'last_name'             => $data['lastName'],
            'suffix'                => ($data['suffix'] ?? 'none') === 'none' ? null : $data['suffix'],
            'sex'                   => $data['sex'] ?? null,
            'religion'              => $data['religion'] ?? null,
            'ethnic_group'          => $data['ethnicGroup'] ?? null,
            'fund_source'           => $data['fundSource'] ?? null,
            'position'              => $data['position'],
            'nature_of_appointment' => $data['natureOfAppointment'] ?? null,
            'hiring_arrangement'    => $data['hiringArrangement'] ?? null,
            'item_status'           => $data['itemStatus'] ?? null,
            'degree_finished'       => $data['degreeFinished'] ?? null,
            'minor'                 => $data['minor'] ?? null,
            'post_graduate'         => $data['postGraduate'] ?? null,
            'prc_specialization'    => $data['prcSpecialization'] ?? null,
            'class_advisory'        => $data['classAdvisory'],
            'region'                => $data['region'],
            'province'              => $data['province'] ?? null,
            'city_municipality'     => $data['cityMunicipality'],
            'barangay'              => $data['barangay'],
            'contact_number'        => $data['contactNumber'],
            'username'              => $data['username'],
            'status'                => 'pending',
        ]);

        $activationCode = $activationCodes->generateFor($teacher->id);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_TEACHER_CREATED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin created teacher account for "' . trim($teacher->first_name . ' ' . $teacher->last_name) . '" (' . $teacher->teacher_id . ').',
            subject: $teacher,
            subjectLabel: $teacher->teacher_id,
        );

        return response()->json([
            'message' => 'Teacher account created successfully',
            'teacher' => $this->teacherResource($teacher),
            'activation_code' => $activationCode,
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $trashed = filter_var($request->query('trashed', false), FILTER_VALIDATE_BOOLEAN);

        $query = $trashed ? Teacher::onlyTrashed() : Teacher::query();

        $teachers = $query
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('teacher_id', 'like', "%{$search}%");
                });
            })
            ->orderByDesc($trashed ? 'deleted_at' : 'created_at')
            ->paginate(10);

        return response()->json($teachers);
    }

    public function metrics(): JsonResponse
    {
        // Single GROUP BY replaces 5 separate COUNT queries.
        $counts = Teacher::withoutTrashed()
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        return response()->json([
            'total'    => $counts->sum(),
            'active'   => (int) ($counts['active']   ?? 0),
            'inactive' => (int) ($counts['inactive'] ?? 0),
            'pending'  => (int) ($counts['pending']  ?? 0),
            'trashed'  => Teacher::onlyTrashed()->count(),
        ]);
    }

    public function update(Request $request, Teacher $teacher): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'teacherId'           => 'required|string|max:50',
            'firstName'           => 'required|string|max:100',
            'middleName'          => 'nullable|string|max:100',
            'lastName'            => 'required|string|max:100',
            'suffix'              => 'nullable|in:' . implode(',', self::SUFFIXES),
            'sex'                 => 'nullable|in:' . implode(',', self::SEXES),
            'religion'            => 'nullable|string|max:150',
            'ethnicGroup'         => 'nullable|string|max:150',

            'tin'                 => 'nullable|string|max:50',
            'fundSource'          => 'nullable|string|max:150',
            'position'            => 'required|in:' . implode(',', self::POSITIONS),
            'natureOfAppointment' => 'nullable|string|max:150',
            'hiringArrangement'   => 'nullable|string|max:150',
            'itemStatus'          => 'nullable|string|max:150',

            'degreeFinished'      => 'nullable|string|max:255',
            'minor'               => 'nullable|string|max:255',
            'postGraduate'        => 'nullable|string|max:255',
            'prcSpecialization'   => 'nullable|string|max:255',

            'classAdvisory'       => 'required|in:' . implode(',', self::CLASS_ADVISORIES),
            'region'              => 'nullable|string|max:150',
            'province'            => 'nullable|string|max:150',
            'cityMunicipality'    => 'nullable|string|max:150',
            'barangay'            => 'nullable|string|max:150',
            'contactNumber'       => ['nullable', 'string', 'max:20', 'regex:/^[\d\s\+\-\(\)]+$/'],
            'username'            => 'required|string|max:50',
        ], [
            'contactNumber.regex' => 'Contact number may only contain digits, spaces, +, -, and parentheses.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $existingTeacherId = Teacher::withTrashed()->where('teacher_id', $data['teacherId'])->where('id', '!=', $teacher->id)->first();
        if ($existingTeacherId) {
            return response()->json([
                'message' => $existingTeacherId->trashed()
                    ? 'A teacher account with this Teacher ID exists in Trash. Restore it instead of reusing the ID.'
                    : 'The Teacher ID has already been taken.',
                'errors' => ['teacherId' => [$existingTeacherId->trashed()
                    ? 'A teacher account with this Teacher ID exists in Trash. Restore it instead of reusing the ID.'
                    : 'The Teacher ID has already been taken.']],
            ], 422);
        }

        $existingUsername = Teacher::withTrashed()->where('username', $data['username'])->where('id', '!=', $teacher->id)->first();
        if ($existingUsername) {
            return response()->json([
                'message' => $existingUsername->trashed()
                    ? 'A teacher account with this username exists in Trash. Restore it instead of reusing the username.'
                    : 'The username has already been taken.',
                'errors' => ['username' => [$existingUsername->trashed()
                    ? 'A teacher account with this username exists in Trash. Restore it instead of reusing the username.'
                    : 'The username has already been taken.']],
            ], 422);
        }

        $teacher->update([
            'teacher_id'            => $data['teacherId'],
            'tin'                   => $data['tin'] ?? null,
            'first_name'            => $data['firstName'],
            'middle_name'           => $data['middleName'] ?? null,
            'last_name'             => $data['lastName'],
            'suffix'                => ($data['suffix'] ?? 'none') === 'none' ? null : $data['suffix'],
            'sex'                   => $data['sex'] ?? null,
            'religion'              => $data['religion'] ?? null,
            'ethnic_group'          => $data['ethnicGroup'] ?? null,
            'fund_source'           => $data['fundSource'] ?? null,
            'position'              => $data['position'],
            'nature_of_appointment' => $data['natureOfAppointment'] ?? null,
            'hiring_arrangement'    => $data['hiringArrangement'] ?? null,
            'item_status'           => $data['itemStatus'] ?? null,
            'degree_finished'       => $data['degreeFinished'] ?? null,
            'minor'                 => $data['minor'] ?? null,
            'post_graduate'         => $data['postGraduate'] ?? null,
            'prc_specialization'    => $data['prcSpecialization'] ?? null,
            'class_advisory'        => $data['classAdvisory'],
            'region'                => $data['region'] ?? null,
            'province'              => $data['province'] ?? null,
            'city_municipality'     => $data['cityMunicipality'] ?? null,
            'barangay'              => $data['barangay'] ?? null,
            'contact_number'        => $data['contactNumber'] ?? null,
            'username'              => $data['username'],
        ]);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_TEACHER_UPDATED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin updated teacher account for "' . trim($teacher->first_name . ' ' . $teacher->last_name) . '" (' . $teacher->teacher_id . ').',
            subject: $teacher,
            subjectLabel: $teacher->teacher_id,
        );

        return response()->json([
            'message' => 'Teacher account updated successfully',
            'teacher' => $this->teacherResource($teacher),
        ]);
    }

    public function destroy(Request $request, Teacher $teacher): JsonResponse
    {
        $teacherLabel = $teacher->teacher_id;
        $teacherName  = trim($teacher->first_name . ' ' . $teacher->last_name);

        $openStatuses = [
            SubmissionRequest::STATUS_REQUESTED,
            SubmissionRequest::STATUS_ACKNOWLEDGED,
            SubmissionRequest::STATUS_OVERDUE,
        ];

        $cancelledRequests = SubmissionRequest::where('teacher_id', $teacher->id)
            ->whereIn('status', $openStatuses)
            ->update([
                'status' => SubmissionRequest::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ]);

        $teacher->tokens()->delete();
        $teacher->delete();

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_TEACHER_DELETED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin moved teacher account for "' . $teacherName . '" (' . $teacherLabel . ') to Trash.',
            subjectLabel: $teacherLabel,
            metadata: [
                'cancelled_submission_requests' => $cancelledRequests,
                'reason' => 'teacher_account_deleted',
            ],
        );

        return response()->json([
            'message' => 'Teacher account moved to Trash successfully.',
            'cancelled_submission_requests' => $cancelledRequests,
        ]);
    }

    public function restore(Request $request, int $id): JsonResponse
    {
        $teacher = Teacher::withTrashed()->findOrFail($id);

        if (! $teacher->trashed()) {
            return response()->json([
                'message' => 'Teacher account is not in Trash.',
            ], 422);
        }

        $usernameConflict = Teacher::where('username', $teacher->username)->exists();
        $teacherIdConflict = Teacher::where('teacher_id', $teacher->teacher_id)->exists();

        if ($usernameConflict || $teacherIdConflict) {
            return response()->json([
                'message' => 'Cannot restore this account because its Teacher ID or username is already in use by another active account.',
            ], 409);
        }

        $teacher->restore();
        $teacher->update(['status' => 'inactive']);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_TEACHER_RESTORED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin restored teacher account for "' . trim($teacher->first_name . ' ' . $teacher->last_name) . '" (' . $teacher->teacher_id . ') from Trash. Account set to inactive.',
            subject: $teacher,
            subjectLabel: $teacher->teacher_id,
        );

        return response()->json([
            'message' => 'Teacher account restored successfully. The account is inactive; activate it when ready.',
            'teacher' => $this->teacherResource($teacher->fresh()),
        ]);
    }

    public function toggleStatus(Request $request, Teacher $teacher): JsonResponse
    {
        if ($teacher->status === 'pending') {
            return response()->json([
                'message' => 'Cannot change the status of a pending account. The teacher must activate their account first.',
            ], 422);
        }

        if ($teacher->status === 'active') {
            $teacher->tokens()->delete();
            $teacher->update(['status' => 'inactive']);

            AuditLogService::log(
                actor: $request->user('admin'),
                role: AuditLog::ROLE_ADMIN,
                action: AuditLog::ACT_TEACHER_DEACTIVATED,
                category: AuditLog::CAT_USER_MGMT,
                description: 'Admin deactivated teacher account for "' . trim($teacher->first_name . ' ' . $teacher->last_name) . '" (' . $teacher->teacher_id . ').',
                subject: $teacher,
                subjectLabel: $teacher->teacher_id,
            );

            return response()->json([
                'message' => 'Teacher account deactivated successfully.',
                'status'  => 'inactive',
            ]);
        }

        $teacher->update(['status' => 'active']);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_TEACHER_REACTIVATED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin reactivated teacher account for "' . trim($teacher->first_name . ' ' . $teacher->last_name) . '" (' . $teacher->teacher_id . ').',
            subject: $teacher,
            subjectLabel: $teacher->teacher_id,
        );

        return response()->json([
            'message' => 'Teacher account activated successfully.',
            'status'  => 'active',
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $teacher = Teacher::withTrashed()->findOrFail($id);

        return response()->json([
            'teacher' => $this->teacherResource($teacher),
        ]);
    }

    /**
     * Regenerate recovery codes for a teacher (admin fallback).
     * Invalidates unused codes and returns a fresh set (shown once).
     */
    public function regenerateRecoveryCodes(Request $request, Teacher $teacher, RecoveryCodeService $recoveryCodes): JsonResponse
    {
        if ($teacher->status !== 'active') {
            return response()->json([
                'message' => 'Recovery codes can only be regenerated for active accounts.',
            ], 422);
        }

        $codes = $recoveryCodes->generateForTeacher($teacher->id);

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_TEACHER_RECOVERY_CODES_REGENERATED,
            category: AuditLog::CAT_USER_MGMT,
            description: 'Admin regenerated recovery codes for teacher "' . trim($teacher->first_name . ' ' . $teacher->last_name) . '" (' . $teacher->teacher_id . ').',
            subject: $teacher,
            subjectLabel: $teacher->teacher_id,
            metadata: ['count' => count($codes)],
        );

        return response()->json([
            'message' => 'Recovery codes regenerated successfully.',
            'recovery_codes' => $codes,
            'teacher' => [
                'id' => $teacher->id,
                'teacher_id' => $teacher->teacher_id,
                'first_name' => $teacher->first_name,
                'last_name' => $teacher->last_name,
            ],
        ]);
    }

    private function teacherResource(Teacher $teacher): array
    {
        return [
            'id'                    => $teacher->id,
            'teacher_id'            => $teacher->teacher_id,
            'tin'                   => $teacher->tin,
            'first_name'            => $teacher->first_name,
            'middle_name'           => $teacher->middle_name,
            'last_name'             => $teacher->last_name,
            'suffix'                => $teacher->suffix,
            'sex'                   => $teacher->sex,
            'religion'              => $teacher->religion,
            'ethnic_group'          => $teacher->ethnic_group,
            'fund_source'           => $teacher->fund_source,
            'position'              => $teacher->position,
            'nature_of_appointment' => $teacher->nature_of_appointment,
            'hiring_arrangement'    => $teacher->hiring_arrangement,
            'item_status'           => $teacher->item_status,
            'degree_finished'       => $teacher->degree_finished,
            'minor'                 => $teacher->minor,
            'post_graduate'         => $teacher->post_graduate,
            'prc_specialization'    => $teacher->prc_specialization,
            'class_advisory'        => $teacher->class_advisory,
            'region'                => $teacher->region,
            'province'              => $teacher->province,
            'city_municipality'     => $teacher->city_municipality,
            'barangay'              => $teacher->barangay,
            'contact_number'        => $teacher->contact_number,
            'username'              => $teacher->username,
            'status'                => $teacher->status,
            'activated_at'          => $teacher->activated_at,
            'created_at'            => $teacher->created_at,
            'deleted_at'            => $teacher->deleted_at,
        ];
    }
}
