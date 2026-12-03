<?php

namespace App\Modules\Crm\LeadForms\Actions;

use App\Modules\Crm\LeadForms\Data\LeadFormFieldData;
use App\Modules\Crm\LeadForms\Data\NormalizedFormSubmissionData;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\LeadForms\Support\LeadFormFieldHelper;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ParseCustomFormSubmissionAction
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function execute(LeadForm $form, array $input): NormalizedFormSubmissionData
    {
        $honeypot = $input['_hp_website'] ?? null;
        if (is_string($honeypot) && trim($honeypot) !== '') {
            return new NormalizedFormSubmissionData(
                raw_payload: $input,
                is_spam: true,
            );
        }

        $schema = is_array($form->field_schema) && $form->field_schema !== []
            ? $form->field_schema
            : LeadFormFieldHelper::defaultFieldSchema();

        $fields = array_map(
            static fn (array $item): LeadFormFieldData => LeadFormFieldData::fromArray($item),
            array_values(array_filter($schema, 'is_array')),
        );

        $flatInput = $this->flattenInput($input);
        $rules = [];
        $attributes = [];

        foreach ($fields as $field) {
            $inputKey = $this->toInputKey($field->key);
            $attributes[$inputKey] = $field->label;
            $rules[$inputKey] = $this->rulesForField($field);
        }

        $validator = Validator::make($flatInput, $rules, [], $attributes);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $dto = new NormalizedFormSubmissionData(
            raw_payload: $input,
        );

        foreach ($fields as $field) {
            $inputKey = $this->toInputKey($field->key);
            if (! array_key_exists($inputKey, $validated)) {
                continue;
            }

            LeadFormFieldHelper::applyMappedValue(
                $dto,
                $field->key,
                $validated[$inputKey],
                $field->label,
            );
        }

        return $dto;
    }

    /**
     * Flatten nested `custom_fields[key]` submissions alongside dotted/underscored keys.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function flattenInput(array $input): array
    {
        $flat = [];
        foreach ($input as $key => $value) {
            if ($key === '_hp_website') {
                continue;
            }

            if ($key === 'custom_fields' && is_array($value)) {
                foreach ($value as $cfKey => $cfVal) {
                    $flat['custom_fields__'.$cfKey] = $cfVal;
                }

                continue;
            }

            $flat[str_replace('.', '__', (string) $key)] = $value;
        }

        return $flat;
    }

    protected function toInputKey(string $fieldKey): string
    {
        return str_replace('.', '__', $fieldKey);
    }

    /**
     * @return list<mixed>
     */
    protected function rulesForField(LeadFormFieldData $field): array
    {
        $rules = [$field->required ? 'required' : 'nullable'];

        if ($field->type === 'email') {
            $rules[] = 'email:filter';
            $rules[] = 'max:255';
        } elseif ($field->type === 'url') {
            $rules[] = 'url';
            $rules[] = 'max:255';
        } elseif ($field->type === 'tel') {
            $rules[] = 'string';
            $rules[] = 'max:40';
        } elseif ($field->type === 'number') {
            $rules[] = 'numeric';
        } elseif ($field->type === 'date') {
            $rules[] = 'date';
        } elseif ($field->type === 'boolean') {
            $rules[] = 'boolean';
        } elseif ($field->type === 'select') {
            $rules[] = 'string';
            if ($field->options !== null && $field->options !== []) {
                $rules[] = Rule::in($field->options);
            }
        } elseif ($field->type === 'multi_select') {
            $rules[] = 'array';
            if ($field->options !== null && $field->options !== []) {
                $rules[] = Rule::in($field->options);
            }
        } elseif ($field->type === 'textarea') {
            $rules[] = 'string';
            $rules[] = 'max:5000';
        } else {
            $rules[] = 'string';
            $rules[] = 'max:255';
        }

        return $rules;
    }
}
