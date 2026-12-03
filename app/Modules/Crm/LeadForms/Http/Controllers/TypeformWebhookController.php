<?php

namespace App\Modules\Crm\LeadForms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\LeadForms\Actions\IngestFormLeadAction;
use App\Modules\Crm\LeadForms\Actions\ParseTypeformWebhookAction;
use App\Modules\Crm\LeadForms\Actions\VerifyTypeformSignatureAction;
use App\Modules\Crm\LeadForms\Enums\LeadFormChannelEnum;
use App\Modules\Crm\LeadForms\Enums\LeadFormSubmissionStatusEnum;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\LeadForms\Models\LeadFormSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TypeformWebhookController extends Controller
{
    public function handle(
        string $slug,
        Request $request,
        VerifyTypeformSignatureAction $verifySignature,
        ParseTypeformWebhookAction $parser,
        IngestFormLeadAction $ingestor,
    ): JsonResponse {
        $form = LeadForm::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        if (! $form->supportsTypeform()) {
            abort(404);
        }

        $rawBody = (string) $request->getContent();
        $signature = $request->header('Typeform-Signature');

        if (! $verifySignature->execute($rawBody, is_string($signature) ? $signature : null, $form->webhook_secret)) {
            return response()->json(['message' => 'Invalid Typeform signature.'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid JSON payload.'], 422);
        }

        try {
            $normalized = $parser->execute($form, $payload);
            $ingestor->execute(
                form: $form,
                channel: LeadFormChannelEnum::TypeformWebhook,
                submission: $normalized,
                ipAddress: $request->ip(),
            );
        } catch (ValidationException $e) {
            LeadFormSubmission::query()->create([
                'lead_form_id' => $form->id,
                'channel' => LeadFormChannelEnum::TypeformWebhook,
                'external_event_id' => isset($payload['event_id']) && is_string($payload['event_id']) ? $payload['event_id'] : null,
                'status' => LeadFormSubmissionStatusEnum::Failed,
                'raw_payload' => $payload,
                'error_message' => mb_substr($e->getMessage(), 0, 500),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            throw $e;
        }

        return response()->json(['ok' => true], 200);
    }
}
