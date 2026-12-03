<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    AlertCircle,
    Check,
    Copy,
    ExternalLink,
    KeyRound,
    Plus,
    RefreshCw,
    Trash2,
    Webhook,
} from 'lucide-vue-next';
import Badge, { type BadgeVariant } from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Input from '@/components/ui/Input.vue';
import { crmApi, extractFirstFieldErrors, ValidationRequestError } from '@/modules/crm/api/crmApi';
import { formatEnumLabel } from '@/modules/crm/utils/formatters';

const props = defineProps<{
    leadForms: App.Modules.Crm.LeadForms.Data.LeadFormData[];
    eligibleOwners: App.Modules.Crm.LeadForms.Data.LeadFormOwnerOptionData[];
    customFieldDefinitions: App.Modules.Crm.CustomFields.Data.CustomFieldDefinitionData[];
    canManage: boolean;
}>();

const emit = defineEmits<{
    'update:leadForms': [forms: App.Modules.Crm.LeadForms.Data.LeadFormData[]];
}>();

const instanceId = useId();
const localForms = ref<App.Modules.Crm.LeadForms.Data.LeadFormData[]>([...props.leadForms]);
const selectedFormId = ref<string>(localForms.value[0]?.id ?? '');
const globalError = ref<string>('');
const copiedKey = ref<string>('');
const revealedSecretBanner = ref<{ formId: string; secret: string } | null>(null);
const rotatingSecret = ref<boolean>(false);

const submissions = ref<App.Modules.Crm.LeadForms.Data.LeadFormSubmissionData[]>([]);
const submissionsLoading = ref<boolean>(false);
const submissionsError = ref<string>('');

const selectedForm = computed(
    () => localForms.value.find((f) => f.id === selectedFormId.value) ?? localForms.value[0] ?? null,
);

const activeLeadCustomFields = computed(() =>
    props.customFieldDefinitions.filter((cf) => cf.entity_type === 'lead' && cf.is_active),
);

const availableTargetOptions = computed(() => {
    const core = [
        { key: 'first_name', label: 'First name' },
        { key: 'last_name', label: 'Last name' },
        { key: 'full_name', label: 'Full name (auto-split)' },
        { key: 'email', label: 'Email' },
        { key: 'phone', label: 'Phone' },
        { key: 'company_name', label: 'Company name' },
        { key: 'job_title', label: 'Job title' },
        { key: 'website', label: 'Website' },
        { key: 'estimated_value', label: 'Estimated value' },
        { key: 'currency', label: 'Currency (3-letter)' },
        { key: 'message', label: 'Message / Inquiry note' },
    ];

    const custom = activeLeadCustomFields.value.map((cf) => ({
        key: `custom_fields.${cf.key}`,
        label: `Custom: ${cf.label}`,
    }));

    return [...core, ...custom];
});

function syncForms(nextForms: App.Modules.Crm.LeadForms.Data.LeadFormData[]): void {
    localForms.value = nextForms;
    emit('update:leadForms', nextForms);
}

async function loadSubmissions(formId: string): Promise<void> {
    if (!formId) {
        submissions.value = [];
        return;
    }

    submissionsLoading.value = true;
    submissionsError.value = '';
    try {
        const res = await crmApi.fetchLeadFormSubmissions(formId, 25);
        submissions.value = res.data;
    } catch (err) {
        submissionsError.value = err instanceof Error ? err.message : 'Unable to load recent submissions.';
    } finally {
        submissionsLoading.value = false;
    }
}

watch(
    () => selectedForm.value?.id ?? '',
    (nextId) => {
        if (nextId) {
            void loadSubmissions(nextId);
        } else {
            submissions.value = [];
        }
    },
    { immediate: true },
);

async function copyText(key: string, value: string): Promise<void> {
    try {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            await navigator.clipboard.writeText(value);
        }
        copiedKey.value = key;
        setTimeout(() => {
            if (copiedKey.value === key) {
                copiedKey.value = '';
            }
        }, 1800);
    } catch {
        // Ignore clipboard denial in headless/sandbox environments.
    }
}

function providerVariant(provider: App.Modules.Crm.LeadForms.Enums.LeadFormProviderEnum): BadgeVariant {
    if (provider === 'both') {
        return 'cobalt';
    }
    if (provider === 'typeform') {
        return 'warning';
    }
    return 'neutral';
}

function providerLabel(provider: App.Modules.Crm.LeadForms.Enums.LeadFormProviderEnum): string {
    if (provider === 'both') {
        return 'Both';
    }
    if (provider === 'typeform') {
        return 'Typeform';
    }
    return 'Custom Form';
}

