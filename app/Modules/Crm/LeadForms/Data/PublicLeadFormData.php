<?php

namespace App\Modules\Crm\LeadForms\Data;

use App\Modules\Crm\LeadForms\Models\LeadForm;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class PublicLeadFormData extends Data
{
    /**
     * @param  list<LeadFormFieldData>  $field_schema
     */
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $description,
        public string $success_message,
        public array $field_schema,
    ) {}

    public static function fromModel(LeadForm $form): self
    {
        $fields = array_map(
            static fn (array $item): LeadFormFieldData => LeadFormFieldData::fromArray($item),
            array_values(array_filter(is_array($form->field_schema) ? $form->field_schema : [], 'is_array')),
        );

        return new self(
            slug: $form->slug,
            name: $form->name,
            description: $form->description,
            success_message: $form->success_message,
            field_schema: $fields,
        );
    }
}
