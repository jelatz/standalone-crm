<?php

namespace App\Modules\Crm\LeadForms\Actions;

use App\Modules\Core\Rbac\Enums\PermissionEnum;
use App\Modules\Core\Rbac\Enums\RoleEnum;
use App\Modules\Core\Users\Enums\UserStatusEnum;
use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\LeadForms\Data\LeadFormOwnerOptionData;

class ListEligibleLeadFormOwnersAction
{
    /**
     * @return list<LeadFormOwnerOptionData>
     */
    public function execute(): array
    {
        $priorityOrder = [
            RoleEnum::OperationsManager->value => 0,
            RoleEnum::Director->value => 1,
            RoleEnum::AccountManager->value => 2,
            RoleEnum::Sales->value => 3,
            RoleEnum::Admin->value => 4,
            RoleEnum::Superadmin->value => 5,
        ];

        $users = User::query()
            ->where('status', UserStatusEnum::Active->value)
            ->whereNull('deleted_at')
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->filter(static fn (User $user): bool => self::isEligibleOwner($user))
            ->sortBy(static function (User $user) use ($priorityOrder): array {
                $isTitleManager = $user->job_title !== null && str_contains(mb_strtolower($user->job_title), 'manager');
                $bestRank = 99;
                foreach ($user->roles as $role) {
                    $rank = $priorityOrder[(string) $role->name] ?? 50;
                    if ($rank < $bestRank) {
                        $bestRank = $rank;
                    }
                }

                return [$isTitleManager ? 0 : 1, $bestRank, mb_strtolower($user->name)];
            });

        return $users
            ->map(static fn (User $user): LeadFormOwnerOptionData => LeadFormOwnerOptionData::fromModel($user))
            ->values()
            ->all();
    }

    public static function isEligibleOwner(User $user): bool
    {
        if (! $user->exists || $user->trashed() || $user->status !== UserStatusEnum::Active) {
            return false;
        }

        return $user->checkPermissionTo(PermissionEnum::LeadsCreate->value)
            && $user->checkPermissionTo(PermissionEnum::LeadsUpdate->value)
            && $user->checkPermissionTo(PermissionEnum::ContactsUpdate->value);
    }
}
