<?php

namespace App\Modules\Crm\LeadForms\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum LeadFormProviderEnum: string
{
    case CustomForm = 'custom_form';
    case Typeform = 'typeform';
    case Both = 'both';
}
