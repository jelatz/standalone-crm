<?php

namespace App\Modules\Crm\LeadForms\Data;

class NormalizedFormSubmissionData
{
    /**
     * @param  array<string, mixed>  $custom_fields
     * @param  list<array{label: string, value: string}>  $extra_answers
     * @param  array<string, mixed>  $raw_payload
     */
    public function __construct(
        public ?string $first_name = null,
        public ?string $last_name = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $job_title = null,
        public ?string $company_name = null,
        public ?string $website = null,
        public ?int $estimated_value_cents = null,
        public string $currency = 'USD',
        public ?string $message = null,
        public array $custom_fields = [],
        public array $extra_answers = [],
        public ?string $external_event_id = null,
        public array $raw_payload = [],
        public bool $is_spam = false,
    ) {}
}
