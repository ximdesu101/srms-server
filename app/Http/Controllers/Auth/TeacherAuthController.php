<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin\Teacher;
use App\Models\Admin\TeacherActivationCode;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Services\RecoveryCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class TeacherAuthController extends Controller
{
    /**
     * Look up a pending teacher by their teacher_id.
     */
    public function lookup(string $teacherId): JsonResponse
    {
        $teacher = Teacher::where('teacher_id', $teacherId)
            ->where('status', 'pending')
            ->first();

        if (! $teacher) {
            return response()->json([
                'message' => 'No pending account found for this Teacher ID.',
            ], 404);
        }

        return response()->json([
            'first_name' => $teacher->first_name,
            'last_name'  => $teacher->last_name,
        ], 200);
    }

    /**
     * Look up an active teacher by their teacher_id for password reset.
     */
    public function resetLookup(string $teacherId): JsonResponse
    {
        $teacher = Teacher::where('teacher_id', $teacherId)
            ->where('status', 'active')
            ->first(['first_name', 'last_name']);

        if (! $teacher) {
            return response()->json([
                'message' => 'No active account found for this Teacher ID.',
            ], 404);
        }

        return response()->json([
            'first_name' => $teacher->first_name,
            'last_name'  => $teacher->last_name,
        ], 200);
    }

    /**
     * Activate a teacher account using the one-time activation code.
     */
    public function activate(Request $request, RecoveryCodeService $recoveryCodes): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'teacherId'        => 'required|string',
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

        $teacher = Teacher::where('teacher_id', $request->teacherId)->first();

        if (! $teacher) {
            return response()->json([
                'message' => 'No teacher found with that ID.',
            ], 404);
        }

        if (
            strtolower($teacher->first_name) !== strtolower($request->firstName) ||
            strtolower($teacher->last_name)  !== strtolower($request->lastName)
        ) {
            return response()->json([
                'message' => 'The provided name does not match our records.',
            ], 422);
        }

        if ($teacher->status !== 'pending') {
            return response()->json([
                'message' => 'This account has already been activated.',
            ], 409);
        }

        $codeHash = hash('sha256', $request->activationCode);

        $activationCode = TeacherActivationCode::where('teacher_id', $teacher->id)
            ->where('code_hash', $codeHash)
            ->where('status', 'unused')
            ->first();

        if (! $activationCode) {
            return response()->json([
                'message' => 'Invalid or already used activation code.',
            ], 422);
        }

        $recoveryCodeList = DB::transaction(function () use ($teacher, $activationCode, $request, $recoveryCodes) {
            $teacher->update([
                'password'     => $request->password,
                'status'       => 'active',
                'activated_at' => now(),
            ]);

            $activationCode->update([
                'status'  => 'used',
                'used_at' => now(),
            ]);

            return $recoveryCodes->generateForTeacher($teacher->id);
        });

        $token = $teacher->createToken('teacher-token')->plainTextToken;

        AuditLogService::log(
            actor: $teacher,
            role: AuditLog::ROLE_TEACHER,
            action: AuditLog::ACT_TEACHER_ACTIVATED,
            category: AuditLog::CAT_AUTH,
            description: 'Teacher "' . $teacher->username . '" activated their account.',
            subject: $teacher,
            subjectLabel: $teacher->teacher_id,
        );

        AuditLogService::log(
            actor: $teacher,
            role: AuditLog::ROLE_TEACHER,
            action: AuditLog::ACT_TEACHER_RECOVERY_CODES_GENERATED,
            category: AuditLog::CAT_AUTH,
            description: 'Recovery codes were generated for teacher "' . $teacher->username . '" during activation.',
            subject: $teacher,
            subjectLabel: $teacher->teacher_id,
            metadata: ['count' => count($recoveryCodeList)],
        );

        return response()->json([
            'message' => 'Account activated successfully.',
            'teacher' => $this->teacherResource($teacher->fresh()),
            'token'   => $token,
            'recovery_codes' => $recoveryCodeList,
        ], 200);
    }

    /**
     * Login with username and password.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid credentials',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $teacher = Teacher::where('username', $request->username)->first();

        if (! $teacher || ! Hash::check($request->password, $teacher->password)) {
            AuditLogService::log(
                actor: null,
                role: AuditLog::ROLE_TEACHER,
                action: AuditLog::ACT_TEACHER_LOGIN_FAILED,
                category: AuditLog::CAT_AUTH,
                description: 'Failed teacher login attempt for username "' . $request->username . '".',
                status: AuditLog::STATUS_FAILED,
                metadata: ['attempted_username' => $request->username],
            );

            return response()->json([
                'message' => 'Invalid username or password.',
            ], 401);
        }

        if ($teacher->status !== 'active') {
            return response()->json([
                'message' => $teacher->status === 'inactive'
                    ? 'Your account has been deactivated. Please contact the administrator.'
                    : 'Your account is not yet activated. Please use your activation code first.',
            ], 403);
        }

        // Revoke existing tokens — one active session per teacher
        $teacher->tokens()->delete();

        $token = $teacher->createToken('teacher-token')->plainTextToken;

        AuditLogService::log(
            actor: $teacher,
            role: AuditLog::ROLE_TEACHER,
            action: AuditLog::ACT_TEACHER_LOGIN,
            category: AuditLog::CAT_AUTH,
            description: 'Teacher "' . $teacher->username . '" logged in successfully.',
        );

        return response()->json([
            'message' => 'Login successful.',
            'teacher' => $this->teacherResource($teacher),
            'token'   => $token,
        ], 200);
    }

    /**
     * Return the currently authenticated teacher.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'teacher' => $this->teacherResource($request->user('teacher')),
        ], 200);
    }

    /**
     * Revoke the current token (logout).
     */
    public function logout(Request $request): JsonResponse
    {
        $teacher = $request->user('teacher');

        AuditLogService::log(
            actor: $teacher,
            role: AuditLog::ROLE_TEACHER,
            action: AuditLog::ACT_TEACHER_LOGOUT,
            category: AuditLog::CAT_AUTH,
            description: 'Teacher "' . $teacher->username . '" logged out.',
        );

        $teacher->currentAccessToken()->delete();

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
            'teacherId'    => 'required|string',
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

        $teacher = Teacher::where('teacher_id', $request->teacherId)->first();

        if (! $teacher) {
            return response()->json([
                'message' => 'No account found for the provided details.',
            ], 404);
        }

        if (
            strtolower($teacher->first_name) !== strtolower($request->firstName) ||
            strtolower($teacher->last_name)  !== strtolower($request->lastName)
        ) {
            return response()->json([
                'message' => 'The provided details do not match our records.',
            ], 422);
        }

        if ($teacher->status !== 'active') {
            return response()->json([
                'message' => $teacher->status === 'inactive'
                    ? 'This account is deactivated. Please contact the administrator.'
                    : 'This account has not been activated yet.',
            ], 403);
        }

        $consumed = $recoveryCodes->consumeForTeacher($teacher->id, $request->recoveryCode);

        if (! $consumed) {
            AuditLogService::log(
                actor: $teacher,
                role: AuditLog::ROLE_TEACHER,
                action: AuditLog::ACT_TEACHER_PASSWORD_RESET_FAILED,
                category: AuditLog::CAT_AUTH,
                description: 'Failed password reset attempt for teacher "' . $teacher->username . '" (invalid or used recovery code).',
                subject: $teacher,
                subjectLabel: $teacher->teacher_id,
                status: AuditLog::STATUS_FAILED,
            );

            return response()->json([
                'message' => 'Invalid or already used recovery code.',
                'errors' => ['recoveryCode' => ['Invalid or already used recovery code.']],
            ], 422);
        }

        DB::transaction(function () use ($teacher, $request) {
            $teacher->update(['password' => $request->password]);
            $teacher->tokens()->delete(); // revoke all sessions
        });

        AuditLogService::log(
            actor: $teacher,
            role: AuditLog::ROLE_TEACHER,
            action: AuditLog::ACT_TEACHER_PASSWORD_RESET,
            category: AuditLog::CAT_AUTH,
            description: 'Teacher "' . $teacher->username . '" reset their password using a recovery code.',
            subject: $teacher,
            subjectLabel: $teacher->teacher_id,
        );

        return response()->json([
            'message' => 'Password reset successfully. You can now log in with your new password.',
        ], 200);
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
            'profile_picture'       => $teacher->profile_picture
                ? '/storage/' . ltrim($teacher->profile_picture, '/')
                : null,
            'status'                => $teacher->status,
            'activated_at'          => $teacher->activated_at,
        ];
    }
}