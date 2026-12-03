<?php

use App\Modules\Core\Rbac\Enums\PermissionEnum;
use App\Modules\Core\Rbac\Enums\RoleEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        if (! Schema::hasTable('lead_forms')) {
            Schema::create('lead_forms', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('name', 140);
                $table->string('slug', 80)->unique();
                $table->text('description')->nullable();
                $table->string('provider', 24)->default('both');
                $table->boolean('is_active')->default(true);
                $table->foreignUuid('default_owner_id')->constrained('users');
                $table->string('default_source', 32)->default('inbound_web');
                $table->string('success_message', 280)->default('Thank you — our team will follow up shortly.');
                $table->jsonb('allowed_origins')->default('[]');
                $table->jsonb('field_schema')->default('[]');
                $table->jsonb('typeform_field_mapping')->default('{}');
                $table->text('webhook_secret')->nullable();
                $table->unsignedInteger('submission_count')->default(0);
                $table->timestampTz('last_submitted_at')->nullable();
                $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampsTz();
                $table->softDeletesTz();

                $table->index(['is_active', 'updated_at'], 'idx_lead_forms_active_updated');
                $table->index('default_owner_id', 'idx_lead_forms_owner');
            });
        }

        if (! Schema::hasTable('lead_form_submissions')) {
            Schema::create('lead_form_submissions', function (Blueprint $table) use ($isPgsql): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('lead_form_id')->constrained('lead_forms')->cascadeOnDelete();
                $table->string('channel', 24);
                $table->string('external_event_id', 191)->nullable();
                $table->string('status', 32);
                $table->string('matched_entity_type', 24)->nullable();
                $table->uuid('matched_entity_id')->nullable();
                $table->foreignUuid('created_lead_id')->nullable()->constrained('leads')->nullOnDelete();
                $table->foreignUuid('created_note_id')->nullable()->constrained('notes')->nullOnDelete();
                $table->string('submitted_email', 255)->nullable()->index('idx_lead_form_submissions_email');
                $table->string('submitted_name', 200)->nullable();
                $table->jsonb('raw_payload')->default('{}');
                $table->string('error_message', 500)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestampTz('created_at')->useCurrent();

                $table->index(['lead_form_id', 'created_at'], 'idx_lead_form_submissions_form_created');

                if (! $isPgsql) {
                    $table->unique(['lead_form_id', 'external_event_id'], 'uq_lead_form_submissions_event');
                }
            });

            if ($isPgsql) {
                DB::statement('CREATE UNIQUE INDEX uq_lead_form_submissions_event ON lead_form_submissions (lead_form_id, external_event_id) WHERE external_event_id IS NOT NULL');
            }
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            $registrar = app(PermissionRegistrar::class);
            $registrar->forgetCachedPermissions();

            $viewPerm = Permission::findOrCreate(PermissionEnum::LeadFormsView->value, 'web');
            $managePerm = Permission::findOrCreate(PermissionEnum::LeadFormsManage->value, 'web');

            foreach ([RoleEnum::Superadmin->value, RoleEnum::Admin->value] as $adminRoleName) {
                $role = Role::query()->where('name', $adminRoleName)->where('guard_name', 'web')->first();
                if ($role !== null) {
                    $role->givePermissionTo([$viewPerm, $managePerm]);
                }
            }

            foreach ([
                RoleEnum::Director->value,
                RoleEnum::OperationsManager->value,
                RoleEnum::Sales->value,
                RoleEnum::AccountManager->value,
                RoleEnum::ProjectManager->value,
                RoleEnum::Support->value,
                RoleEnum::It->value,
            ] as $viewerRoleName) {
                $role = Role::query()->where('name', $viewerRoleName)->where('guard_name', 'web')->first();
                if ($role !== null) {
                    $role->givePermissionTo($viewPerm);
                }
            }

            $registrar->forgetCachedPermissions();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_form_submissions');
        Schema::dropIfExists('lead_forms');
    }
};
