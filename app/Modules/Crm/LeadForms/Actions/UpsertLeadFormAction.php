<?php

namespace App\Modules\Crm\LeadForms\Actions;

use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\CustomFields\Enums\CustomFieldEntityTypeEnum;
use App\Modules\Crm\CustomFields\Models\CustomFieldDefinition;
use App\Modules\Crm\LeadForms\Data\LeadFormFieldData;
use App\Modules\Crm\LeadForms\Data\UpsertLeadFormData;
use App\Modules\Crm\LeadForms\Enums\LeadFormProviderEnum;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\LeadForms\Support\LeadFormFieldHelper;
use App\Modules\Crm\Leads\Enums\LeadSourceEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\Optional;

class UpsertLeadFormAction
{
    /**
     * @return array{form: LeadForm, revealed_secret: ?string}
     */
    public function execute(User $actor, UpsertLeadFormData $data, ?LeadForm $existing = null): array
    {
        if ($existing === null) {
            Gate::forUser($actor)->authorize('create', LeadForm::class);
        } else {
            Gate::forUser($actor)->authorize('update', $existing);
        }

        $name = ! $data->name instanceof Optional
            ? trim($data->name)
            : ($existing?->name ?? '');

        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => ['Lead form name is required.'],
            ]);
        }

        $slug = $this->resolveSlug($data, $name, $existing);

        $provider = ! $data->provider instanceof Optional
            ? $data->provider
            : ($existing?->provider ?? LeadFormProviderEnum::Both);

        $ownerId = ! $data->default_owner_id instanceof Optional
            ? trim($data->default_owner_id)
            : ($existing !== null ? (string) $existing->default_owner_id : '');

        $owner = $ownerId !== '' ? User::query()->with('roles')->find($ownerId) : null;
        if ($owner === null || ! ListEligibleLeadFormOwnersAction::isEligibleOwner($owner)) {
            throw ValidationException::withMessages([
                'default_owner_id' => ['Selected owner must be an active employee with permissions to create/update leads and log notes on contacts.'],
            ]);
        }

        $allowedTargetKeys = $this->loadAllowedTargetKeys();

        $fieldSchema = ! $data->field_schema instanceof Optional
            ? $this->normalizeAndValidateFieldSchema($data->field_schema, $allowedTargetKeys)
            : ($existing !== null
                ? ($existing->field_schema ?? [])
                : (in_array($provider, [LeadFormProviderEnum::CustomForm, LeadFormProviderEnum::Both], true)
                    ? LeadFormFieldHelper::defaultFieldSchema()
                    : []));

        $typeformMapping = ! $data->typeform_field_mapping instanceof Optional
            ? $this->normalizeAndValidateTypeformMapping($data->typeform_field_mapping, $allowedTargetKeys)
            : ($existing !== null
                ? ($existing->typeform_field_mapping ?? [])
                : (in_array($provider, [LeadFormProviderEnum::Typeform, LeadFormProviderEnum::Both], true)
                    ? LeadFormFieldHelper::defaultTypeformMapping()
                    : []));

        $allowedOrigins = ! $data->allowed_origins instanceof Optional
            ? $this->normalizeAndValidateAllowedOrigins($data->allowed_origins)
            : ($existing?->allowed_origins ?? []);

        $description = ! $data->description instanceof Optional
            ? ($data->description !== null && trim($data->description) !== '' ? trim($data->description) : null)
            : $existing?->description;

        $isActive = ! $data->is_active instanceof Optional
            ? $data->is_active
            : ($existing?->is_active ?? true);

        $defaultSource = ! $data->default_source instanceof Optional
            ? $data->default_source
            : ($existing?->default_source ?? LeadSourceEnum::InboundWeb);

        $successMessage = ! $data->success_message instanceof Optional
            ? (trim((string) $data->success_message) !== '' ? trim((string) $data->success_message) : 'Thank you — our team will follow up shortly.')
            : ($existing?->success_message ?? 'Thank you — our team will follow up shortly.');

        $needsTypeformSecret = in_array($provider, [LeadFormProviderEnum::Typeform, LeadFormProviderEnum::Both], true);
        $revealedSecret = null;

        return DB::transaction(function () use (
            $actor,
            $existing,
            $name,
            $slug,
            $description,
            $provider,
            $isActive,
            $owner,
            $defaultSource,
            $successMessage,
            $allowedOrigins,
            $fieldSchema,
            $typeformMapping,
            $needsTypeformSecret,
            &$revealedSecret,
        ): array {
            $attributes = [
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
                'provider' => $provider,
                'is_active' => $isActive,
                'default_owner_id' => $owner->id,
                'default_source' => $defaultSource,
                'success_message' => $successMessage,
                'allowed_origins' => $allowedOrigins,
                'field_schema' => $fieldSchema,
                'typeform_field_mapping' => $typeformMapping,
            ];

            if ($existing === null) {
                $attributes['created_by_user_id'] = $actor->id;
                if ($needsTypeformSecret) {
                    $revealedSecret = bin2hex(random_bytes(32));
                    $attributes['webhook_secret'] = $revealedSecret;
                }

                $form = LeadForm::query()->create($attributes);
            } else {
                if ($needsTypeformSecret && (! is_string($existing->webhook_secret) || $existing->webhook_secret === '')) {
                    $revealedSecret = bin2hex(random_bytes(32));
                    $attributes['webhook_secret'] = $revealedSecret;
                }

                $existing->fill($attributes);
                $existing->save();
                $form = $existing;
            }

            return [
                'form' => $form->fresh(['defaultOwner']),
                'revealed_secret' => $revealedSecret,
            ];
        });
    }

    protected function resolveSlug(UpsertLeadFormData $data, string $name, ?LeadForm $existing): string
    {
        $rawSlug = ! $data->slug instanceof Optional && $data->slug !== null
            ? trim($data->slug)
            : '';

        if ($rawSlug === '' && $existing !== null && ($data->slug instanceof Optional || $data->slug === null)) {
            return $existing->slug;
        }

        $candidate = $rawSlug !== '' ? Str::slug($rawSlug) : Str::slug($name);
        if ($candidate === '') {
            $candidate = 'lead-form';
        }
        $candidate = mb_substr($candidate, 0, 72);

        if ($rawSlug !== '') {
            $duplicate = LeadForm::withTrashed()
                ->where('slug', $candidate)
                ->when($existing !== null, static fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'slug' => ["The slug '{$candidate}' is already in use."],
                ]);
            }

            return $candidate;
        }

        $base = $candidate;
        $counter = 2;
        while (
            LeadForm::withTrashed()
                ->where('slug', $candidate)
                ->when($existing !== null, static fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists()
        ) {
            $suffix = '-'.$counter;
            $candidate = mb_substr($base, 0, 80 - strlen($suffix)).$suffix;
            $counter++;
        }

        return $candidate;
    }

    /**
     * @return list<string>
     */
    protected function loadAllowedTargetKeys(): array
    {
        $customFieldKeys = CustomFieldDefinition::query()
            ->where('entity_type', CustomFieldEntityTypeEnum::Lead->value)
            ->whereNull('pipeline_id')
            ->where('is_active', true)
            ->pluck('key')
            ->map(static fn (string $key): string => 'custom_fields.'.$key)
            ->all();

        return array_values(array_unique(array_merge(LeadFormFieldHelper::CORE_TARGET_KEYS, $customFieldKeys)));
    }

    /**
     * @param  list<array<string, mixed>>  $rawFields
     * @param  list<string>  $allowedTargetKeys
     * @return list<array<string, mixed>>
     */
    protected function normalizeAndValidateFieldSchema(array $rawFields, array $allowedTargetKeys): array
    {
        $seenKeys = [];
        $normalized = [];

        foreach ($rawFields as $index => $rawField) {
            if (! is_array($rawField)) {
                throw ValidationException::withMessages([
                    "field_schema.{$index}" => ['Each form field must be an object.'],
                ]);
            }

            $field = LeadFormFieldData::fromArray($rawField);
            if ($field->key === '' || ! in_array($field->key, $allowedTargetKeys, true)) {
                throw ValidationException::withMessages([
                    "field_schema.{$index}.key" => ["Field key '{$field->key}' is not a valid Lead target or active Lead custom field."],
                ]);
            }

            if (isset($seenKeys[$field->key])) {
                throw ValidationException::withMessages([
                    "field_schema.{$index}.key" => ["Duplicate field key '{$field->key}' in field schema."],
                ]);
            }
            $seenKeys[$field->key] = true;

            if ($field->label === '') {
                throw ValidationException::withMessages([
                    "field_schema.{$index}.label" => ['Field label is required.'],
                ]);
            }

            if (in_array($field->type, ['select', 'multi_select'], true) && ($field->options === null || $field->options === [])) {
                throw ValidationException::withMessages([
                    "field_schema.{$index}.options" => ['Select fields require at least one option.'],
                ]);
            }

            $normalized[] = [
                'key' => $field->key,
                'label' => $field->label,
                'type' => $field->type,
                'required' => $field->required,
                'placeholder' => $field->placeholder,
                'options' => $field->options,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<string, string>  $rawMapping
     * @param  list<string>  $allowedTargetKeys
     * @return array<string, string>
     */
    protected function normalizeAndValidateTypeformMapping(array $rawMapping, array $allowedTargetKeys): array
    {
        $normalized = [];

        foreach ($rawMapping as $ref => $targetKey) {
            $cleanRef = trim((string) $ref);
            $cleanTarget = trim((string) $targetKey);

            if ($cleanRef === '' || $cleanTarget === '') {
                continue;
            }

            if (! in_array($cleanTarget, $allowedTargetKeys, true)) {
                throw ValidationException::withMessages([
                    'typeform_field_mapping' => ["Typeform mapping target '{$cleanTarget}' is not a valid Lead target or active Lead custom field."],
                ]);
            }

            $normalized[$cleanRef] = $cleanTarget;
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $rawOrigins
     * @return list<string>
     */
    protected function normalizeAndValidateAllowedOrigins(array $rawOrigins): array
    {
        $origins = [];

        foreach ($rawOrigins as $index => $rawOrigin) {
            $origin = rtrim(trim((string) $rawOrigin), '/');
            if ($origin === '') {
                continue;
            }

            if ($origin !== '*') {
                $parsed = parse_url($origin);
                $scheme = is_array($parsed) ? ($parsed['scheme'] ?? '') : '';
                $host = is_array($parsed) ? ($parsed['host'] ?? '') : '';

                if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parsed['path']) || isset($parsed['query'])) {
                    throw ValidationException::withMessages([
                        "allowed_origins.{$index}" => ["Origin '{$origin}' must be '*' or an http(s)://host[:port] origin without a path."],
                    ]);
                }
            }

            $origins[] = $origin;
        }

        return array_values(array_unique($origins));
    }
}
