<?php

namespace App\Modules\Crm\LeadForms\Actions;

use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use Illuminate\Support\Facades\Gate;

class DeleteLeadFormAction
{
    public function execute(User $actor, LeadForm $form): void
    {
        Gate::forUser($actor)->authorize('delete', $form);

        $form->delete();
    }
}
