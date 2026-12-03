<?php

namespace App\Modules\Crm\LeadForms\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum LeadFormSubmissionStatusEnum: string
{
    case CreatedLead = 'created_lead';
    case LoggedDuplicateNote = 'logged_duplicate_note';
    case IgnoredDuplicateEvent = 'ignored_duplicate_event';
    case Failed = 'failed';
}