function submissionStatusVariant(status: App.Modules.Crm.LeadForms.Enums.LeadFormSubmissionStatusEnum): BadgeVariant {
    if (status === 'created_lead') {
        return 'success';
    }
    if (status === 'logged_duplicate_note') {
        return 'warning';
    }
    if (status === 'failed') {
        return 'danger';
    }
    return 'neutral';
}

function submissionStatusLabel(status: App.Modules.Crm.LeadForms.Enums.LeadFormSubmissionStatusEnum): string {
    if (status === 'created_lead') {
        return 'Lead Created';
    }
    if (status === 'logged_duplicate_note') {
        return 'Duplicate Note';
    }
    if (status === 'ignored_duplicate_event') {
        return 'Duplicate Retry';
    }
    return 'Failed';
}

function matchedEntityHref(sub: App.Modules.Crm.LeadForms.Data.LeadFormSubmissionData): string | null {
    if (!sub.matched_entity_id || !sub.matched_entity_type) {
        return null;
    }
    if (sub.matched_entity_type === 'lead') {
        return `/app/crm/leads/${sub.matched_entity_id}`;
    }
    if (sub.matched_entity_type === 'contact') {
        return `/app/crm/contacts/${sub.matched_entity_id}`;
    }
    return null;
}

// Create / Edit Modal
interface EditableFieldRow {
    key: string;
    label: string;
    type: string;
    required: boolean;
    placeholder: string;
    options_text: string;
}

interface EditableTypeformMappingRow {
    ref: string;
    target: string;
}

const formModalOpen = ref<boolean>(false);
const editingFormId = ref<string | null>(null);
const formSaving = ref<boolean>(false);
const formModalError = ref<string>('');
const formFieldErrors = ref<Record<string, string>>({});

const formEditor = ref({
    name: '',
    slug: '',
    description: '',
    provider: 'both' as App.Modules.Crm.LeadForms.Enums.LeadFormProviderEnum,
    is_active: true,
    default_owner_id: '',
    default_source: 'inbound_web' as App.Modules.Crm.Leads.Enums.LeadSourceEnum,
    success_message: 'Thank you — our team will follow up shortly.',
    allowed_origins_text: '',
    fields: [] as EditableFieldRow[],
    typeform_mappings: [] as EditableTypeformMappingRow[],
});

function defaultFieldsForEditor(): EditableFieldRow[] {
    return [
        { key: 'first_name', label: 'First name', type: 'text', required: true, placeholder: 'Alex', options_text: '' },
        { key: 'last_name', label: 'Last name', type: 'text', required: true, placeholder: 'Rivera', options_text: '' },
        { key: 'email', label: 'Work email', type: 'email', required: true, placeholder: 'alex@northwind.internal', options_text: '' },
        { key: 'company_name', label: 'Company name', type: 'text', required: true, placeholder: 'Northwind Logistics', options_text: '' },
        { key: 'job_title', label: 'Job title', type: 'text', required: false, placeholder: 'VP Operations', options_text: '' },
        { key: 'phone', label: 'Phone', type: 'tel', required: false, placeholder: '+1 415 555 0199', options_text: '' },
        { key: 'message', label: 'How can we help?', type: 'textarea', required: false, placeholder: 'Share timeline or project scope.', options_text: '' },
    ];
}

function defaultMappingsForEditor(): EditableTypeformMappingRow[] {
    return [
        { ref: 'first_name', target: 'first_name' },
        { ref: 'last_name', target: 'last_name' },
        { ref: 'email', target: 'email' },
        { ref: 'company_name', target: 'company_name' },
        { ref: 'job_title', target: 'job_title' },
        { ref: 'phone', target: 'phone' },
        { ref: 'message', target: 'message' },
    ];
}

function openCreateForm(): void {
    editingFormId.value = null;
    formModalError.value = '';
    formFieldErrors.value = {};
    formEditor.value = {
        name: '',
        slug: '',
        description: '',
        provider: 'both',
        is_active: true,
        default_owner_id: props.eligibleOwners[0]?.id ?? '',
        default_source: 'inbound_web',
        success_message: 'Thank you — our team will follow up shortly.',
        allowed_origins_text: '',
        fields: defaultFieldsForEditor(),
        typeform_mappings: defaultMappingsForEditor(),
    };
    formModalOpen.value = true;
}

function openEditForm(form: App.Modules.Crm.LeadForms.Data.LeadFormData): void {
    editingFormId.value = form.id;
    formModalError.value = '';
    formFieldErrors.value = {};
    formEditor.value = {
        name: form.name,
        slug: form.slug,
        description: form.description ?? '',
        provider: form.provider,
        is_active: form.is_active,
        default_owner_id: form.default_owner_id,
        default_source: form.default_source,
        success_message: form.success_message,
        allowed_origins_text: form.allowed_origins.join(', '),
        fields: form.field_schema.map((f) => ({
            key: f.key,
            label: f.label,
            type: f.type,
            required: f.required,
            placeholder: f.placeholder ?? '',
            options_text: Array.isArray(f.options) ? f.options.join(', ') : '',
        })),
        typeform_mappings: Object.entries(form.typeform_field_mapping).map(([refKey, target]) => ({
            ref: refKey,
            target,
        })),
    };
    formModalOpen.value = true;
}

