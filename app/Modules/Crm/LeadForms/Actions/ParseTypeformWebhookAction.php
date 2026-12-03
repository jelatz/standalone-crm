<?php

namespace App\Modules\Crm\LeadForms\Actions;

use App\Modules\Crm\LeadForms\Data\NormalizedFormSubmissionData;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\LeadForms\Support\LeadFormFieldHelper;
use Illuminate\Validation\ValidationException;

class ParseTypeformWebhookAction
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function execute(LeadForm $form, array $payload): NormalizedFormSubmissionData
    {
        $formResponse = $payload['form_response'] ?? null;
        if (! is_array($formResponse)) {
            throw ValidationException::withMessages([
                'form_response' => ['Typeform payload must include form_response.'],
            ]);
        }

        $eventId = isset($payload['event_id']) && is_string($payload['event_id']) && trim($payload['event_id']) !== ''
            ? trim($payload['event_id'])
            : (isset($formResponse['token']) && is_string($formResponse['token']) && trim($formResponse['token']) !== ''
                ? trim($formResponse['token'])
                : null);

        $definitionTitles = $this->extractFieldTitles($formResponse['definition'] ?? null);
        $mapping = is_array($form->typeform_field_mapping) ? $form->typeform_field_mapping : [];

        $dto = new NormalizedFormSubmissionData(
            external_event_id: $eventId,
            raw_payload: $payload,
        );

        $answers = is_array($formResponse['answers'] ?? null) ? $formResponse['answers'] : [];
        foreach ($answers as $answer) {
            if (! is_array($answer)) {
                continue;
            }

            $field = is_array($answer['field'] ?? null) ? $answer['field'] : [];
            $fieldRef = isset($field['ref']) && is_string($field['ref']) ? trim($field['ref']) : '';
            $fieldId = isset($field['id']) && is_string($field['id']) ? trim($field['id']) : '';

            $value = $this->extractAnswerValue($answer);
            if ($value === null) {
                continue;
            }

            $targetKey = $this->resolveTargetKey($mapping, $fieldRef, $fieldId);
            $label = $definitionTitles[$fieldId]
                ?? $definitionTitles[$fieldRef]
                ?? ($fieldRef !== '' ? $fieldRef : ($fieldId !== '' ? $fieldId : 'Typeform Answer'));

            if ($targetKey !== null) {
                LeadFormFieldHelper::applyMappedValue($dto, $targetKey, $value, $label);
            } else {
                LeadFormFieldHelper::applyMappedValue($dto, '__extra__', $value, $label);
            }
        }

        $hidden = is_array($formResponse['hidden'] ?? null) ? $formResponse['hidden'] : [];
        foreach ($hidden as $hiddenKey => $hiddenValue) {
            if (! is_string($hiddenKey) || $hiddenValue === null || $hiddenValue === '') {
                continue;
            }

            $targetKey = $mapping[$hiddenKey] ?? null;
            if ($targetKey !== null) {
                LeadFormFieldHelper::applyMappedValue($dto, $targetKey, $hiddenValue, $hiddenKey);
            } else {
                LeadFormFieldHelper::applyMappedValue($dto, '__extra__', $hiddenValue, "Hidden: {$hiddenKey}");
            }
        }

        return $dto;
    }

    /**
     * @param  array<string, string>  $mapping
     */
    protected function resolveTargetKey(array $mapping, string $fieldRef, string $fieldId): ?string
    {
        if ($fieldRef !== '' && isset($mapping[$fieldRef])) {
            return $mapping[$fieldRef];
        }

        if ($fieldId !== '' && isset($mapping[$fieldId])) {
            return $mapping[$fieldId];
        }

        $defaultDirect = [
            'first_name',
            'last_name',
            'full_name',
            'email',
            'phone',
            'company_name',
            'job_title',
            'website',
            'estimated_value',
            'currency',
            'message',
        ];

        if ($fieldRef !== '' && in_array($fieldRef, $defaultDirect, true)) {
            return $fieldRef;
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    protected function extractFieldTitles(mixed $definition): array
    {
        if (! is_array($definition) || ! is_array($definition['fields'] ?? null)) {
            return [];
        }

        $titles = [];
        foreach ($definition['fields'] as $fieldDef) {
            if (! is_array($fieldDef)) {
                continue;
            }

            $title = isset($fieldDef['title']) && is_string($fieldDef['title']) ? trim($fieldDef['title']) : '';
            if ($title === '') {
                continue;
            }

            if (isset($fieldDef['id']) && is_string($fieldDef['id']) && trim($fieldDef['id']) !== '') {
                $titles[trim($fieldDef['id'])] = $title;
            }
            if (isset($fieldDef['ref']) && is_string($fieldDef['ref']) && trim($fieldDef['ref']) !== '') {
                $titles[trim($fieldDef['ref'])] = $title;
            }
        }

        return $titles;
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    protected function extractAnswerValue(array $answer): mixed
    {
        $type = isset($answer['type']) && is_string($answer['type']) ? $answer['type'] : '';

        return match ($type) {
            'text', 'email', 'phone_number', 'url', 'date' => $answer[$type] ?? null,
            'number' => $answer['number'] ?? null,
            'boolean' => $answer['boolean'] ?? null,
            'choice' => is_array($answer['choice'] ?? null)
                ? ($answer['choice']['label'] ?? $answer['choice']['other'] ?? null)
                : null,
            'choices' => is_array($answer['choices'] ?? null)
                ? array_values(array_filter(array_merge(
                    is_array($answer['choices']['labels'] ?? null) ? $answer['choices']['labels'] : [],
                    isset($answer['choices']['other']) && is_string($answer['choices']['other']) ? [$answer['choices']['other']] : [],
                ), static fn (mixed $v): bool => is_string($v) && trim($v) !== ''))
                : null,
            'file_url' => $answer['file_url'] ?? null,
            default => $answer[$type] ?? null,
        };
    }
}
