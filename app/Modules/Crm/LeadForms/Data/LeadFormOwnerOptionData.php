<?php

namespace App\Modules\Crm\LeadForms\Data;

use App\Modules\Core\Users\Models\User;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class LeadFormOwnerOptionData extends Data
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public ?string $job_title,
        public array $roles,
    ) {}

    public static function fromModel(User $user): self
    {
        $roles = $user->relationLoaded('roles')
            ? $user->roles->pluck('name')->map(static fn (mixed $r): string => (string) $r)->values()->all()
            : $user->getRoleNames()->map(static fn (mixed $r): string => (string) $r)->values()->all();

        return new self(
            id: (string) $user->id,
            name: $user->name,
            email: $user->email,
            job_title: $user->job_title,
            roles: $roles,
        );
    }
}