function addFieldRow(): void {
    const used = new Set(formEditor.value.fields.map((f) => f.key));
    const nextTarget = availableTargetOptions.value.find((opt) => !used.has(opt.key)) ?? availableTargetOptions.value[0];
    formEditor.value.fields.push({
        key: nextTarget?.key ?? 'message',
        label: nextTarget?.label.replace(/^Custom:\s*/, '') ?? 'Field',
        type: nextTarget?.key === 'email' ? 'email' : nextTarget?.key === 'message' ? 'textarea' : 'text',
        required: false,
        placeholder: '',
        options_text: '',
    });
}

function removeFieldRow(index: number): void {
    formEditor.value.fields.splice(index, 1);
}

function addMappingRow(): void {
    formEditor.value.typeform_mappings.push({
        ref: '',
        target: 'email',
    });
}

function removeMappingRow(index: number): void {
    formEditor.value.typeform_mappings.splice(index, 1);
}

async function handleSaveForm(): Promise<void> {
    if (!props.canManage || formSaving.value) {
        return;
    }

    formSaving.value = true;
    formModalError.value = '';
    formFieldErrors.value = {};

    const allowedOrigins = formEditor.value.allowed_origins_text
        .split(/[\n,]/)
        .map((s) => s.trim())
        .filter(Boolean);

    const fieldSchema = formEditor.value.provider === 'typeform'
        ? []
        : formEditor.value.fields.map((f) => ({
              key: f.key,
              label: f.label.trim(),
              type: f.type,
              required: f.required,
              placeholder: f.placeholder.trim() || null,
              options:
                  f.type === 'select' || f.type === 'multi_select'
                      ? f.options_text
                            .split(',')
                            .map((opt) => opt.trim())
                            .filter(Boolean)
                      : null,
          }));

    const typeformMapping: Record<string, string> = {};
    if (formEditor.value.provider !== 'custom_form') {
        for (const row of formEditor.value.typeform_mappings) {
            const cleanRef = row.ref.trim();
            const cleanTarget = row.target.trim();
            if (cleanRef && cleanTarget) {
                typeformMapping[cleanRef] = cleanTarget;
            }
        }
    }

    const payload: App.Modules.Crm.LeadForms.Data.UpsertLeadFormData = {
        name: formEditor.value.name.trim(),
        slug: formEditor.value.slug.trim() || null,
        description: formEditor.value.description.trim() || null,
        provider: formEditor.value.provider,
        is_active: formEditor.value.is_active,
        default_owner_id: formEditor.value.default_owner_id,
        default_source: formEditor.value.default_source,
        success_message: formEditor.value.success_message.trim() || null,
        allowed_origins: allowedOrigins,
        field_schema: fieldSchema,
        typeform_field_mapping: typeformMapping,
    };

    try {
        if (editingFormId.value) {
            const updated = await crmApi.updateLeadForm(editingFormId.value, payload);
            syncForms(localForms.value.map((f) => (f.id === updated.id ? updated : f)));
            selectedFormId.value = updated.id;
            if (updated.revealed_webhook_secret) {
                revealedSecretBanner.value = { formId: updated.id, secret: updated.revealed_webhook_secret };
            }
        } else {
            const created = await crmApi.createLeadForm(payload);
            syncForms([created, ...localForms.value]);
            selectedFormId.value = created.id;
            if (created.revealed_webhook_secret) {
                revealedSecretBanner.value = { formId: created.id, secret: created.revealed_webhook_secret };
            }
        }
        formModalOpen.value = false;
    } catch (err) {
        if (err instanceof ValidationRequestError) {
            formFieldErrors.value = extractFirstFieldErrors(err.errors);
            formModalError.value = err.message;
        } else {
            formModalError.value = err instanceof Error ? err.message : 'Unable to save lead form.';
        }
    } finally {
        formSaving.value = false;
    }
}

async function handleRotateSecret(form: App.Modules.Crm.LeadForms.Data.LeadFormData): Promise<void> {
    if (!props.canManage || rotatingSecret.value) {
        return;
    }

    rotatingSecret.value = true;
    globalError.value = '';

    try {
        const updated = await crmApi.rotateLeadFormSecret(form.id);
        syncForms(localForms.value.map((f) => (f.id === updated.id ? updated : f)));
        if (updated.revealed_webhook_secret) {
            revealedSecretBanner.value = { formId: updated.id, secret: updated.revealed_webhook_secret };
        }
    } catch (err) {
        globalError.value = err instanceof Error ? err.message : 'Unable to rotate webhook secret.';
    } finally {
        rotatingSecret.value = false;
    }
}

