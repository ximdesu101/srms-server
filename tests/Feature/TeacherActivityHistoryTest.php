<?php

namespace Tests\Feature;

use App\Models\Admin\Teacher;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherActivityHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_view_only_their_document_transaction_history(): void
    {
        $teacher = Teacher::create([
            'teacher_id' => 'T-0001',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'username' => 'juan.cruz',
            'password' => 'Password123!',
            'position' => 'Teacher I',
            'class_advisory' => 'Grade 1 - A',
            'status' => 'Active',
        ]);

        $otherTeacher = Teacher::create([
            'teacher_id' => 'T-0002',
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'username' => 'maria.santos',
            'password' => 'Password123!',
            'position' => 'Teacher I',
            'class_advisory' => 'Grade 2 - A',
            'status' => 'Active',
        ]);

        // Should appear: teacher's own document transaction
        AuditLog::create([
            'actor_type' => Teacher::class,
            'actor_id' => $teacher->id,
            'actor_name' => 'Juan Dela Cruz',
            'actor_role' => AuditLog::ROLE_TEACHER,
            'action' => AuditLog::ACT_DOC_REQ_CREATED,
            'category' => AuditLog::CAT_DOC_REQUESTS,
            'description' => 'Teacher "juan.cruz" created a document request.',
            'subject_label' => 'DR-2026-001',
            'status' => AuditLog::STATUS_SUCCESS,
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);

        // Should appear: teacher's own submission transaction
        AuditLog::create([
            'actor_type' => Teacher::class,
            'actor_id' => $teacher->id,
            'actor_name' => 'Juan Dela Cruz',
            'actor_role' => AuditLog::ROLE_TEACHER,
            'action' => AuditLog::ACT_SUBMISSION_REQ_SUBMITTED,
            'category' => AuditLog::CAT_SUBMISSIONS,
            'description' => 'Teacher "juan.cruz" submitted a document.',
            'subject_label' => 'SUB-2026-001',
            'status' => AuditLog::STATUS_SUCCESS,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Should NOT appear: auth activity (excluded)
        AuditLog::create([
            'actor_type' => Teacher::class,
            'actor_id' => $teacher->id,
            'actor_name' => 'Juan Dela Cruz',
            'actor_role' => AuditLog::ROLE_TEACHER,
            'action' => AuditLog::ACT_TEACHER_LOGIN,
            'category' => AuditLog::CAT_AUTH,
            'description' => 'Teacher logged in.',
            'subject_label' => 'juan.cruz',
            'status' => AuditLog::STATUS_SUCCESS,
        ]);

        // Should NOT appear: another teacher's transaction
        AuditLog::create([
            'actor_type' => Teacher::class,
            'actor_id' => $otherTeacher->id,
            'actor_name' => 'Maria Santos',
            'actor_role' => AuditLog::ROLE_TEACHER,
            'action' => AuditLog::ACT_DOC_REQ_CREATED,
            'category' => AuditLog::CAT_DOC_REQUESTS,
            'description' => 'Other teacher request.',
            'subject_label' => 'DR-2026-999',
            'status' => AuditLog::STATUS_SUCCESS,
        ]);

        $response = $this->actingAs($teacher, 'teacher')
            ->getJson('/api/teacher/activity-history');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');

        $labels = collect($response->json('data'))->pluck('subject_label')->all();
        $this->assertContains('DR-2026-001', $labels);
        $this->assertContains('SUB-2026-001', $labels);
        $this->assertNotContains('DR-2026-999', $labels);

        $actions = collect($response->json('data'))->pluck('action')->all();
        $this->assertNotContains(AuditLog::ACT_TEACHER_LOGIN, $actions);
    }

    public function test_teacher_activity_history_can_filter_by_category(): void
    {
        $teacher = Teacher::create([
            'teacher_id' => 'T-0003',
            'first_name' => 'Pedro',
            'last_name' => 'Reyes',
            'username' => 'pedro.reyes',
            'password' => 'Password123!',
            'position' => 'Teacher I',
            'class_advisory' => 'Grade 3 - A',
            'status' => 'Active',
        ]);

        AuditLog::create([
            'actor_type' => Teacher::class,
            'actor_id' => $teacher->id,
            'actor_name' => 'Pedro Reyes',
            'actor_role' => AuditLog::ROLE_TEACHER,
            'action' => AuditLog::ACT_DOC_REQ_CREATED,
            'category' => AuditLog::CAT_DOC_REQUESTS,
            'description' => 'Doc request created.',
            'subject_label' => 'DR-2026-010',
            'status' => AuditLog::STATUS_SUCCESS,
        ]);

        AuditLog::create([
            'actor_type' => Teacher::class,
            'actor_id' => $teacher->id,
            'actor_name' => 'Pedro Reyes',
            'actor_role' => AuditLog::ROLE_TEACHER,
            'action' => AuditLog::ACT_SUBMISSION_REQ_SUBMITTED,
            'category' => AuditLog::CAT_SUBMISSIONS,
            'description' => 'Submission submitted.',
            'subject_label' => 'SUB-2026-010',
            'status' => AuditLog::STATUS_SUCCESS,
        ]);

        $response = $this->actingAs($teacher, 'teacher')
            ->getJson('/api/teacher/activity-history?category=Document%20Requests');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.category', AuditLog::CAT_DOC_REQUESTS);
    }
}
