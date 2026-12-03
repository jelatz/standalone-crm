<?php

namespace App\Modules\Crm\LeadForms\Actions;

use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use Illuminate\Support\Facades\Gate;

class RotateLeadFormSecretAction
{
    /**
     * @return array{form: LeadForm, revealed_secret: string}
     */
    public function execute(User $actor, LeadForm $form): array
    {
        Gate::forUser($actor)->authorize('update', $form);

        $secret = bin2hex(random_bytes(32));
        $form->forceFill([
            'webhook_secret' => $secret,
        ])->save();

        return [
            'form' => $form->fresh(['defaultOwner']),
            'revealed_secret' => $secret,
        ];
    }
}
