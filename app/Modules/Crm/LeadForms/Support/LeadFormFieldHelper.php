<?php

namespace App\Modules\Crm\LeadForms\Support;

use App\Modules\Crm\LeadForms\Data\NormalizedFormSubmissionData;

final class LeadFormFieldHelper
{
    /**
     * @var list<string>
     */
    public const array CORE_TARGET_KEYS = [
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

    /**
     * @return list<array<string, mixed>>
     */
    public static function defaultFieldSchema(): array
    {
        return [
            [
                'key' => 'first_name',
                'label' => 'First name',
                'type' => 'text',
                'required' => true,
                'placeholder' => 'Alex',
                'options' => null,
            ],
            [
                'key' => 'last_name',
                'label' => 'Last name',
                'type' => 'text',
                'required' => true,
                'placeholder' => 'Rivera',
                'options' => null,
            ],
            [
                'key' => 'email',
                'label' => 'Work email',
                'type' => 'email',
                'required' => true,
                'placeholder' => 'alex@northwind.internal',
                'options' => null,
            ],
            [
                'key' => 'company_name',
                'label' => 'Company name',
                'type' => 'text',
                'required' => true,
                'placeholder' => 'Northwind Logistics',
                'options' => null,
            ],
            [
                'key' => 'job_title',
                'label' => 'Job title',
                'type' => 'text',
                'required' => false,
                'placeholder' => 'VP Operations',
                'options' => null,
            ],
            [
                'key' => 'phone',
                'label' => 'Phone',
                'type' => 'tel',
                'required' => false,
                'placeholder' => '+1 415 555 0199',
                'options' => null,
            ],
            [
                'key' => 'message',
                'label' => 'How can we help?',
                'type' => 'textarea',
                'required' => false,
                'placeholder' => 'Share timeline, team size, or project requirements.',
                'options' => null,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function defaultTypeformMapping(): array
    {
        return [
            'first_name' => 'first_name',
            'last_name' => 'last_name',
            'email' => 'email',
            'company_name' => 'company_name',
            'job_title' => 'job_title',
            'phone' => 'phone',
            'message' => 'message',
        ];
    }

    /**
     * @return array{first_name: ?string, last_name: ?string}
     */
    public static function splitFullName(string $rawName): array
    {
        $normalized = trim((string) preg_replace('/\s+/', ' ', $rawName));
        if ($normalized === '') {
            return ['first_name' => null, 'last_name' => null];
        }

        $parts = explode(' ', $normalized, 2);
        $first = trim($parts[0]);
        $last = isset($parts[1]) ? trim($parts[1]) : null;

        return [
            'first_name' => $first !== '' ? mb_substr($first, 0, 100) : null,
            'last_name' => $last !== null && $last !== '' ? mb_substr($last, 0, 100) : null,
        ];
    }

    public static function parseEstimatedValueCents(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_int($raw)) {
            return $raw >= 0 ? $raw * 100 : null;
        }

        if (is_float($raw)) {
            return $raw >= 0 ? (int) round($raw * 100) : null;
        }

        $cleaned = preg_replace('/[^0-9.\-]/', '', (string) $raw);
        if (! is_string($cleaned) || $cleaned === '' || ! is_numeric($cleaned)) {
            return null;
        }

        $numeric = (float) $cleaned;

        return $numeric >= 0 ? (int) round($numeric * 100) : null;
    }

    public static function applyMappedValue(
        NormalizedFormSubmissionData $dto,
        string $targetKey,
        mixed $value,
        ?string $extraLabel = null,
    ): void {
        if ($value === null) {
            return;
        }

        if (str_starts_with($targetKey, 'custom_fields.')) {
            $cfKey = substr($targetKey, strlen('custom_fields.'));
            if ($cfKey !== '') {
                $dto->custom_fields[$cfKey] = $value;
            }

            return;
        }

        if (is_array($value)) {
            $stringValue = implode(', ', array_filter(array_map('strval', $value), static fn (string $v): bool => $v !== ''));
        } elseif (is_bool($value)) {
            $stringValue = $value ? 'Yes' : 'No';
        } else {
            $stringValue = trim((string) $value);
        }

        if ($stringValue === '') {
            return;
        }

        match ($targetKey) {
            'first_name' => $dto->first_name = mb_substr($stringValue, 0, 100),
            'last_name' => $dto->last_name = mb_substr($stringValue, 0, 100),
            'full_name' => (static function () use ($dto, $stringValue): void {
                $parts = self::splitFullName($stringValue);
                if ($dto->first_name === null && $parts['first_name'] !== null) {
                    $dto->first_name = $parts['first_name'];
                }
                if ($dto->last_name === null && $parts['last_name'] !== null) {
                    $dto->last_name = $parts['last_name'];
                }
            })(),
            'email' => $dto->email = mb_strtolower($stringValue),
            'phone' => $dto->phone = mb_substr($stringValue, 0, 40),
            'job_title' => $dto->job_title = mb_substr($stringValue, 0, 120),
            'company_name' => $dto->company_name = mb_substr($stringValue, 0, 200),
            'website' => $dto->website = mb_substr($stringValue, 0, 255),
            'estimated_value' => $dto->estimated_value_cents = self::parseEstimatedValueCents($value),
            'currency' => $dto->currency = strtoupper(mb_substr($stringValue, 0, 3)),
            'message' => $dto->message = $dto->message !== null
                ? $dto->message."\n\n".$stringValue
                : $stringValue,
            default => $dto->extra_answers[] = [
                'label' => $extraLabel ?? $targetKey,
                'value' => $stringValue,
            ],
        };
    }
}
