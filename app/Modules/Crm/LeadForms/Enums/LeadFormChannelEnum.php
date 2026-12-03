<?php

namespace App\Modules\Crm\LeadForms\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum LeadFormChannelEnum: string
{
    case HostedForm = 'hosted_form';
    case PublicApi = 'public_api';
    case TypeformWebhook = 'typeform_webhook';
}
