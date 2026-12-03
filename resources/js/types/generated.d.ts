declare namespace App {
namespace Modules {
namespace Core {
namespace AsyncJobs {
namespace Enums {
export type AsyncJobStatus = 'queued' | 'running' | 'completed' | 'failed';
}
}
namespace Attachments {
namespace Data {
export type AttachmentSummaryData = {
id: string,
original_filename: string,
mime_type: string,
size_bytes: number,
scan_status: App.Modules.Core.Attachments.Enums.AttachmentScanStatus,
uploaded_by_id: string,
uploaded_by_name: string | null,
created_at: string,
download_url: string,
};
export type PresignUploadRequestData = {
filename: string,
mime_type: string,
size_bytes: number,
sha256: string,
};
export type PresignUploadResponseData = {
attachment_id: string,
upload_url: string,
headers: Record<string, string>,
object_key: string,
expires_at: string,
};
}
namespace Enums {
export type AttachmentScanStatus = 'pending' | 'clean' | 'quarantined';
}
}
namespace Auth {
namespace Data {
export type AuthenticatedUserData = {
id: string,
name: string,
email: string,
employee_code: string,
job_title: string | null,
department_id: string,
roles: string[],
permissions: string[],
};
}
}
namespace Rbac {
namespace Data {
export type EntityCollaboratorData = {
id: string,
user_id: string,
user_name: string | null,
user_email: string | null,
access_level: App.Modules.Core.Rbac.Enums.CollaboratorAccessLevel,
role_label: App.Modules.Core.Rbac.Enums.CollaboratorRoleLabel,
granted_by_id: string,
granted_by_name: string | null,
created_at: string,
};
export type GrantCollaboratorData = {
user_id: string,
access_level: App.Modules.Core.Rbac.Enums.CollaboratorAccessLevel,
role_label: App.Modules.Core.Rbac.Enums.CollaboratorRoleLabel,
};
}
namespace Enums {
export type CollaboratorAccessLevel = 'viewer' | 'editor' | 'manager';
export type CollaboratorRoleLabel = 'account_manager' | 'project_manager' | 'sales_overlay' | 'support_lead' | 'it_lead' | 'observer';
export type PermissionEnum = 'leads.view' | 'leads.create' | 'leads.update' | 'leads.delete' | 'leads.convert' | 'companies.view' | 'companies.create' | 'companies.update' | 'companies.delete' | 'contacts.view' | 'contacts.create' | 'contacts.update' | 'contacts.delete' | 'deals.view' | 'deals.create' | 'deals.update' | 'deals.delete' | 'deals.move_stage' | 'deals.override_gates' | 'pipelines.view' | 'pipelines.manage' | 'custom_fields.view' | 'custom_fields.manage' | 'lead_forms.view' | 'lead_forms.manage' | 'admin.users' | 'admin.system_health';
export type RoleEnum = 'superadmin' | 'admin' | 'director' | 'operations_manager' | 'sales' | 'account_manager' | 'project_manager' | 'support' | 'it';
}
}
namespace Sops {
namespace Data {
export type CreateSopData = {
module: string,
name: string,
content: string | null,
};
export type SopDocumentData = {
module: string,
slug: string,
filename: string,
relative_path: string,
title: string,
size_bytes: number,
updated_at: string,
sha256: string,
content: string,
};
export type SopModuleGroupData = {
module: string,
label: string,
sops: App.Modules.Core.Sops.Data.SopSummaryData[],
};
export type SopSummaryData = {
module: string,
slug: string,
filename: string,
relative_path: string,
title: string,
size_bytes: number,
updated_at: string,
sha256: string,
};
export type UpdateSopData = {
content: string | null,
expected_sha256: string,
};
}
}
namespace Users {
namespace Data {
export type UserSummaryData = {
id: string,
employee_code: string,
name: string,
email: string,
job_title: string | null,
department_id: string,
department_name: string,
status: string,
roles: string[],
created_at: string | null,
};
}
namespace Enums {
export type UserStatusEnum = 'active' | 'suspended' | 'offboarded';
}
}
}
namespace Crm {
namespace Companies {
namespace Data {
export type CompanyDetailData = {
id: string,
name: string,
domain: string | null,
lifecycle_stage: App.Modules.Crm.Companies.Enums.CompanyLifecycleStageEnum,
industry: string | null,
employee_range: string | null,
annual_revenue_cents: number | null,
billing_address: Record<string, any>,
owner_id: string,
owner_name: string | null,
account_manager_id: string | null,
account_manager_name: string | null,
custom_fields: Record<string, any>,
created_at: string,
updated_at: string,
};
export type CompanyFilterData = {
search: string | null,
lifecycle_stage: App.Modules.Crm.Companies.Enums.CompanyLifecycleStageEnum | null,
owner_id: string | null,
custom_fields: Record<string, any> | null,
sort_by: string | null,
sort_dir: string | null,
page: number | null,
per_page: number | null,
};
export type CompanyListItemData = {
id: string,
name: string,
domain: string | null,
lifecycle_stage: App.Modules.Crm.Companies.Enums.CompanyLifecycleStageEnum,
industry: string | null,
employee_range: string | null,
annual_revenue_cents: number | null,
owner_id: string,
owner_name: string | null,
account_manager_id: string | null,
account_manager_name: string | null,
contacts_count: number,
deals_count: number,
custom_fields: Record<string, any>,
created_at: string,
updated_at: string,
};
export type UpsertCompanyData = {
name: undefined | string,
domain: undefined | string | null,
lifecycle_stage: App.Modules.Crm.Companies.Enums.CompanyLifecycleStageEnum | undefined,
industry: undefined | string | null,
employee_range: undefined | string | null,
annual_revenue_cents: undefined | number | null,
billing_address: Record<string, any> | undefined | null,
account_manager_id: undefined | string | null,
custom_fields: Record<string, any> | undefined,
};
}
namespace Enums {
export type CompanyLifecycleStageEnum = 'prospect' | 'active_client' | 'churned' | 'partner';
}
}
namespace Contacts {
namespace Data {
export type ContactDetailData = {
id: string,
company_id: string | null,
company_name: string | null,
company_domain: string | null,
owner_id: string,
owner_name: string | null,
first_name: string,
last_name: string,
full_name: string,
primary_email: string | null,
secondary_emails: string[],
phones: any[],
job_title: string | null,
is_primary_contact: boolean,
custom_fields: Record<string, any>,
created_at: string,
updated_at: string,
has_masked_company: boolean,
};
export type ContactFilterData = {
search: string | null,
company_id: string | null,
owner_id: string | null,
custom_fields: Record<string, any> | null,
sort_by: string | null,
sort_dir: string | null,
page: number | null,
per_page: number | null,
};
export type ContactListItemData = {
id: string,
company_id: string | null,
company_name: string | null,
owner_id: string,
owner_name: string | null,
first_name: string,
last_name: string,
full_name: string,
primary_email: string | null,
secondary_emails: string[],
phones: any[],
job_title: string | null,
is_primary_contact: boolean,
custom_fields: Record<string, any>,
created_at: string,
updated_at: string,
};
export type UpsertContactData = {
company_id: undefined | string | null,
first_name: undefined | string,
last_name: undefined | string,
primary_email: undefined | string | null,
secondary_emails: string[] | undefined | null,
phones: any[] | undefined | null,
job_title: undefined | string | null,
is_primary_contact: undefined | boolean,
custom_fields: Record<string, any> | undefined,
};
}
}
namespace CustomFields {
namespace Data {
export type CustomFieldDefinitionData = {
id: string,
entity_type: App.Modules.Crm.CustomFields.Enums.CustomFieldEntityTypeEnum,
pipeline_id: string | null,
key: string,
label: string,
field_type: App.Modules.Crm.CustomFields.Enums.CustomFieldTypeEnum,
options: Record<string, any>[] | null,
validation_rules: Record<string, any>,
is_filterable: boolean,
is_active: boolean,
sort_order: number,
};
export type UpsertCustomFieldDefinitionData = {
entity_type: App.Modules.Crm.CustomFields.Enums.CustomFieldEntityTypeEnum | undefined,
pipeline_id: undefined | string | null,
key: undefined | string,
label: undefined | string,
field_type: App.Modules.Crm.CustomFields.Enums.CustomFieldTypeEnum | undefined,
options: (Record<string, any> | string)[] | undefined | null,
validation_rules: Record<string, any> | undefined,
is_filterable: undefined | boolean,
is_active: undefined | boolean,
sort_order: undefined | number,
};
}
namespace Enums {
export type CustomFieldEntityTypeEnum = 'lead' | 'company' | 'contact' | 'deal';
export type CustomFieldTypeEnum = 'text' | 'textarea' | 'number' | 'currency' | 'boolean' | 'date' | 'select' | 'multi_select' | 'user_id' | 'url';
}
}
namespace Deals {
namespace Data {
export type CreateDealData = {
company_id: string,
title: string,
primary_contact_id: string | null,
pipeline_id: string | null,
stage_id: string | null,
account_manager_id: string | null,
amount_cents: number,
currency: string,
expected_close_date: string | null,
win_probability: number | null,
lost_reason: string | null,
custom_fields: Record<string, any>,
stakeholders: App.Modules.Crm.Deals.Data.DealStakeholderInputData[] | null,
};
export type DealCardData = {
id: string,
company_id: string | null,
company_name: string | null,
primary_contact_id: string | null,
primary_contact_name: string | null,
pipeline_id: string,
stage_id: string,
stage_name: string | null,
stage_type: App.Modules.Crm.Pipelines.Enums.PipelineStageTypeEnum | null,
owner_id: string,
owner_name: string | null,
account_manager_id: string | null,
account_manager_name: string | null,
title: string,
amount_cents: number,
currency: string,
expected_close_date: string | null,
stage_entered_at: string,
won_at: string | null,
lost_at: string | null,
board_position: number,
version: number,
is_rotting: boolean,
custom_fields: Record<string, any>,
updated_at: string,
win_probability: number | null,
effective_win_probability: number,
};
export type DealDetailData = {
id: string,
company_id: string | null,
company_name: string | null,
company_domain: string | null,
primary_contact_id: string | null,
primary_contact_name: string | null,
primary_contact_email: string | null,
pipeline_id: string,
pipeline_name: string | null,
stage_id: string,
stage_name: string | null,
stage_type: App.Modules.Crm.Pipelines.Enums.PipelineStageTypeEnum | null,
stage_win_probability: number | null,
owner_id: string,
owner_name: string | null,
account_manager_id: string | null,
account_manager_name: string | null,
title: string,
amount_cents: number,
currency: string,
expected_close_date: string | null,
stage_entered_at: string,
won_at: string | null,
lost_at: string | null,
lost_reason: string | null,
board_position: number,
version: number,
custom_fields: Record<string, any>,
created_at: string,
updated_at: string,
has_masked_company: boolean,
has_masked_primary_contact: boolean,
win_probability: number | null,
effective_win_probability: number,
};
export type DealFilterData = {
view: string | null,
pipeline_id: string | null,
stage_id: string | null,
owner_id: string | null,
company_id: string | null,
search: string | null,
custom_fields: Record<string, any> | null,
sort_by: string | null,
sort_dir: string | null,
page: number | null,
per_page: number | null,
};
export type DealKanbanBoardData = {
pipeline: App.Modules.Crm.Pipelines.Data.PipelineData,
columns: App.Modules.Crm.Deals.Data.DealKanbanStageColumnData[],
total_deals_count: number,
total_amount_cents: number,
};
export type DealKanbanStageColumnData = {
stage: App.Modules.Crm.Pipelines.Data.PipelineStageData,
deals_count: number,
total_amount_cents: number,
deals: App.Modules.Crm.Deals.Data.DealCardData[],
};
export type DealStakeholderData = {
contact_id: string,
full_name: string,
primary_email: string | null,
job_title: string | null,
stakeholder_role: App.Modules.Crm.Deals.Enums.DealStakeholderRoleEnum,
};
export type DealStakeholderInputData = {
contact_id: string,
stakeholder_role: App.Modules.Crm.Deals.Enums.DealStakeholderRoleEnum,
};
export type MoveDealStageData = {
target_stage_id: string,
expected_version: number,
before_deal_id: string | null,
after_deal_id: string | null,
core_field_updates: Record<string, any>,
custom_field_updates: Record<string, any>,
override_gates: boolean,
};
export type RelatedDealData = {
id: string,
company_id: string | null,
primary_contact_id: string | null,
pipeline_id: string,
pipeline_name: string | null,
stage_id: string,
stage_name: string | null,
stage_type: App.Modules.Crm.Pipelines.Enums.PipelineStageTypeEnum | null,
owner_id: string,
owner_name: string | null,
account_manager_id: string | null,
account_manager_name: string | null,
title: string,
amount_cents: number,
currency: string,
expected_close_date: string | null,
won_at: string | null,
lost_at: string | null,
updated_at: string,
win_probability: number | null,
effective_win_probability: number,
};
export type SyncDealContactsData = {
contacts: App.Modules.Crm.Deals.Data.DealStakeholderInputData[],
};
export type UpdateDealData = {
expected_version: number,
company_id: undefined | string | null,
primary_contact_id: undefined | string | null,
stage_id: undefined | string,
account_manager_id: undefined | string | null,
title: undefined | string,
amount_cents: undefined | number,
currency: undefined | string,
expected_close_date: undefined | string | null,
win_probability: undefined | number | null,
lost_reason: undefined | string | null,
custom_fields: Record<string, any> | undefined,
override_gates: boolean,
};
}
namespace Enums {
export type DealStakeholderRoleEnum = 'decision_maker' | 'champion' | 'billing' | 'technical_buyer' | 'influencer';
}
}
namespace LeadForms {
namespace Data {
export type LeadFormData = {
id: string,
name: string,
slug: string,
description: string | null,
provider: App.Modules.Crm.LeadForms.Enums.LeadFormProviderEnum,
is_active: boolean,
default_owner_id: string,
default_owner_name: string | null,
default_owner_email: string | null,
default_source: App.Modules.Crm.Leads.Enums.LeadSourceEnum,
success_message: string,
allowed_origins: string[],
field_schema: App.Modules.Crm.LeadForms.Data.LeadFormFieldData[],
typeform_field_mapping: Record<string, string>,
has_webhook_secret: boolean,
webhook_secret_preview: string | null,
hosted_url: string,
public_api_url: string,
typeform_webhook_url: string,
submission_count: number,
last_submitted_at: string | null,
created_at: string,
updated_at: string,
revealed_webhook_secret: string | null,
};
export type LeadFormFieldData = {
key: string,
label: string,
type: string,
required: boolean,
placeholder: string | null,
options: string[] | null,
};
export type LeadFormOwnerOptionData = {
id: string,
name: string,
email: string,
job_title: string | null,
roles: string[],
};
export type LeadFormSubmissionData = {
id: string,
lead_form_id: string,
channel: App.Modules.Crm.LeadForms.Enums.LeadFormChannelEnum,
external_event_id: string | null,
status: App.Modules.Crm.LeadForms.Enums.LeadFormSubmissionStatusEnum,
matched_entity_type: string | null,
matched_entity_id: string | null,
created_lead_id: string | null,
created_note_id: string | null,
submitted_email: string | null,
submitted_name: string | null,
error_message: string | null,
created_at: string,
};
export type PublicLeadFormData = {
slug: string,
name: string,
description: string | null,
success_message: string,
field_schema: App.Modules.Crm.LeadForms.Data.LeadFormFieldData[],
};
export type UpsertLeadFormData = {
name: undefined | string,
slug: undefined | string | null,
description: undefined | string | null,
provider: App.Modules.Crm.LeadForms.Enums.LeadFormProviderEnum | undefined,
is_active: undefined | boolean,
default_owner_id: undefined | string,
default_source: App.Modules.Crm.Leads.Enums.LeadSourceEnum | undefined,
success_message: undefined | string | null,
allowed_origins: string[] | undefined,
field_schema: Record<string, any>[] | undefined,
typeform_field_mapping: Record<string, string> | undefined,
};
}
namespace Enums {
export type LeadFormChannelEnum = 'hosted_form' | 'public_api' | 'typeform_webhook';
export type LeadFormProviderEnum = 'custom_form' | 'typeform' | 'both';
export type LeadFormSubmissionStatusEnum = 'created_lead' | 'logged_duplicate_note' | 'ignored_duplicate_event' | 'failed';
}
}
namespace Leads {
namespace Data {
export type CommitLeadImportData = {
rows: App.Modules.Crm.Leads.Data.ImportLeadRowPayloadData[],
};
export type ConvertLeadData = {
company_mode: string,
existing_company_id: string | null,
company_name: string | null,
company_domain: string | null,
is_primary_contact: boolean,
create_deal: boolean,
deal_title: string | null,
pipeline_id: string | null,
stage_id: string | null,
amount_cents: number,
currency: string,
expected_close_date: string | null,
win_probability: number | null,
};
export type ConvertLeadResultData = {
lead: App.Modules.Crm.Leads.Data.LeadDetailData,
company_id: string,
contact_id: string,
deal_id: string | null,
};
export type ImportLeadRowPayloadData = {
first_name: string,
last_name: string,
email: string | null,
phone: string | null,
job_title: string | null,
company_name: string | null,
website: string | null,
source: string,
estimated_value_cents: number | null,
currency: string,
custom_fields: Record<string, any>,
};
export type ImportLeadRowResultData = {
row_index: number,
full_name: string,
company_name: string | null,
email: string | null,
source: string,
outcome: string,
reason: string | null,
lead_id: string | null,
payload: App.Modules.Crm.Leads.Data.ImportLeadRowPayloadData | null,
};
export type ImportLeadsPreviewData = {
headers: string[],
detected_mapping: Record<string, string | null>,
mappable_fields: string[],
total_rows: number,
ready_count: number,
duplicate_count: number,
invalid_count: number,
rows: App.Modules.Crm.Leads.Data.ImportLeadRowResultData[],
};
export type ImportLeadsResultData = {
dry_run: boolean,
total_rows: number,
ready_count: number,
inserted_count: number,
duplicate_count: number,
invalid_count: number,
rows: App.Modules.Crm.Leads.Data.ImportLeadRowResultData[],
};
export type LeadDetailData = {
id: string,
owner_id: string,
owner_name: string | null,
first_name: string,
last_name: string,
full_name: string,
email: string | null,
phone: string | null,
job_title: string | null,
company_name: string | null,
website: string | null,
status: App.Modules.Crm.Leads.Enums.LeadStatusEnum,
source: App.Modules.Crm.Leads.Enums.LeadSourceEnum,
estimated_value_cents: number | null,
currency: string,
disqualified_reason: string | null,
converted_at: string | null,
converted_company_id: string | null,
converted_contact_id: string | null,
converted_deal_id: string | null,
custom_fields: Record<string, any>,
created_at: string,
updated_at: string,
has_masked_converted_company: boolean,
has_masked_converted_contact: boolean,
has_masked_converted_deal: boolean,
};
export type LeadFilterData = {
search: string | null,
status: App.Modules.Crm.Leads.Enums.LeadStatusEnum | null,
source: App.Modules.Crm.Leads.Enums.LeadSourceEnum | null,
owner_id: string | null,
custom_fields: Record<string, any> | null,
sort_by: string | null,
sort_dir: string | null,
page: number | null,
per_page: number | null,
};
export type LeadListItemData = {
id: string,
owner_id: string,
owner_name: string | null,
first_name: string,
last_name: string,
full_name: string,
email: string | null,
phone: string | null,
job_title: string | null,
company_name: string | null,
website: string | null,
status: App.Modules.Crm.Leads.Enums.LeadStatusEnum,
source: App.Modules.Crm.Leads.Enums.LeadSourceEnum,
estimated_value_cents: number | null,
currency: string,
converted_at: string | null,
converted_company_id: string | null,
converted_contact_id: string | null,
converted_deal_id: string | null,
custom_fields: Record<string, any>,
created_at: string,
updated_at: string,
};
export type UpsertLeadData = {
first_name: undefined | string,
last_name: undefined | string,
email: undefined | string | null,
phone: undefined | string | null,
job_title: undefined | string | null,
company_name: undefined | string | null,
website: undefined | string | null,
status: App.Modules.Crm.Leads.Enums.LeadStatusEnum | undefined,
source: App.Modules.Crm.Leads.Enums.LeadSourceEnum | undefined,
estimated_value_cents: undefined | number | null,
currency: undefined | string,
disqualified_reason: undefined | string | null,
custom_fields: Record<string, any> | undefined,
};
}
namespace Enums {
export type LeadSourceEnum = 'inbound_web' | 'outbound' | 'referral' | 'event' | 'partner' | 'other';
export type LeadStatusEnum = 'new' | 'contacted' | 'working' | 'qualified' | 'unqualified' | 'converted';
}
}
namespace Notes {
namespace Data {
export type CreateNoteData = {
body_json: Record<string, any>,
targets: App.Modules.Crm.Notes.Data.NoteTargetData[],
is_pinned: boolean,
};
export type NoteData = {
id: string,
author_id: string,
author_name: string | null,
body_json: Record<string, any>,
body_text: string,
is_pinned: boolean,
created_at: string,
updated_at: string,
};
export type NoteTargetData = {
linkable_type: string,
linkable_id: string,
};
export type UpdateNoteData = {
body_json: Record<string, any>,
};
}
}
namespace Overview {
namespace Data {
export type CrmOverviewData = {
open_leads_count: number,
qualified_leads_count: number,
open_pipeline_cents: number,
open_deals_count: number,
weighted_forecast_cents: number,
won_this_month_cents: number,
won_this_month_count: number,
companies_count: number,
contacts_count: number,
pipeline_name: string | null,
stage_breakdown: App.Modules.Crm.Overview.Data.CrmOverviewStageSummaryData[],
recent_leads: App.Modules.Crm.Leads.Data.LeadListItemData[],
closing_soon_deals: App.Modules.Crm.Deals.Data.DealCardData[],
};
export type CrmOverviewStageSummaryData = {
stage_id: string,
stage_name: string,
stage_type: string,
win_probability: number,
deals_count: number,
total_amount_cents: number,
weighted_amount_cents: number,
};
}
}
namespace Pipelines {
namespace Data {
export type PipelineData = {
id: string,
name: string,
slug: string,
department_id: string | null,
is_default: boolean,
is_active: boolean,
sort_order: number,
stages: App.Modules.Crm.Pipelines.Data.PipelineStageData[],
};
export type PipelineStageData = {
id: string,
pipeline_id: string,
name: string,
stage_type: App.Modules.Crm.Pipelines.Enums.PipelineStageTypeEnum,
win_probability: number,
rotting_days: number | null,
required_core_fields: string[],
required_custom_field_ids: string[],
sort_order: number,
};
export type UpsertPipelineData = {
name: undefined | string,
slug: undefined | string | null,
department_id: undefined | string | null,
is_default: undefined | boolean,
is_active: undefined | boolean,
sort_order: undefined | number,
};
export type UpsertPipelineStageData = {
name: undefined | string,
stage_type: App.Modules.Crm.Pipelines.Enums.PipelineStageTypeEnum | undefined,
win_probability: undefined | number,
rotting_days: undefined | number | null,
required_core_fields: string[] | undefined,
required_custom_field_ids: string[] | undefined,
sort_order: undefined | number,
};
}
namespace Enums {
export type PipelineStageTypeEnum = 'open' | 'won' | 'lost';
}
}
namespace Timeline {
namespace Data {
export type ActivityData = {
id: string,
actor_id: string | null,
actor_name: string | null,
activity_type: App.Modules.Crm.Timeline.Enums.ActivityTypeEnum,
source_type: string,
source_id: string,
visibility_mode: string,
summary: string,
metadata: Record<string, any>,
occurred_at: string,
note: App.Modules.Crm.Notes.Data.NoteData | null,
};
export type TimelinePageData = {
items: App.Modules.Crm.Timeline.Data.ActivityData[],
next_cursor: string | null,
has_more: boolean,
};
}
namespace Enums {
export type ActivityTypeEnum = 'note_created' | 'lead_created' | 'lead_converted' | 'deal_created' | 'stage_changed' | 'field_updated';
}
}
}
}
}
