<?php

namespace App\Modules\Crm\LeadForms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\LeadForms\Actions\IngestFormLeadAction;
use App\Modules\Crm\LeadForms\Actions\ParseCustomFormSubmissionAction;
use App\Modules\Crm\LeadForms\Data\PublicLeadFormData;
use App\Modules\Crm\LeadForms\Enums\LeadFormChannelEnum;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicLeadFormController extends Controller
{
    public function show(string $slug): Response
    {
        $form = $this->findActiveCustomForm($slug);

        return Inertia::render('crm/pages/PublicLeadFormPage', [
            'form' => PublicLeadFormData::fromModel($form),
        ]);
    }

    public function submitHosted(
        string $slug,
        Request $request,
        ParseCustomFormSubmissionAction $parser,
        IngestFormLeadAction $ingestor,
    ): JsonResponse {
        $form = $this->findActiveCustomForm($slug);

        $normalized = $parser->execute($form, $request->all());
        $ingestor->execute(
            form: $form,
            channel: LeadFormChannelEnum::HostedForm,
            submission: $normalized,
            ipAddress: $request->ip(),
        );

        return response()->json([
            'ok' => true,
            'message' => $form->success_message,
        ], 200);
    }

    public function preflightPublicApi(string $slug, Request $request): JsonResponse
    {
        $form = $this->findActiveCustomForm($slug);
        $cors = $this->resolveCorsOrigin($form, $request);

        if (! $cors['allowed']) {
            return response()->json(['message' => 'Origin not allowed.'], 403);
        }

        $response = response()->json([], 204);

        return $this->withCorsHeaders($response, $cors['header_origin']);
    }

    public function submitPublicApi(
        string $slug,
        Request $request,
        ParseCustomFormSubmissionAction $parser,
        IngestFormLeadAction $ingestor,
    ): JsonResponse {
        $form = $this->findActiveCustomForm($slug);
        $cors = $this->resolveCorsOrigin($form, $request);

        if (! $cors['allowed']) {
            return response()->json(['message' => 'Origin not allowed.'], 403);
        }

        $normalized = $parser->execute($form, $request->all());
        $ingestor->execute(
            form: $form,
            channel: LeadFormChannelEnum::PublicApi,
            submission: $normalized,
            ipAddress: $request->ip(),
        );

        $response = response()->json([
            'ok' => true,
            'message' => $form->success_message,
        ], 200);

        return $this->withCorsHeaders($response, $cors['header_origin']);
    }

    protected function findActiveCustomForm(string $slug): LeadForm
    {
        $form = LeadForm::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        if (! $form->supportsCustomForm()) {
            abort(404);
        }

        return $form;
    }

    /**
     * @return array{allowed: bool, header_origin: ?string}
     */
    protected function resolveCorsOrigin(LeadForm $form, Request $request): array
    {
        $requestOrigin = rtrim(trim((string) $request->header('Origin', '')), '/');
        $allowedOrigins = is_array($form->allowed_origins)
            ? array_values(array_filter(array_map('strval', $form->allowed_origins), static fn (string $v): bool => $v !== ''))
            : [];

        if ($requestOrigin === '') {
            return [
                'allowed' => true,
                'header_origin' => in_array('*', $allowedOrigins, true) ? '*' : null,
            ];
        }

        if ($allowedOrigins === [] || in_array('*', $allowedOrigins, true)) {
            return [
                'allowed' => true,
                'header_origin' => $requestOrigin,
            ];
        }

        foreach ($allowedOrigins as $origin) {
            if (strcasecmp(rtrim($origin, '/'), $requestOrigin) === 0) {
                return [
                    'allowed' => true,
                    'header_origin' => $requestOrigin,
                ];
            }
        }

        return ['allowed' => false, 'header_origin' => null];
    }

    protected function withCorsHeaders(JsonResponse $response, ?string $headerOrigin): JsonResponse
    {
        if ($headerOrigin !== null) {
            $response->headers->set('Access-Control-Allow-Origin', $headerOrigin);
            $response->headers->set('Vary', 'Origin');
        }

        $response->headers->set('Access-Control-Allow-Methods', 'POST, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Accept');

        return $response;
    }
}
