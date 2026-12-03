<?php

namespace App\Modules\Crm\LeadForms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\LeadForms\Actions\DeleteLeadFormAction;
use App\Modules\Crm\LeadForms\Actions\LoadCrmSettingsPropsAction;
use App\Modules\Crm\LeadForms\Actions\RotateLeadFormSecretAction;
use App\Modules\Crm\LeadForms\Actions\UpsertLeadFormAction;
use App\Modules\Crm\LeadForms\Data\LeadFormData;
use App\Modules\Crm\LeadForms\Data\LeadFormSubmissionData;
use App\Modules\Crm\LeadForms\Data\UpsertLeadFormData;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\LeadForms\Models\LeadFormSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LeadFormSettingsController extends Controller
{
    public function page(
        Request $request,
        LoadCrmSettingsPropsAction $loadSettingsProps,
    ): Response {
        Gate::forUser($request->user())->authorize('viewAny', LeadForm::class);

        return Inertia::render(
            'crm/pages/PipelineSettingsPage',
            $loadSettingsProps->execute($request->user(), 'lead_forms'),
        );
    }

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', LeadForm::class);

        $forms = LeadForm::query()
            ->with('defaultOwner')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(static fn (LeadForm $form): array => LeadFormData::fromModel($form)->toArray())
            ->values()
            ->all();

        return response()->json(['data' => $forms]);
    }

    public function store(
        Request $request,
        UpsertLeadFormAction $upsertLeadForm,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('create', LeadForm::class);

        $data = UpsertLeadFormData::validateAndCreate($request->all());
        $result = $upsertLeadForm->execute($request->user(), $data);

        return response()->json(
            LeadFormData::fromModel($result['form'], $result['revealed_secret'])->toArray(),
            201,
        );
    }

    public function update(
        LeadForm $leadForm,
        Request $request,
        UpsertLeadFormAction $upsertLeadForm,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('update', $leadForm);

        $data = UpsertLeadFormData::validateAndCreate($request->all());
        $result = $upsertLeadForm->execute($request->user(), $data, $leadForm);

        return response()->json(
            LeadFormData::fromModel($result['form'], $result['revealed_secret'])->toArray(),
            200,
        );
    }

    public function destroy(
        LeadForm $leadForm,
        Request $request,
        DeleteLeadFormAction $deleteLeadForm,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('delete', $leadForm);

        $deleteLeadForm->execute($request->user(), $leadForm);

        return response()->json(['deleted' => true]);
    }

    public function rotateSecret(
        LeadForm $leadForm,
        Request $request,
        RotateLeadFormSecretAction $rotateSecret,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('update', $leadForm);

        $result = $rotateSecret->execute($request->user(), $leadForm);

        return response()->json(
            LeadFormData::fromModel($result['form'], $result['revealed_secret'])->toArray(),
            200,
        );
    }

    public function submissions(
        LeadForm $leadForm,
        Request $request,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('view', $leadForm);

        $limit = max(1, min(100, (int) $request->query('limit', 25)));

        $items = $leadForm->submissions()
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(static fn (LeadFormSubmission $submission): array => LeadFormSubmissionData::fromModel($submission)->toArray())
            ->values()
            ->all();

        return response()->json(['data' => $items]);
    }
}
