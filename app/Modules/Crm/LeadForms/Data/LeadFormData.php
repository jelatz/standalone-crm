<?php

namespace App\Modules\Crm\LeadForms\Data;

use App\Modules\Crm\LeadForms\Enums\LeadFormProviderEnum;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\Leads\Enums\LeadSourceEnum;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class LeadFormData extends Data
{
    /**
     * @param  list<string>  $allowed_origins
     * @param  list<LeadFormFieldData>  $field_schema
     * @param  array<string, string>  $typeform_field_mapping
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $slug,
        public ?string $description,
        public LeadFormProviderEnum $provider,
        public bool $is_active,
        public string $default_owner_id,
        public ?string $default_owner_name,
        public ?string $default_owner_email,
        public LeadSourceEnum $default_source,
        public string $success_message,
        public array $allowed_origins,
        public array $field_schema,
        public array $typeform_field_mapping,
        public bool $has_webhook_secret,
        public ?string $webhook_secret_preview,
        public string $hosted_url,
        public string $public_api_url,
        public string $typeform_webhook_url,
        public int $submission_count,
        public ?string $last_submitted_at,
        public string $created_at,
        public string $updated_at,
        public ?string $revealed_webhook_secret = null,
    ) {}

    public static function fromModel(LeadForm $form, ?string $revealedSecret = null): self
    {
        $owner = $form->relationLoaded('defaultOwner') ? $form->defaultOwner : $form->defaultOwner()->first();

        $fields = array_map(
            static fn (array $item): LeadFormFieldData => LeadFormFieldData::fromArray($item),
            array_values(array_filter(is_array($form->field_schema) ? $form->field_schema : [], 'is_array')),
        );

        $mapping = [];
        if (is_array($form->typeform_field_mapping)) {
            foreach ($form->typeform_field_mapping as $ref => $target) {
                if (is_string($ref) && is_string($target) && trim($ref) !== '' && trim($target) !== '') {
                    $mapping[trim($ref)] = trim($target);
                }
            }
        }

        $origins = array_values(array_filter(
            array_map(static fn (mixed $item): string => trim((string) $item), is_array($form->allowed_origins) ? $form->allowed_origins : []),
            static fn (string $item): bool => $item !== '',
        ));

        return new self(
            id: (string) $form->id,
            name: $form->name,
            slug: $form->slug,
            description: $form->description,
            provider: $form->provider,
            is_active: $form->is_active,
            default_owner_id: (string) $form->default_owner_id,
            default_owner_name: $owner?->name,
            default_owner_email: $owner?->email,
            default_source: $form->default_source,
            success_message: $form->success_message,
            allowed_origins: $origins,
            field_schema: $fields,
            typeform_field_mapping: $mapping,
            has_webhook_secret: is_string($form->webhook_secret) && $form->webhook_secret !== '',
            webhook_secret_preview: $form->maskedWebhookSecret(),
            hosted_url: url('/forms/'.$form->slug),
            public_api_url: url('/api/public/lead-forms/'.$form->slug.'/submit'),
            typeform_webhook_url: url('/api/webhooks/lead-forms/'.$form->slug.'/typeform'),
            submission_count: $form->submission_count,
            last_submitted_at: $form->last_submitted_at?->toIso8601String(),
            created_at: $form->created_at?->toIso8601String() ?? now()->toIso8601String(),
            updated_at: $form->updated_at?->toIso8601String() ?? now()->toIso8601String(),
            revealed_webhook_secret: $revealedSecret,
        );
    }
}
