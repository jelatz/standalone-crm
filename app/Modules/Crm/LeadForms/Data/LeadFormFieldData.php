<?php

namespace App\Modules\Crm\LeadForms\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class LeadFormFieldData extends Data
{
    /**
     * @param  list<string>|null  $options
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $type = 'text',
        public bool $required = false,
        public ?string $placeholder = null,
        public ?array $options = null,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $options = null;
        if (is_array($raw['options'] ?? null)) {
            $options = array_values(array_filter(
                array_map(static fn (mixed $item): string => trim((string) $item), $raw['options']),
                static fn (string $item): bool => $item !== '',
            ));
        }

        return new self(
            key: trim((string) ($raw['key'] ?? '')),
            label: trim((string) ($raw['label'] ?? '')),
            type: trim((string) ($raw['type'] ?? 'text')) ?: 'text',
            required: (bool) ($raw['required'] ?? false),
            placeholder: isset($raw['placeholder']) && trim((string) $raw['placeholder']) !== ''
                ? trim((string) $raw['placeholder'])
                : null,
            options: $options,
        );
    }
}