async function handleDeleteForm(form: App.Modules.Crm.LeadForms.Data.LeadFormData): Promise<void> {
    if (!props.canManage) {
        return;
    }

    globalError.value = '';
    try {
        await crmApi.deleteLeadForm(form.id);
        const remaining = localForms.value.filter((f) => f.id !== form.id);
        syncForms(remaining);
        if (selectedFormId.value === form.id) {
            selectedFormId.value = remaining[0]?.id ?? '';
        }
    } catch (err) {
        globalError.value = err instanceof Error ? err.message : 'Unable to delete lead form.';
    }
}

const showCustomFormConfig = computed(() => formEditor.value.provider !== 'typeform');
const showTypeformConfig = computed(() => formEditor.value.provider !== 'custom_form');
</script>

<template>
    <div class="space-y-4">
        <div
            v-if="globalError"
            role="alert"
            class="flex items-center gap-2 rounded-[6px] border border-status-danger/30 bg-status-danger/10 px-3 py-2 text-[12px] text-status-danger"
        >
            <AlertCircle class="h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ globalError }}</span>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <!-- Left Pane: Lead Forms Directory -->
            <aside class="lg:col-span-4 rounded-[8px] border border-default bg-surface overflow-hidden">
                <div class="flex items-center justify-between border-b border-default bg-subtle px-3.5 py-2.5">
                    <h3 class="text-[13px] font-semibold text-primary">Lead Intake Forms</h3>
                    <Button
                        v-if="props.canManage"
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="openCreateForm"
                    >
                        <Plus class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                        <span>New Form</span>
                    </Button>
                </div>

                <div v-if="localForms.length === 0" class="px-4 py-8 text-center">
                    <Webhook class="mx-auto h-6 w-6 text-muted" :stroke-width="1.5" aria-hidden="true" />
                    <p class="mt-2 text-[13px] font-medium text-primary">No lead intake forms yet</p>
                    <p class="mt-1 text-[12px] text-secondary">
                        Create a form to capture inbound leads from Typeform webhooks or custom web forms.
                    </p>
                </div>

                <ul v-else class="divide-y divide-default">
                    <li
                        v-for="form in localForms"
                        :key="form.id"
                        :class="[
                            'px-3.5 py-2.5 transition-colors',
                            selectedForm?.id === form.id ? 'bg-accent-primary/5' : 'hover:bg-subtle/60',
                        ]"
                    >
                        <button
                            type="button"
                            class="w-full text-left cursor-pointer"
                            @click="selectedFormId = form.id"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate text-[13px] font-medium text-primary">{{ form.name }}</span>
                                <span class="font-mono text-[11px] tabular-nums text-secondary">
                                    {{ form.submission_count }}
                                </span>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                <Badge :variant="providerVariant(form.provider)">
                                    {{ providerLabel(form.provider) }}
                                </Badge>
                                <Badge :variant="form.is_active ? 'success' : 'neutral'">
                                    {{ form.is_active ? 'Active' : 'Inactive' }}
                                </Badge>
                            </div>
                            <p class="mt-1 truncate text-[11px] text-secondary">
                                Owner: {{ form.default_owner_name ?? 'Unassigned' }}
                            </p>
                        </button>
                    </li>
                </ul>
            </aside>

            <!-- Right Pane: Endpoints, Secret, Mapping & Submissions -->
            <section class="lg:col-span-8 rounded-[8px] border border-default bg-surface overflow-hidden">
                <div v-if="!selectedForm" class="px-6 py-12 text-center">
                    <p class="text-[13px] font-medium text-primary">Select a lead form</p>
                    <p class="mt-1 text-[12px] text-secondary">
                        Choose a form on the left or create a new one to view its endpoints and recent submissions.
                    </p>
                </div>

                <template v-else>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-default bg-subtle px-4 py-2.5">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h3 class="truncate text-[14px] font-semibold text-primary">
                                    {{ selectedForm.name }}
                                </h3>
                                <Badge :variant="selectedForm.is_active ? 'success' : 'neutral'">
                                    {{ selectedForm.is_active ? 'Active' : 'Inactive' }}
                                </Badge>
                            </div>
                            <p class="text-[11px] text-secondary">
                                Owner: <span class="font-medium text-primary">{{ selectedForm.default_owner_name }}</span>
                                · Source: <span class="font-mono">{{ selectedForm.default_source }}</span>
                                · Duplicate submissions log Notes on existing Leads/Contacts
                            </p>
                        </div>

                        <div v-if="props.canManage" class="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="openEditForm(selectedForm)"
                            >
                                Edit Form
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="text-status-danger hover:bg-status-danger/10"
                                :aria-label="`Delete ${selectedForm.name}`"
                                @click="handleDeleteForm(selectedForm)"
                            >
                                <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" aria-hidden="true" />
                            </Button>
                        </div>
                    </div>

                    <div class="space-y-4 p-4">
                        <!-- One-time Webhook Secret Banner -->
                        <div
                            v-if="revealedSecretBanner && revealedSecretBanner.formId === selectedForm.id"
                            role="status"
                            class="rounded-[6px] border border-status-warning/40 bg-status-warning/10 p-3"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-[12px] font-semibold text-primary">
                                        Typeform Signing Secret (shown once)
                                    </p>
                                    <p class="mt-0.5 text-[11px] text-secondary">
                                        Paste this secret into Typeform → Connect → Webhooks → Secret so incoming payloads pass HMAC-SHA256 verification.
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    @click="copyText('revealed-secret', revealedSecretBanner.secret)"
                                >
                                    <Check v-if="copiedKey === 'revealed-secret'" class="h-3.5 w-3.5 text-status-success" :stroke-width="1.75" />
                                    <Copy v-else class="h-3.5 w-3.5" :stroke-width="1.75" />
                                    <span>{{ copiedKey === 'revealed-secret' ? 'Copied' : 'Copy Secret' }}</span>
                                </Button>
                            </div>
                            <code class="mt-2 block break-all rounded-[4px] border border-default bg-surface px-2.5 py-1.5 font-mono text-[12px] text-primary">
                                {{ revealedSecretBanner.secret }}
                            </code>
                        </div>

                        <!-- Integration Endpoints -->
                        <div class="space-y-2.5">
                            <h4 class="text-[12px] font-semibold uppercase tracking-[0.04em] text-secondary">
                                Integration Endpoints
                            </h4>

                            <div
                                v-if="selectedForm.provider !== 'typeform'"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-[6px] border border-default bg-subtle/50 px-3 py-2"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="text-[11px] font-medium text-secondary">Hosted Public Form URL</p>
                                    <p class="truncate font-mono text-[12px] text-primary">{{ selectedForm.hosted_url }}</p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="copyText('hosted-url', selectedForm.hosted_url)"
                                    >
                                        <Check v-if="copiedKey === 'hosted-url'" class="h-3.5 w-3.5 text-status-success" :stroke-width="1.75" />
                                        <Copy v-else class="h-3.5 w-3.5" :stroke-width="1.75" />
                                        <span>{{ copiedKey === 'hosted-url' ? 'Copied' : 'Copy' }}</span>
                                    </Button>
                                    <a
                                        :href="selectedForm.hosted_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex h-7 items-center gap-1 rounded-[6px] border border-default bg-surface px-2.5 text-[12px] font-medium text-primary hover:bg-subtle"
                                    >
                                        <span>Open</span>
                                        <ExternalLink class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
                                    </a>
                                </div>
                            </div>

                            <div
                                v-if="selectedForm.provider !== 'typeform'"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-[6px] border border-default bg-subtle/50 px-3 py-2"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="text-[11px] font-medium text-secondary">Public Headless JSON Endpoint (POST)</p>
                                    <p class="truncate font-mono text-[12px] text-primary">{{ selectedForm.public_api_url }}</p>
                                </div>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    @click="copyText('public-api', selectedForm.public_api_url)"
                                >
                                    <Check v-if="copiedKey === 'public-api'" class="h-3.5 w-3.5 text-status-success" :stroke-width="1.75" />
                                    <Copy v-else class="h-3.5 w-3.5" :stroke-width="1.75" />
                                    <span>{{ copiedKey === 'public-api' ? 'Copied' : 'Copy' }}</span>
                                </Button>
                            </div>

                            <div
                                v-if="selectedForm.provider !== 'custom_form'"
                                class="space-y-2 rounded-[6px] border border-default bg-subtle/50 px-3 py-2"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[11px] font-medium text-secondary">Typeform Webhook URL (POST)</p>
                                        <p class="truncate font-mono text-[12px] text-primary">{{ selectedForm.typeform_webhook_url }}</p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="copyText('typeform-url', selectedForm.typeform_webhook_url)"
                                    >
                                        <Check v-if="copiedKey === 'typeform-url'" class="h-3.5 w-3.5 text-status-success" :stroke-width="1.75" />
                                        <Copy v-else class="h-3.5 w-3.5" :stroke-width="1.75" />
                                        <span>{{ copiedKey === 'typeform-url' ? 'Copied' : 'Copy' }}</span>
                                    </Button>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-default pt-2">
                                    <div class="flex items-center gap-2 text-[12px]">
                                        <KeyRound class="h-3.5 w-3.5 text-secondary" :stroke-width="1.75" aria-hidden="true" />
                                        <span class="text-secondary">Signing Secret:</span>
                                        <code class="font-mono text-primary">
                                            {{ selectedForm.webhook_secret_preview ?? 'Not generated' }}
                                        </code>
                                    </div>
                                    <Button
                                        v-if="props.canManage"
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        :loading="rotatingSecret"
                                        @click="handleRotateSecret(selectedForm)"
                                    >
                                        <RefreshCw class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
                                        <span>Rotate Secret</span>
                                    </Button>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Submissions Table -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <h4 class="text-[12px] font-semibold uppercase tracking-[0.04em] text-secondary">
                                    Recent Submissions
                                </h4>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :disabled="submissionsLoading"
                                    @click="loadSubmissions(selectedForm.id)"
                                >
                                    <RefreshCw class="h-3 w-3" :stroke-width="1.75" aria-hidden="true" />
                                    <span>Refresh</span>
                                </Button>
                            </div>

                            <div
                                v-if="submissionsError"
                                role="alert"
                                class="rounded-[6px] border border-status-danger/30 bg-status-danger/10 px-3 py-2 text-[12px] text-status-danger"
                            >
                                {{ submissionsError }}
                            </div>

                            <div v-else-if="submissionsLoading" class="rounded-[6px] border border-default px-3 py-6 text-center text-[12px] text-secondary">
                                Loading recent submissions...
                            </div>

                            <div v-else-if="submissions.length === 0" class="rounded-[6px] border border-default px-3 py-6 text-center text-[12px] text-secondary">
                                No submissions logged for this form yet.
                            </div>

                            <div v-else class="overflow-x-auto rounded-[6px] border border-default">
                                <table class="w-full border-collapse text-left text-[12px]">
                                    <thead>
                                        <tr class="border-b border-default bg-subtle text-[11px] font-medium text-secondary">
                                            <th class="px-3 py-2">Prospect</th>
                                            <th class="px-3 py-2">Channel</th>
                                            <th class="px-3 py-2">Outcome</th>
                                            <th class="px-3 py-2">Record</th>
                                            <th class="px-3 py-2 text-right">Received</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-default">
                                        <tr v-for="sub in submissions" :key="sub.id" class="hover:bg-subtle/40">
                                            <td class="max-w-[200px] px-3 py-2">
                                                <div class="truncate font-medium text-primary">
                                                    {{ sub.submitted_name || '(Unnamed)' }}
                                                </div>
                                                <div class="truncate font-mono text-[11px] text-secondary">
                                                    {{ sub.submitted_email || sub.error_message || '—' }}
                                                </div>
                                            </td>
                                            <td class="px-3 py-2 font-mono text-[11px] text-secondary">
                                                {{ formatEnumLabel(sub.channel) }}
                                            </td>
                                            <td class="px-3 py-2">
                                                <Badge :variant="submissionStatusVariant(sub.status)">
                                                    {{ submissionStatusLabel(sub.status) }}
                                                </Badge>
                                            </td>
                                            <td class="px-3 py-2">
                                                <Link
                                                    v-if="matchedEntityHref(sub)"
                                                    :href="matchedEntityHref(sub)!"
                                                    class="font-medium text-accent-primary hover:underline"
                                                >
                                                    View {{ sub.matched_entity_type }}
                                                </Link>
                                                <span v-else class="text-muted">—</span>
                                            </td>
                                            <td class="px-3 py-2 text-right font-mono text-[11px] tabular-nums text-secondary">
                                                {{ new Date(sub.created_at).toLocaleString() }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </template>
            </section>
        </div>

        <!-- Create / Edit Lead Form Dialog -->
        <Dialog
            :open="formModalOpen"
            :title="editingFormId ? 'Edit Lead Intake Form' : 'New Lead Intake Form'"
            description="Configure Typeform webhook mapping or custom hosted/API fields. All leads enter as New and assign to the selected owner."
            max-width-class="max-w-2xl"
            @update:open="formModalOpen = $event"
        >
            <form class="max-h-[75vh] space-y-4 overflow-y-auto pr-1" @submit.prevent="handleSaveForm">
                <div
                    v-if="formModalError"
                    role="alert"
                    class="rounded-[6px] border border-status-danger/30 bg-status-danger/10 px-3 py-2 text-[12px] text-status-danger"
                >
                    {{ formModalError }}
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label :for="`${instanceId}-name`" class="mb-1 block text-[12px] font-medium text-primary">
                            Form Name <span class="text-status-danger">*</span>
                        </label>
                        <Input
                            :id="`${instanceId}-name`"
                            v-model="formEditor.name"
                            placeholder="Website Demo Request"
                            required
                            :error-message="formFieldErrors.name"
                        />
                    </div>

                    <div>
                        <label :for="`${instanceId}-slug`" class="mb-1 block text-[12px] font-medium text-primary">
                            URL Slug
                        </label>
                        <Input
                            :id="`${instanceId}-slug`"
                            v-model="formEditor.slug"
                            placeholder="website-demo-request"
                            :spellcheck="false"
                            :error-message="formFieldErrors.slug"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label :for="`${instanceId}-provider`" class="mb-1 block text-[12px] font-medium text-primary">
                            Intake Channel <span class="text-status-danger">*</span>
                        </label>
                        <select
                            :id="`${instanceId}-provider`"
                            v-model="formEditor.provider"
                            class="h-8 w-full rounded-[6px] border border-default bg-surface px-2.5 text-[13px] text-primary focus-visible:outline-2 focus-visible:outline-accent-primary"
                        >
                            <option value="both">Both (Custom Form + Typeform)</option>
                            <option value="custom_form">Custom Form &amp; JSON API only</option>
                            <option value="typeform">Typeform Webhook only</option>
                        </select>
                    </div>

                    <div>
                        <label :for="`${instanceId}-owner`" class="mb-1 block text-[12px] font-medium text-primary">
                            Assigned Owner (Manager) <span class="text-status-danger">*</span>
                        </label>
                        <select
                            :id="`${instanceId}-owner`"
                            v-model="formEditor.default_owner_id"
                            required
                            :aria-invalid="formFieldErrors.default_owner_id ? 'true' : 'false'"
                            class="h-8 w-full rounded-[6px] border border-default bg-surface px-2.5 text-[13px] text-primary focus-visible:outline-2 focus-visible:outline-accent-primary"
                        >
                            <option value="" disabled>Select active manager/rep...</option>
                            <option v-for="owner in props.eligibleOwners" :key="owner.id" :value="owner.id">
                                {{ owner.name }} — {{ owner.job_title || owner.roles.join(', ') }}
                            </option>
                        </select>
                        <p v-if="formFieldErrors.default_owner_id" role="alert" class="mt-1 text-[12px] text-status-danger">
                            {{ formFieldErrors.default_owner_id }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label :for="`${instanceId}-source`" class="mb-1 block text-[12px] font-medium text-primary">
                            Default Lead Source
                        </label>
                        <select
                            :id="`${instanceId}-source`"
                            v-model="formEditor.default_source"
                            class="h-8 w-full rounded-[6px] border border-default bg-surface px-2.5 text-[13px] text-primary focus-visible:outline-2 focus-visible:outline-accent-primary"
                        >
                            <option value="inbound_web">Inbound Web</option>
                            <option value="outbound">Outbound</option>
                            <option value="referral">Referral</option>
                            <option value="event">Event</option>
                            <option value="partner">Partner</option>
                            <option value="other">Other</option>
                        </select>
                    </div>

                    <div class="flex items-end pb-1.5">
                        <label class="inline-flex cursor-pointer items-center gap-2 text-[13px] text-primary">
                            <input
                                v-model="formEditor.is_active"
                                type="checkbox"
                                class="h-4 w-4 rounded border-default accent-accent-primary"
                            />
                            <span>Form is active and accepting submissions</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label :for="`${instanceId}-description`" class="mb-1 block text-[12px] font-medium text-primary">
                        Public Subtitle / Description
                    </label>
                    <Input
                        :id="`${instanceId}-description`"
                        v-model="formEditor.description"
                        placeholder="Share your contact details and project scope."
                    />
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label :for="`${instanceId}-success-msg`" class="mb-1 block text-[12px] font-medium text-primary">
                            Confirmation Message
                        </label>
                        <Input
                            :id="`${instanceId}-success-msg`"
                            v-model="formEditor.success_message"
                            placeholder="Thank you — our team will follow up shortly."
                        />
                    </div>

                    <div v-if="showCustomFormConfig">
                        <label :for="`${instanceId}-origins`" class="mb-1 block text-[12px] font-medium text-primary">
                            Allowed CORS Origins (Public API)
                        </label>
                        <Input
                            :id="`${instanceId}-origins`"
                            v-model="formEditor.allowed_origins_text"
                            placeholder="https://marketing.company.com, *"
                            :spellcheck="false"
                            :error-message="formFieldErrors['allowed_origins.0']"
                        />
                    </div>
                </div>

                <!-- Custom Form Fields Schema -->
                <div v-if="showCustomFormConfig" class="space-y-2 rounded-[6px] border border-default bg-subtle/40 p-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h5 class="text-[12px] font-semibold text-primary">Custom Form Fields</h5>
                            <p class="text-[11px] text-secondary">
                                Rendered on `/forms/{{ formEditor.slug || 'slug' }}` and validated on the public JSON API.
                            </p>
                        </div>
                        <Button type="button" variant="secondary" size="sm" @click="addFieldRow">
                            <Plus class="h-3 w-3" :stroke-width="1.75" />
                            <span>Add Field</span>
                        </Button>
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="(field, idx) in formEditor.fields"
                            :key="idx"
                            class="grid grid-cols-12 items-center gap-2 rounded-[6px] border border-default bg-surface p-2"
                        >
                            <select
                                v-model="field.key"
                                aria-label="Target CRM field"
                                class="col-span-4 h-7 rounded-[4px] border border-default bg-surface px-1.5 text-[12px] text-primary"
                            >
                                <option v-for="opt in availableTargetOptions" :key="opt.key" :value="opt.key">
                                    {{ opt.label }}
                                </option>
                            </select>
                            <input
                                v-model="field.label"
                                type="text"
                                placeholder="Field label"
                                aria-label="Field label"
                                class="col-span-3 h-7 rounded-[4px] border border-default bg-surface px-2 text-[12px] text-primary"
                            />
                            <select
                                v-model="field.type"
                                aria-label="Field input type"
                                class="col-span-2 h-7 rounded-[4px] border border-default bg-surface px-1.5 text-[12px] text-primary"
                            >
                                <option value="text">Text</option>
                                <option value="email">Email</option>
                                <option value="tel">Phone</option>
                                <option value="url">URL</option>
                                <option value="textarea">Textarea</option>
                                <option value="number">Number</option>
                                <option value="select">Select</option>
                                <option value="boolean">Checkbox</option>
                            </select>
                            <label class="col-span-2 inline-flex items-center gap-1 text-[11px] text-secondary">
                                <input v-model="field.required" type="checkbox" class="accent-accent-primary" />
                                <span>Req</span>
                            </label>
                            <button
                                type="button"
                                aria-label="Remove field"
                                class="col-span-1 inline-flex h-7 items-center justify-center rounded text-secondary hover:bg-subtle hover:text-status-danger"
                                @click="removeFieldRow(idx)"
                            >
                                <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" />
                            </button>
                            <input
                                v-if="field.type === 'select' || field.type === 'multi_select'"
                                v-model="field.options_text"
                                type="text"
                                placeholder="Comma-separated options (e.g. Starter, Growth, Enterprise)"
                                aria-label="Field options"
                                class="col-span-12 h-7 rounded-[4px] border border-default bg-surface px-2 text-[12px] text-primary"
                            />
                        </div>
                    </div>
                </div>

                <!-- Typeform Field Mapping -->
                <div v-if="showTypeformConfig" class="space-y-2 rounded-[6px] border border-default bg-subtle/40 p-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h5 class="text-[12px] font-semibold text-primary">Typeform Field Mapping</h5>
                            <p class="text-[11px] text-secondary">
                                Map Typeform question <code class="font-mono">ref</code> or <code class="font-mono">id</code> keys to CRM Lead fields. Unmapped answers are attached as Notes.
                            </p>
                        </div>
                        <Button type="button" variant="secondary" size="sm" @click="addMappingRow">
                            <Plus class="h-3 w-3" :stroke-width="1.75" />
                            <span>Add Mapping</span>
                        </Button>
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="(row, idx) in formEditor.typeform_mappings"
                            :key="idx"
                            class="grid grid-cols-12 items-center gap-2"
                        >
                            <input
                                v-model="row.ref"
                                type="text"
                                placeholder="Typeform field ref (e.g. work_email)"
                                aria-label="Typeform field ref"
                                spellcheck="false"
                                class="col-span-5 h-7 rounded-[4px] border border-default bg-surface px-2 font-mono text-[12px] text-primary"
                            />
                            <span class="col-span-1 text-center text-[11px] text-muted">→</span>
                            <select
                                v-model="row.target"
                                aria-label="CRM target field"
                                class="col-span-5 h-7 rounded-[4px] border border-default bg-surface px-1.5 text-[12px] text-primary"
                            >
                                <option v-for="opt in availableTargetOptions" :key="opt.key" :value="opt.key">
                                    {{ opt.label }}
                                </option>
                            </select>
                            <button
                                type="button"
                                aria-label="Remove mapping"
                                class="col-span-1 inline-flex h-7 items-center justify-center rounded text-secondary hover:bg-subtle hover:text-status-danger"
                                @click="removeMappingRow(idx)"
                            >
                                <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" />
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-default pt-3">
                    <Button type="button" variant="secondary" @click="formModalOpen = false">
                        Cancel
                    </Button>
                    <Button type="submit" variant="primary" :loading="formSaving">
                        {{ editingFormId ? 'Save Changes' : 'Create Lead Form' }}
                    </Button>
                </div>
            </form>
        </Dialog>
    </div>
</template>
