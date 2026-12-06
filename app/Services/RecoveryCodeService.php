<?php

namespace App\Services;

use App\Models\Admin\StaffPasswordResetCode;
use App\Models\Admin\TeacherPasswordResetCode;
use Illuminate\Support\Facades\DB;

class RecoveryCodeService
{
    private const CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no ambiguous 0/O/1/I
    private const COUNT = 10;

    /**
     * Generate a fresh set of recovery codes for a teacher.
     * Invalidates any previously unused codes. Returns plaintext codes (show once).
     *
     * @return string[]
     */
    public function generateForTeacher(int $teacherId, int $count = self::COUNT): array
    {
        return DB::transaction(function () use ($teacherId, $count) {
            TeacherPasswordResetCode::where('teacher_id', $teacherId)
                ->where('status', 'unused')
                ->update(['status' => 'invalidated']);

            [$plainCodes, $rows] = $this->makeRows($count, 'teacher_id', $teacherId);

            // Batch insert (single query)
            TeacherPasswordResetCode::insert($rows);

            return $plainCodes;
        });
    }

    /**
     * Generate a fresh set of recovery codes for a staff member.
     *
     * @return string[]
     */
    public function generateForStaff(int $staffId, int $count = self::COUNT): array
    {
        return DB::transaction(function () use ($staffId, $count) {
            StaffPasswordResetCode::where('staff_id', $staffId)
                ->where('status', 'unused')
                ->update(['status' => 'invalidated']);

            [$plainCodes, $rows] = $this->makeRows($count, 'staff_id', $staffId);

            StaffPasswordResetCode::insert($rows);

            return $plainCodes;
        });
    }

    /**
     * Verify and consume a teacher recovery code. Returns true if consumed.
     */
    public function consumeForTeacher(int $teacherId, string $plainCode): bool
    {
        $hash = hash('sha256', $this->normalize($plainCode));

        $updated = TeacherPasswordResetCode::where('teacher_id', $teacherId)
            ->where('code_hash', $hash)
            ->where('status', 'unused')
            ->update([
                'status' => 'used',
                'used_at' => now(),
            ]);

        return $updated > 0;
    }

    /**
     * Verify and consume a staff recovery code. Returns true if consumed.
     */
    public function consumeForStaff(int $staffId, string $plainCode): bool
    {
        $hash = hash('sha256', $this->normalize($plainCode));

        $updated = StaffPasswordResetCode::where('staff_id', $staffId)
            ->where('code_hash', $hash)
            ->where('status', 'unused')
            ->update([
                'status' => 'used',
                'used_at' => now(),
            ]);

        return $updated > 0;
    }

    /**
     * @return array{0: string[], 1: array<int, array<string, mixed>>}
     */
    private function makeRows(int $count, string $ownerKey, int $ownerId): array
    {
        $plainCodes = [];
        $hashes = [];
        $rows = [];
        $now = now();

        // Guarantee uniqueness within the batch
        while (count($plainCodes) < $count) {
            $code = $this->randomCode();
            $hash = hash('sha256', $code);
            if (isset($hashes[$hash])) {
                continue;
            }
            $hashes[$hash] = true;
            $plainCodes[] = $code;
            $rows[] = [
                $ownerKey => $ownerId,
                'code_hash' => $hash,
                'status' => 'unused',
                'used_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return [$plainCodes, $rows];
    }

    private function randomCode(): string
    {
        $part = function (): string {
            $out = '';
            $max = strlen(self::CHARS) - 1;
            for ($i = 0; $i < 4; $i++) {
                $out .= self::CHARS[random_int(0, $max)];
            }
            return $out;
        };

        return $part() . '-' . $part() . '-' . $part();
    }

    private function normalize(string $code): string
    {
        // Accept codes pasted with spaces/lowercase/different dashes
        $code = strtoupper(trim($code));
        $code = preg_replace('/[^A-Z0-9]/', '', $code) ?? $code;
        // Reformat to XXXX-XXXX-XXXX for consistent hashing
        if (strlen($code) === 12) {
            return substr($code, 0, 4) . '-' . substr($code, 4, 4) . '-' . substr($code, 8, 4);
        }

        // Fallback: hash the normalized alphanumerics as-is (won't match, but safe)
        return strtoupper(trim($code));
    }
}
