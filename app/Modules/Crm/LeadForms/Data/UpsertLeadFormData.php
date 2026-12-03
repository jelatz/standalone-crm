<?php

namespace App\Modules\Crm\LeadForms\Data;

use App\Modules\Crm\LeadForms\Enums\LeadFormProviderEnum;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\Leads\Enums\LeadSourceEnum;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;
use Spatie\LaravelData\Support\Validation\ValidationContext;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class UpsertLeadFormData extends Data
{
    /**
     * @param  list<string>|Optional  $allowed_origins
     * @param  list<array<string, mixed>>|Optional  $field_schema
     * @param  array<string, string>|Optional  $typeform_field_mapping
     */
    public function __construct(
        public string|Optional $name = new Optional,
        public string|Optional|null $slug = new Optional,
        public string|Optional|null $description = new Optional,
        public LeadFormProviderEnum|Optional $provider = new Optional,
        public bool|Optional $is_active = new Optional,
        public string|Optional $default_owner_id = new Optional,
        public LeadSourceEnum|Optional $default_source = new Optional,
        public string|Optional|null $success_message = new Optional,
        public array|Optional $allowed_origins = new Optional,
        public array|Optional $field_schema = new Optional,
        public array|Optional $typeform_field_mapping = new Optional,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        $routeModel = request()->route('leadForm');
        $existing = $routeModel instanceof LeadForm ? $routeModel : null;
        $isCreate = $existing === null;

        return [
            'name' => [$isCreate ? 'required' : 'sometimes', 'string', 'min:1', 'max:140'],
            'slug' => [
                'sometimes',
                'nullable',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('lead_forms', 'slug')->ignore($existing?->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'provider' => [$isCreate ? 'required' : 'sometimes', Rule::enum(LeadFormProviderEnum::class)],
            'is_active' => ['sometimes', 'boolean'],
            'default_owner_id' => [$isCreate ? 'required' : 'sometimes', 'uuid', 'exists:users,id'],
            'default_source' => ['sometimes', Rule::enum(LeadSourceEnum::class)],
            'success_message' => ['sometimes', 'nullable', 'string', 'max:280'],
            'allowed_origins' => ['sometimes', 'array', 'max:25'],
            'allowed_origins.*' => ['string', 'max:255'],
            'field_schema' => ['sometimes', 'array', 'max:40'],
            'field_schema.*.key' => ['required', 'string', 'max:100'],
            'field_schema.*.label' => ['required', 'string', 'min:1', 'max:140'],
            'field_schema.*.type' => ['required', 'string', Rule::in([
                'text', 'email', 'tel', 'url', 'textarea', 'number', 'date', 'select', 'multi_select', 'boolean',
            ])],
            'field_schema.*.required' => ['sometimes', 'boolean'],
            'field_schema.*.placeholder' => ['sometimes', 'nullable', 'string', 'max:200'],
            'field_schema.*.options' => ['sometimes', 'nullable', 'array'],
            'field_schema.*.options.*' => ['string', 'max:140'],
            'typeform_field_mapping' => ['sometimes', 'array', 'max:40'],
            'typeform_field_mapping.*' => ['string', 'max:100'],
        ];
    }
}
