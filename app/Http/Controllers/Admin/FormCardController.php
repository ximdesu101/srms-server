<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\DocumentSubmission;
use App\Models\Admin\FormCard;
use App\Models\Admin\SchoolFormTemplate;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FormCardController extends Controller
{
    /**
     * GET /admin/form-cards?category=school_forms|admin_forms
     * List all dynamic form cards, optionally filtered by category.
     */
    public function index(Request $request): JsonResponse
    {
        $query = FormCard::query()->orderBy('id');

        if ($request->filled('category')) {
            $category = $request->input('category');
            if (!in_array($category, FormCard::CATEGORIES, true)) {
                return response()->json(['message' => 'Invalid category.'], 422);
            }
            $query->where('category', $category);
        }

        return response()->json([
            'form_cards' => $query->get(),
        ]);
    }

    /**
     * POST /admin/form-cards
     * Create a new form card. Admin only.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code'        => ['required', 'string', 'max:30', 'unique:form_cards,code', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'name'        => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon_name'   => ['nullable', 'string', 'max:80'],
            'category'    => ['required', 'string', 'in:' . implode(',', FormCard::CATEGORIES)],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        // Ensure the code doesn't collide with reserved static codes used in
        // SchoolFormTemplateController. Codes must be uppercase-normalised here.
        $upperCode = strtoupper($request->input('code'));

        $formCard = FormCard::create([
            'code'        => $upperCode,
            'name'        => $request->input('name'),
            'description' => $request->input('description'),
            'icon_name'   => $request->input('icon_name'),
            'category'    => $request->input('category'),
        ]);

        $categoryLabel = $formCard->category === FormCard::CATEGORY_SCHOOL_FORMS
            ? 'School Forms'
            : 'Administrative Forms';

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_FORM_CARD_CREATED,
            category: AuditLog::CAT_SCHOOL_FORMS,
            description: 'Admin created a new form card "' . $formCard->name . '" (' . $formCard->code . ') under ' . $categoryLabel . '.',
            subject: $formCard,
            subjectLabel: $formCard->code,
        );

        return response()->json([
            'message'   => 'Form card created successfully.',
            'form_card' => $formCard,
        ], 201);
    }

    /**
     * PUT /admin/form-cards/{id}
     * Update an existing form card. Admin only.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $formCard = FormCard::find($id);

        if (!$formCard) {
            return response()->json(['message' => 'Form card not found.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'code'        => ['sometimes', 'required', 'string', 'max:30', 'unique:form_cards,code,' . $id, 'regex:/^[A-Za-z0-9_\-]+$/'],
            'name'        => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon_name'   => ['nullable', 'string', 'max:80'],
            'category'    => ['sometimes', 'required', 'string', 'in:' . implode(',', FormCard::CATEGORIES)],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $request->only(['name', 'description', 'icon_name', 'category']);

        if ($request->has('code')) {
            $data['code'] = strtoupper($request->input('code'));
        }

        $formCard->update($data);

        $categoryLabel = $formCard->category === FormCard::CATEGORY_SCHOOL_FORMS
            ? 'School Forms'
            : 'Administrative Forms';

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_FORM_CARD_UPDATED,
            category: AuditLog::CAT_SCHOOL_FORMS,
            description: 'Admin updated form card "' . $formCard->name . '" (' . $formCard->code . ') under ' . $categoryLabel . '.',
            subject: $formCard,
            subjectLabel: $formCard->code,
        );

        return response()->json([
            'message'   => 'Form card updated successfully.',
            'form_card' => $formCard->fresh(),
        ]);
    }

    /**
     * GET /admin/form-cards/{id}/deletion-check
     * Returns whether the card can be safely deleted, along with counts of
     * associated files (approved document submissions) and templates.
     *
     * This is exposed so the frontend can show the correct dialog before
     * actually calling DELETE.  The same logic is re-evaluated inside destroy()
     * so a direct API call also enforces the restriction.
     */
    public function deletionCheck(int $id): JsonResponse
    {
        $formCard = FormCard::find($id);

        if (!$formCard) {
            return response()->json(['message' => 'Form card not found.'], 404);
        }

        [$fileCount, $templateCount] = $this->getAssociatedCounts($formCard->code);

        $canDelete = $fileCount === 0 && $templateCount === 0;

        return response()->json([
            'can_delete'     => $canDelete,
            'file_count'     => $fileCount,
            'template_count' => $templateCount,
        ]);
    }

    /**
     * DELETE /admin/form-cards/{id}
     * Delete a form card.  Admin only.
     *
     * Enforces the restriction: deletion is blocked on the backend when the
     * card still has associated files or templates, preventing bypass via
     * direct API calls.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $formCard = FormCard::find($id);

        if (!$formCard) {
            return response()->json(['message' => 'Form card not found.'], 404);
        }

        [$fileCount, $templateCount] = $this->getAssociatedCounts($formCard->code);

        if ($fileCount > 0 || $templateCount > 0) {
            return response()->json([
                'message'        => 'Cannot delete this card because it still contains associated content.',
                'file_count'     => $fileCount,
                'template_count' => $templateCount,
            ], 409); // 409 Conflict
        }

        $cardCode  = $formCard->code;
        $cardName  = $formCard->name;
        $categoryLabel = $formCard->category === FormCard::CATEGORY_SCHOOL_FORMS
            ? 'School Forms'
            : 'Administrative Forms';

        $formCard->delete();

        AuditLogService::log(
            actor: $request->user('admin'),
            role: AuditLog::ROLE_ADMIN,
            action: AuditLog::ACT_FORM_CARD_DELETED,
            category: AuditLog::CAT_SCHOOL_FORMS,
            description: 'Admin deleted form card "' . $cardName . '" (' . $cardCode . ') from ' . $categoryLabel . '.',
            subjectLabel: $cardCode,
        );

        return response()->json([
            'message' => 'Form card deleted successfully.',
        ]);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Return [file_count, template_count] for a given form code.
     *
     * file_count    = count of approved DocumentSubmission rows associated with
     *                 SubmissionRequests that carry this document_code (case-insensitive).
     * template_count = count of SchoolFormTemplate rows for this form_code (all statuses).
     *
     * @return array{int, int}
     */
    private function getAssociatedCounts(string $code): array
    {
        $lowerCode = strtolower($code);
        $upperCode = strtoupper($code);

        $fileCount = (int) DocumentSubmission::query()
            ->where('document_submissions.status', DocumentSubmission::STATUS_APPROVED)
            ->join('submission_requests', 'document_submissions.submission_request_id', '=', 'submission_requests.id')
            ->whereRaw('LOWER(submission_requests.document_code) = ?', [$lowerCode])
            ->count('document_submissions.id');

        $templateCount = (int) SchoolFormTemplate::query()
            ->where('form_code', $upperCode)
            ->count();

        return [$fileCount, $templateCount];
    }
}
