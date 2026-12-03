<?php

namespace App\Modules\Crm\LeadForms\Policies;

use App\Modules\Core\Rbac\Enums\PermissionEnum;
use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Support\Silo\HandlesSiloPolicy;

class LeadFormPolicy
{
    use HandlesSiloPolicy;

    public function viewAny(User $user): bool
    {
        return $this->isActiveEmployee($user)
            && $user->checkPermissionTo(PermissionEnum::LeadFormsView->value);
    }

    public function view(User $user, LeadForm $leadForm): bool
    {
        return $this->isActiveEmployee($user)
            && $user->checkPermissionTo(PermissionEnum::LeadFormsView->value);
    }

    public function create(User $user): bool
    {
        return $this->isActiveEmployee($user)
            && $user->checkPermissionTo(PermissionEnum::LeadFormsManage->value);
    }

    public function update(User $user, LeadForm $leadForm): bool
    {
        return $this->isActiveEmployee($user)
            && $user->checkPermissionTo(PermissionEnum::LeadFormsManage->value);
    }

    public function delete(User $user, LeadForm $leadForm): bool
    {
        return $this->isActiveEmployee($user)
            && $user->checkPermissionTo(PermissionEnum::LeadFormsManage->value);
    }
}
