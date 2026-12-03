<?php

namespace App\Modules\Crm\LeadForms\Actions;

use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\CustomFields\Data\CustomFieldDefinitionData;
use App\Modules\Crm\CustomFields\Models\CustomFieldDefinition;
use App\Modules\Crm\LeadForms\Data\LeadFormData;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\Pipelines\Data\PipelineData;
use App\Modules\Crm\Pipelines\Data\UpsertPipelineStageData;
use App\Modules\Crm\Pipelines\Models\Pipeline;
use Illuminate\Support\Facades\Gate;

class LoadCrmSettingsPropsAction
{
    public function __construct(
        protected ListEligibleLeadFormOwnersAction $listEligibleOwners,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(User $actor, string $initialTab = 'pipelines'): array
    {
        $canViewPipelines = Gate::forUser($actor)->allows('viewAny', Pipeline::class);
        $canManagePipelines = Gate::forUser($actor)->allows('create', Pipeline::class);
        $canViewLeadForms = Gate::forUser($actor)->allows('viewAny', LeadForm::class);
        $canManageLeadForms = Gate::forUser($actor)->allows('create', LeadForm::class);

        $pipelines = $canViewPipelines
            ? Pipeline::query()
                ->with('stages.requiredCustomFields')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(static fn (Pipeline $pipeline): PipelineData => PipelineData::fromModel($pipeline))
                ->values()
                ->all()
            : [];

        $customFieldDefinitions = CustomFieldDefinition::query()
            ->orderBy('entity_type')
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get()
            ->map(static fn (CustomFieldDefinition $def): CustomFieldDefinitionData => CustomFieldDefinitionData::fromModel($def))
            ->values()
            ->all();

        $leadForms = $canViewLeadForms
            ? LeadForm::query()
                ->with('defaultOwner')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(static fn (LeadForm $form): LeadFormData => LeadFormData::fromModel($form))
                ->values()
                ->all()
            : [];

        $eligibleOwners = ($canViewLeadForms || $canManageLeadForms)
            ? $this->listEligibleOwners->execute()
            : [];

        $allowedTabs = ['pipelines', 'custom_fields', 'lead_forms'];
        $resolvedTab = in_array($initialTab, $allowedTabs, true) ? $initialTab : 'pipelines';

        return [
            'pipelines' => $pipelines,
            'customFieldDefinitions' => $customFieldDefinitions,
            'allowedCoreFields' => UpsertPipelineStageData::ALLOWED_REQUIRED_CORE_FIELDS,
            'canManage' => $canManagePipelines,
            'leadForms' => $leadForms,
            'eligibleLeadFormOwners' => $eligibleOwners,
            'canViewLeadForms' => $canViewLeadForms,
            'canManageLeadForms' => $canManageLeadForms,
            'initialTab' => $resolvedTab,
        ];
    }
}
