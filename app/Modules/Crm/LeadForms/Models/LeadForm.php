<?php

namespace App\Modules\Crm\LeadForms\Models;

use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\LeadForms\Enums\LeadFormProviderEnum;
use App\Modules\Crm\Leads\Enums\LeadSourceEnum;
use App\Support\Concerns\HasUuidV7;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeadForm extends Model
{
    use HasUuidV7;
    use SoftDeletes;

    protected $table = 'lead_forms';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'provider' => LeadFormProviderEnum::Both->value,
        'is_active' => true,
        'default_source' => LeadSourceEnum::InboundWeb->value,
        'success_message' => 'Thank you — our team will follow up shortly.',
        'allowed_origins' => '[]',
        'field_schema' => '[]',
        'typeform_field_mapping' => '{}',
        'submission_count' => 0,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'webhook_secret',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'provider',
        'is_active',
        'default_owner_id',
        'default_source',
        'success_message',
        'allowed_origins',
        'field_schema',
        'typeform_field_mapping',
        'webhook_secret',
        'submission_count',
        'last_submitted_at',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => LeadFormProviderEnum::class,
            'default_source' => LeadSourceEnum::class,
            'is_active' => 'boolean',
            'allowed_origins' => 'array',
            'field_schema' => 'array',
            'typeform_field_mapping' => 'array',
            'webhook_secret' => 'encrypted',
            'submission_count' => 'integer',
            'last_submitted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function defaultOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return HasMany<LeadFormSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(LeadFormSubmission::class, 'lead_form_id');
    }

    public function supportsCustomForm(): bool
    {
        return in_array($this->provider, [LeadFormProviderEnum::CustomForm, LeadFormProviderEnum::Both], true);
    }

    public function supportsTypeform(): bool
    {
        return in_array($this->provider, [LeadFormProviderEnum::Typeform, LeadFormProviderEnum::Both], true);
    }

    public function maskedWebhookSecret(): ?string
    {
        $secret = $this->webhook_secret;
        if (! is_string($secret) || $secret === '') {
            return null;
        }

        return '••••'.substr($secret, -4);
    }
}
