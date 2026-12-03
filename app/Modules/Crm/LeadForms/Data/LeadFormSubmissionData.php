<?php

namespace App\Modules\Crm\LeadForms\Data;

use App\Modules\Crm\LeadForms\Enums\LeadFormChannelEnum;
use App\Modules\Crm\LeadForms\Enums\LeadFormSubmissionStatusEnum;
use App\Modules\Crm\LeadForms\Models\LeadFormSubmission;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class LeadFormSubmissionData extends Data
{
    public function __construct(
        public string $id,
        public string $lead_form_id,
        public LeadFormChannelEnum $channel,
        public ?string $external_event_id,
        public LeadFormSubmissionStatusEnum $status,
        public ?string $matched_entity_type,
        public ?string $matched_entity_id,
        public ?string $created_lead_id,
        public ?string $created_note_id,
        public ?string $submitted_email,
        public ?string $submitted_name,
        public ?string $error_message,
        public string $created_at,
    ) {}

    public static function fromModel(LeadFormSubmission $submission): self
    {
        return new self(
            id: (string) $submission->id,
            lead_form_id: (string) $submission->lead_form_id,
            channel: $submission->channel,
            external_event_id: $submission->external_event_id,
            status: $submission->status,
            matched_entity_type: $submission->matched_entity_type,
            matched_entity_id: $submission->matched_entity_id !== null ? (string) $submission->matched_entity_id : null,
            created_lead_id: $submission->created_lead_id !== null ? (string) $submission->created_lead_id : null,
            created_note_id: $submission->created_note_id !== null ? (string) $submission->created_note_id : null,
            submitted_email: $submission->submitted_email,
            submitted_name: $submission->submitted_name,
            error_message: $submission->error_message,
            created_at: $submission->created_at?->toIso8601String() ?? now()->toIso8601String(),
        );
    }
}
