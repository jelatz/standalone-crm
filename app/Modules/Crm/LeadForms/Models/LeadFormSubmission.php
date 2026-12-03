<?php

namespace App\Modules\Crm\LeadForms\Models;

use App\Modules\Crm\LeadForms\Enums\LeadFormChannelEnum;
use App\Modules\Crm\LeadForms\Enums\LeadFormSubmissionStatusEnum;
use App\Modules\Crm\Leads\Models\Lead;
use App\Modules\Crm\Notes\Models\Note;
use App\Support\Concerns\HasUuidV7;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadFormSubmission extends Model
{
    use HasUuidV7;

    public const UPDATED_AT = null;

    protected $table = 'lead_form_submissions';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'raw_payload' => '{}',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'lead_form_id',
        'channel',
        'external_event_id',
        'status',
        'matched_entity_type',
        'matched_entity_id',
        'created_lead_id',
        'created_note_id',
        'submitted_email',
        'submitted_name',
        'raw_payload',
        'error_message',
        'ip_address',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => LeadFormChannelEnum::class,
            'status' => LeadFormSubmissionStatusEnum::class,
            'raw_payload' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<LeadForm, $this>
     */
    public function leadForm(): BelongsTo
    {
        return $this->belongsTo(LeadForm::class, 'lead_form_id');
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function createdLead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'created_lead_id');
    }

    /**
     * @return BelongsTo<Note, $this>
     */
    public function createdNote(): BelongsTo
    {
        return $this->belongsTo(Note::class, 'created_note_id');
    }
}
