<?php

namespace App\Modules\Crm\LeadForms\Actions;

use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\Contacts\Models\Contact;
use App\Modules\Crm\LeadForms\Data\NormalizedFormSubmissionData;
use App\Modules\Crm\LeadForms\Enums\LeadFormChannelEnum;
use App\Modules\Crm\LeadForms\Enums\LeadFormSubmissionStatusEnum;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\LeadForms\Models\LeadFormSubmission;
use App\Modules\Crm\LeadForms\Support\LeadFormFieldHelper;
use App\Modules\Crm\Leads\Actions\CreateLeadAction;
use App\Modules\Crm\Leads\Data\UpsertLeadData;
use App\Modules\Crm\Leads\Enums\LeadStatusEnum;
use App\Modules\Crm\Leads\Models\Lead;
use App\Modules\Crm\Notes\Actions\CreateNoteAction;
use App\Modules\Crm\Notes\Data\CreateNoteData;
use App\Modules\Crm\Notes\Data\NoteTargetData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class IngestFormLeadAction
{
    public function __construct(
        protected CreateLeadAction $createLead,
        protected CreateNoteAction $createNote,
    ) {}

    public function execute(
        LeadForm $form,
        LeadFormChannelEnum $channel,
        NormalizedFormSubmissionData $submission,
        ?string $ipAddress = null,
    ): ?LeadFormSubmission {
        if ($submission->is_spam) {
            return null;
        }

        $owner = User::query()->with('roles')->find($form->default_owner_id);
        if ($owner === null || ! ListEligibleLeadFormOwnersAction::isEligibleOwner($owner)) {
            LeadFormSubmission::query()->create([
                'lead_form_id' => $form->id,
                'channel' => $channel,
                'external_event_id' => $submission->external_event_id,
                'status' => LeadFormSubmissionStatusEnum::Failed,
                'submitted_email' => $submission->email,
                'submitted_name' => $this->formatSubmittedName($submission),
                'raw_payload' => $submission->raw_payload,
                'error_message' => 'Configured form owner is inactive or lacks required CRM permissions.',
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            throw new RuntimeException('Configured form owner is invalid or inactive.');
        }

        return DB::transaction(function () use ($form, $owner, $channel, $submission, $ipAddress): LeadFormSubmission {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['crm_lead_form:'.(string) $form->id]);
            }

            if ($submission->external_event_id !== null) {
                $alreadyProcessed = LeadFormSubmission::query()
                    ->where('lead_form_id', $form->id)
                    ->where('external_event_id', $submission->external_event_id)
                    ->whereIn('status', [
                        LeadFormSubmissionStatusEnum::CreatedLead->value,
                        LeadFormSubmissionStatusEnum::LoggedDuplicateNote->value,
                    ])
                    ->first();

                if ($alreadyProcessed !== null) {
                    return $alreadyProcessed;
                }
            }

            $duplicateTarget = $this->findDuplicateTarget($owner, $submission);

            if ($duplicateTarget !== null) {
                $note = $this->createNote->execute(
                    $owner,
                    new CreateNoteData(
                        body_json: $this->buildSubmissionNoteDoc(
                            heading: "Duplicate inbound form submission — {$form->name} ({$this->channelLabel($channel)})",
                            submission: $submission,
                        ),
                        targets: [
                            new NoteTargetData(
                                linkable_type: $duplicateTarget['type'],
                                linkable_id: $duplicateTarget['id'],
                            ),
                        ],
                        is_pinned: false,
                    ),
                );

                $record = LeadFormSubmission::query()->create([
                    'lead_form_id' => $form->id,
                    'channel' => $channel,
                    'external_event_id' => $submission->external_event_id,
                    'status' => LeadFormSubmissionStatusEnum::LoggedDuplicateNote,
                    'matched_entity_type' => $duplicateTarget['type'],
                    'matched_entity_id' => $duplicateTarget['id'],
                    'created_note_id' => $note->id,
                    'submitted_email' => $submission->email,
                    'submitted_name' => $this->formatSubmittedName($submission),
                    'raw_payload' => $submission->raw_payload,
                    'ip_address' => $ipAddress,
                    'created_at' => now(),
                ]);

                $this->touchFormCounters($form);

                return $record;
            }

            $resolvedNames = $this->resolveCreateLeadNames($submission);
            $hasReachableChannel = ($submission->email !== null && $submission->email !== '')
                || ($submission->phone !== null && $submission->phone !== '')
                || ($submission->website !== null && $submission->website !== '');

            if (! $hasReachableChannel) {
                throw ValidationException::withMessages([
                    'email' => ['At least one reachable contact method (email, phone, or website) is required.'],
                ]);
            }

            $lead = $this->createLead->execute(
                $owner,
                new UpsertLeadData(
                    first_name: $resolvedNames['first_name'],
                    last_name: $resolvedNames['last_name'],
                    email: $submission->email,
                    phone: $submission->phone,
                    job_title: $submission->job_title,
                    company_name: $submission->company_name,
                    website: $submission->website,
                    status: LeadStatusEnum::New,
                    source: $form->default_source,
                    estimated_value_cents: $submission->estimated_value_cents,
                    currency: $submission->currency,
                    custom_fields: $submission->custom_fields,
                ),
            );

            $noteId = null;
            if (($submission->message !== null && trim($submission->message) !== '') || $submission->extra_answers !== []) {
                $note = $this->createNote->execute(
                    $owner,
                    new CreateNoteData(
                        body_json: $this->buildSubmissionNoteDoc(
                            heading: "Inbound form submission — {$form->name} ({$this->channelLabel($channel)})",
                            submission: $submission,
                        ),
                        targets: [
                            new NoteTargetData(
                                linkable_type: 'lead',
                                linkable_id: (string) $lead->id,
                            ),
                        ],
                        is_pinned: false,
                    ),
                );
                $noteId = (string) $note->id;
            }

            $record = LeadFormSubmission::query()->create([
                'lead_form_id' => $form->id,
                'channel' => $channel,
                'external_event_id' => $submission->external_event_id,
                'status' => LeadFormSubmissionStatusEnum::CreatedLead,
                'matched_entity_type' => 'lead',
                'matched_entity_id' => $lead->id,
                'created_lead_id' => $lead->id,
                'created_note_id' => $noteId,
                'submitted_email' => $submission->email,
                'submitted_name' => trim($resolvedNames['first_name'].' '.$resolvedNames['last_name']),
                'raw_payload' => $submission->raw_payload,
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            $this->touchFormCounters($form);

            return $record;
        });
    }

    /**
     * @return array{type: 'lead'|'contact', id: string}|null
     */
    protected function findDuplicateTarget(User $owner, NormalizedFormSubmissionData $submission): ?array
    {
        $email = $submission->email !== null ? mb_strtolower(trim($submission->email)) : null;

        if ($email !== null && $email !== '') {
            $activeLead = Lead::query()
                ->visibleTo($owner)
                ->whereNull('converted_at')
                ->where('status', '!=', LeadStatusEnum::Converted->value)
                ->whereRaw('LOWER(email) = ?', [$email])
                ->orderByDesc('updated_at')
                ->first();

            if ($activeLead !== null && Gate::forUser($owner)->allows('update', $activeLead)) {
                return ['type' => 'lead', 'id' => (string) $activeLead->id];
            }

            $contact = Contact::query()
                ->visibleTo($owner)
                ->where(function ($query) use ($email): void {
                    $query->whereRaw('LOWER(primary_email) = ?', [$email])
                        ->orWhereHas('emails', static function ($emailQuery) use ($email): void {
                            $emailQuery->whereRaw('LOWER(email) = ?', [$email]);
                        });
                })
                ->orderByDesc('updated_at')
                ->first();

            if ($contact !== null && Gate::forUser($owner)->allows('update', $contact)) {
                return ['type' => 'contact', 'id' => (string) $contact->id];
            }

            $convertedLead = Lead::query()
                ->with('convertedContact')
                ->visibleTo($owner)
                ->where(function ($query): void {
                    $query->whereNotNull('converted_at')
                        ->orWhere('status', LeadStatusEnum::Converted->value);
                })
                ->whereRaw('LOWER(email) = ?', [$email])
                ->orderByDesc('updated_at')
                ->first();

            if ($convertedLead !== null) {
                if ($convertedLead->convertedContact !== null && Gate::forUser($owner)->allows('update', $convertedLead->convertedContact)) {
                    return ['type' => 'contact', 'id' => (string) $convertedLead->convertedContact->id];
                }

                if (Gate::forUser($owner)->allows('update', $convertedLead)) {
                    return ['type' => 'lead', 'id' => (string) $convertedLead->id];
                }
            }
        }

        if ($submission->first_name !== null && $submission->last_name !== null && $submission->company_name !== null) {
            $personMatch = Lead::query()
                ->visibleTo($owner)
                ->whereNull('converted_at')
                ->where('status', '!=', LeadStatusEnum::Converted->value)
                ->whereRaw('LOWER(TRIM(first_name)) = ?', [mb_strtolower(trim($submission->first_name))])
                ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower(trim($submission->last_name))])
                ->whereRaw('LOWER(TRIM(company_name)) = ?', [mb_strtolower(trim($submission->company_name))])
                ->orderByDesc('updated_at')
                ->first();

            if ($personMatch !== null && Gate::forUser($owner)->allows('update', $personMatch)) {
                return ['type' => 'lead', 'id' => (string) $personMatch->id];
            }
        }

        return null;
    }

    /**
     * @return array{first_name: string, last_name: string}
     */
    protected function resolveCreateLeadNames(NormalizedFormSubmissionData $submission): array
    {
        $first = trim((string) ($submission->first_name ?? ''));
        $last = trim((string) ($submission->last_name ?? ''));

        if ($first !== '' && $last === '' && str_contains($first, ' ')) {
            $parts = LeadFormFieldHelper::splitFullName($first);
            $first = (string) ($parts['first_name'] ?? $first);
            $last = (string) ($parts['last_name'] ?? '');
        }

        if ($first === '' && $last === '' && $submission->email !== null) {
            $localPart = explode('@', $submission->email)[0] ?? '';
            $cleaned = trim((string) preg_replace('/[._-]+/', ' ', $localPart));
            $parts = LeadFormFieldHelper::splitFullName($cleaned);
            $first = (string) ($parts['first_name'] ?? '');
            $last = (string) ($parts['last_name'] ?? '');
        }

        if ($first === '' && $submission->company_name !== null) {
            $first = mb_substr(trim($submission->company_name), 0, 100);
        }

        if ($first === '') {
            throw ValidationException::withMessages([
                'first_name' => ['First name or contact name is required.'],
            ]);
        }

        if ($last === '') {
            $last = '-';
        }

        return [
            'first_name' => mb_substr($first, 0, 100),
            'last_name' => mb_substr($last, 0, 100),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildSubmissionNoteDoc(string $heading, NormalizedFormSubmissionData $submission): array
    {
        $items = [];

        $addItem = static function (string $label, string $value) use (&$items): void {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return;
            }

            $items[] = [
                'type' => 'listItem',
                'content' => [
                    [
                        'type' => 'paragraph',
                        'content' => [
                            ['type' => 'text', 'text' => "{$label}: ", 'marks' => [['type' => 'bold']]],
                            ['type' => 'text', 'text' => $trimmed],
                        ],
                    ],
                ],
            ];
        };

        $fullName = $this->formatSubmittedName($submission);
        if ($fullName !== null) {
            $addItem('Name', $fullName);
        }
        if ($submission->email !== null) {
            $addItem('Email', $submission->email);
        }
        if ($submission->phone !== null) {
            $addItem('Phone', $submission->phone);
        }
        if ($submission->company_name !== null) {
            $addItem('Company', $submission->company_name);
        }
        if ($submission->job_title !== null) {
            $addItem('Job Title', $submission->job_title);
        }
        if ($submission->website !== null) {
            $addItem('Website', $submission->website);
        }
        if ($submission->message !== null) {
            $addItem('Message', $submission->message);
        }

        foreach ($submission->custom_fields as $key => $val) {
            $strVal = is_array($val) ? implode(', ', array_map('strval', $val)) : (is_bool($val) ? ($val ? 'Yes' : 'No') : (string) $val);
            $addItem("Custom ({$key})", $strVal);
        }

        foreach ($submission->extra_answers as $extra) {
            $addItem($extra['label'], $extra['value']);
        }

        if ($items === []) {
            $addItem('Submitted', now()->toDateTimeString());
        }

        return [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        ['type' => 'text', 'text' => $heading, 'marks' => [['type' => 'bold']]],
                    ],
                ],
                [
                    'type' => 'bulletList',
                    'content' => $items,
                ],
            ],
        ];
    }

    protected function formatSubmittedName(NormalizedFormSubmissionData $submission): ?string
    {
        $name = trim(($submission->first_name ?? '').' '.($submission->last_name ?? ''));

        return $name !== '' ? mb_substr($name, 0, 200) : null;
    }

    protected function channelLabel(LeadFormChannelEnum $channel): string
    {
        return match ($channel) {
            LeadFormChannelEnum::HostedForm => 'Hosted Form',
            LeadFormChannelEnum::PublicApi => 'Public JSON API',
            LeadFormChannelEnum::TypeformWebhook => 'Typeform Webhook',
        };
    }

    protected function touchFormCounters(LeadForm $form): void
    {
        LeadForm::query()
            ->whereKey($form->id)
            ->update([
                'submission_count' => DB::raw('submission_count + 1'),
                'last_submitted_at' => now(),
            ]);
    }
}
