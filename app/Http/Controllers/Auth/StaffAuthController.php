<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin\Staff;
use App\Models\Admin\StaffActivationCode;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Services\RecoveryCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class StaffAuthController extends Controller
{
    /**
     * Look up a pending staff by their staff_id.
     */
    public function lookup(string $staffId): JsonResponse
    {
        $staff = Staff::where('staff_id', $staffId)
            ->where('status', 'pending')
            ->first();

        if (! $staff) {
            return response()->json([
                'message' => 'No pending account found for this Staff ID.',
            ], 404);
        }

        return response()->json([
            'first_name' => $staff->first_name,
            'last_name'  => $staff->last_name,
        ], 200);
    }

    /**
     * Look up an active staff by their staff_id for password reset.
     */
    public function resetLookup(string $staffId): JsonResponse
    {
        $staff = Staff::where('staff_id', $staffId)
            ->where('status', 'active')
            ->first(['first_name', 'last_name']);

        if (! $staff) {
            return response()->json([
                'message' => 'No active account found for this Staff ID.',
            ], 404);
        }

        return response()->json([
            'first_name' => $staff->first_name,
            'last_name'  => $staff->last_name,
        ], 200);
    }

    /**
     * Activate a staff account using the one-time activation code.
     */
    public function activate(Request $request, RecoveryCodeService $recoveryCodes): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'staffId'          => 'required|string',
            'firstName'        => 'required|string',
            'lastName'         => 'required|string',
            'activationCode'   => 'required|string',
            'password'         => [
                'required',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols(),
                'confirmed',
            ],
        ], [
            'password.min' => 'Password must be at least 8 characters.',
            'password.mixed' => 'Password must contain at least one uppercase and one lowercase letter.',
            'password.numbers' => 'Password must contain at least one number.',
            'password.symbols' => 'Password must contain at least one special character (e.g. ! @ # $ % & *).',
            'password.confirmed' => 'Password confirmation does not match.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $staff = Staff::where('staff_id', $request->staffId)->first();

        if (! $staff) {
            return response()->json([
                'message' => 'No staff found with that ID.',
            ], 404);
        }

        if (
            strtolower($staff->first_name) !== strtolower($request->firstName) ||
            strtolower($staff->last_name)  !== strtolower($request->lastName)
        ) {
            return response()->json([
                'message' => 'The provided name does not match our records.',
            ], 422);
        }

        if ($staff->status !== 'pending') {
            return response()->json([
                'message' => 'This account has already been activated.',
            ], 409);
        }

        $codeHash = hash('sha256', $request->activationCode);

        $activationCode = StaffActivationCode::where('staff_id', $staff->id)
            ->where('code_hash', $codeHash)
            ->where('status', 'unused')
            ->first();

        if (! $activationCode) {
            return response()->json([
                'message' => 'Invalid or already used activation code.',
            ], 422);
        }

        $recoveryCodeList = DB::transaction(function () use ($staff, $activationCode, $request, $recoveryCodes) {
            $staff->update([
                'password'     => $request->password,
                'status'       => 'active',
                'activated_at' => now(),
            ]);

            $activationCode->update([
                'status'  => 'used',
                'used_at' => now(),
            ]);

            return $recoveryCodes->generateForStaff($staff->id);
        });

        AuditLogService::log(
            actor: $staff,
            role: 'staff',
            action: 'staff.activated',
            category: AuditLog::CAT_AUTH,
            description: 'Staff account "' . $staff->username . '" activated successfully.',
            subject: $staff,
            subjectLabel: $staff->staff_id,
        );

        AuditLogService::log(
            actor: $staff,
            role: AuditLog::ROLE_STAFF,
            action: AuditLog::ACT_STAFF_RECOVERY_CODES_GENERATED,
            category: AuditLog::CAT_AUTH,
            description: 'Recovery codes were generated for staff "' . $staff->username . '" during activation.',
            subject: $staff,
            subjectLabel: $staff->staff_id,
            metadata: ['count' => count($recoveryCodeList)],
        );

        return response()->json([
            'message' => 'Account activated successfully. You may now log in.',
            'recovery_codes' => $recoveryCodeList,
        ], 200);
    }

    /**
     * Authenticate a staff user.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $staff = Staff::where('username', $request->username)->first();

        if (! $staff || ! $staff->password || ! Hash::check($request->password, $staff->password)) {
            AuditLogService::log(
                actor: null,
                role: 'staff',
                action: 'staff.login.failed',
                category: AuditLog::CAT_AUTH,
                description: 'Failed login attempt for staff username "' . $request->username . '".',
                status: AuditLog::STATUS_FAILED,
            );

            return response()->json([
                'message' => 'Invalid username or password.',
            ], 401);
        }

        if ($staff->status !== 'active') {
            return response()->json([
                'message' => $staff->status === 'inactive'
                    ? 'Your account has been deactivated. Please contact the administrator.'
                    : 'Your account is not yet activated. Please use your activation code first.',
            ], 403);
        }

        $staff->tokens()->delete();

        $token = $staff->createToken('staff-token')->plainTextToken;

        AuditLogService::log(
            actor: $staff,
            role: 'staff',
            action: 'staff.login',
            category: AuditLog::CAT_AUTH,
            description: 'Staff "' . $staff->username . '" logged in successfully.',
        );

        return response()->json([
            'message' => 'Login successful.',
            'staff'   => $this->staffResource($staff),
            'token'   => $token,
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'staff' => $this->staffResource($request->user('staff')),
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $staff = $request->user('staff');

        AuditLogService::log(
            actor: $staff,
            role: 'staff',
            action: 'staff.logout',
            category: AuditLog::CAT_AUTH,
            description: 'Staff "' . $staff->username . '" logged out.',
        );

        $staff->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout successful.',
        ], 200);
    }

    /**
     * Reset password using a one-time recovery code.
     */
    public function resetPassword(Request $request, RecoveryCodeService $recoveryCodes): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'staffId'      => 'required|string',
            'firstName'    => 'required|string',
            'lastName'     => 'required|string',
            'recoveryCode' => 'required|string',
            'password'     => [
                'required',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols(),
                'confirmed',
            ],
        ], [
            'password.min' => 'Password must be at least 8 characters.',
            'password.mixed' => 'Password must contain at least one uppercase and one lowercase letter.',
            'password.numbers' => 'Password must contain at least one number.',
            'password.symbols' => 'Password must contain at least one special character (e.g. ! @ # $ % & *).',
            'password.confirmed' => 'Password confirmation does not match.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $staff = Staff::where('staff_id', $request->staffId)->first();

        if (! $staff) {
            return response()->json([
                'message' => 'No account found for the provided details.',
            ], 404);
        }

        if (
            strtolower($staff->first_name) !== strtolower($request->firstName) ||
            strtolower($staff->last_name)  !== strtolower($request->lastName)
        ) {
            return response()->json([
                'message' => 'The provided details do not match our records.',
            ], 422);
        }

        if ($staff->status !== 'active') {
            return response()->json([
                'message' => $staff->status === 'inactive'
                    ? 'This account is deactivated. Please contact the administrator.'
                    : 'This account has not been activated yet.',
            ], 403);
        }

        $consumed = $recoveryCodes->consumeForStaff($staff->id, $request->recoveryCode);

        if (! $consumed) {
            AuditLogService::log(
                actor: $staff,
                role: AuditLog::ROLE_STAFF,
                action: AuditLog::ACT_STAFF_PASSWORD_RESET_FAILED,
                category: AuditLog::CAT_AUTH,
                description: 'Failed password reset attempt for staff "' . $staff->username . '" (invalid or used recovery code).',
                subject: $staff,
                subjectLabel: $staff->staff_id,
                status: AuditLog::STATUS_FAILED,
            );

            return response()->json([
                'message' => 'Invalid or already used recovery code.',
                'errors' => ['recoveryCode' => ['Invalid or already used recovery code.']],
            ], 422);
        }

        DB::transaction(function () use ($staff, $request) {
            $staff->update(['password' => $request->password]);
            $staff->tokens()->delete();
        });

        AuditLogService::log(
            actor: $staff,
            role: AuditLog::ROLE_STAFF,
            action: AuditLog::ACT_STAFF_PASSWORD_RESET,
            category: AuditLog::CAT_AUTH,
            description: 'Staff "' . $staff->username . '" reset their password using a recovery code.',
            subject: $staff,
            subjectLabel: $staff->staff_id,
        );

        return response()->json([
            'message' => 'Password reset successfully. You can now log in with your new password.',
        ], 200);
    }

    private function staffResource(Staff $staff): array
    {
        return [
            'id'                    => $staff->id,
            'staff_id'              => $staff->staff_id,
            'first_name'            => $staff->first_name,
            'middle_name'           => $staff->middle_name,
            'last_name'             => $staff->last_name,
            'suffix'                => $staff->suffix,
            'sex'                   => $staff->sex,
            'religion'              => $staff->religion,
            'ethnic_group'          => $staff->ethnic_group,
            'region'                => $staff->region,
            'province'              => $staff->province,
            'city_municipality'     => $staff->city_municipality,
            'barangay'              => $staff->barangay,
            'tin'                   => $staff->tin,
            'fund_source'           => $staff->fund_source,
            'position'              => $staff->position,
            'nature_of_appointment' => $staff->nature_of_appointment,
            'hiring_arrangement'    => $staff->hiring_arrangement,
            'item_status'           => $staff->item_status,
            'degree_finished'       => $staff->degree_finished,
            'minor'                 => $staff->minor,
            'post_graduate'         => $staff->post_graduate,
            'prc_specialization'    => $staff->prc_specialization,
            'username'              => $staff->username,
            'profile_picture'       => $staff->profile_picture
                ? '/storage/' . ltrim($staff->profile_picture, '/')
                : null,
            'status'                => $staff->status,
            'activated_at'          => $staff->activated_at,
        ];
    }
}