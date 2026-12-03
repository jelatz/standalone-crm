<script setup lang="ts">
import { computed, nextTick, reactive, ref, useId } from 'vue';
import { Head } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2 } from 'lucide-vue-next';
import Button from '@/components/ui/Button.vue';
import { crmApi, extractFirstFieldErrors, ValidationRequestError } from '@/modules/crm/api/crmApi';
import { useAccessibleFormValidation } from '@/utils/formAccessibility';

defineOptions({
    layout: () => null,
});

const props = defineProps<{
    form: App.Modules.Crm.LeadForms.Data.PublicLeadFormData;
}>();

const instanceId = useId();
const formRef = ref<HTMLFormElement | null>(null);
const submitting = ref<boolean>(false);
const submittedMessage = ref<string>('');
const submitError = ref<string>('');
const fieldErrors = ref<Record<string, string>>({});
const honeypot = ref<string>('');

const values = reactive<Record<string, unknown>>({});

for (const field of props.form.field_schema) {
    const inputKey = field.key.replace('.', '__');
    values[inputKey] = field.type === 'boolean' ? false : '';
}

useAccessibleFormValidation(formRef);

function inputKeyFor(fieldKey: string): string {
    return fieldKey.replace('.', '__');
}

function controlIdFor(fieldKey: string): string {
    return `${instanceId}-${inputKeyFor(fieldKey)}`;
}

function errorIdFor(fieldKey: string): string {
    return `${controlIdFor(fieldKey)}-error`;
}

function autocompleteFor(field: App.Modules.Crm.LeadForms.Data.LeadFormFieldData): string | undefined {
    switch (field.key) {
        case 'first_name':
            return 'given-name';
        case 'last_name':
            return 'family-name';
        case 'full_name':
            return 'name';
        case 'email':
            return 'email';
        case 'phone':
            return 'tel';
        case 'company_name':
            return 'organization';
        case 'job_title':
            return 'organization-title';
        case 'website':
            return 'url';
        default:
            return undefined;
    }
}

function isIdentifierField(field: App.Modules.Crm.LeadForms.Data.LeadFormFieldData): boolean {
    return field.type === 'email' || field.type === 'url' || field.key === 'email' || field.key === 'website';
}

function clearFieldError(fieldKey: string): void {
    const inputKey = inputKeyFor(fieldKey);
    if (fieldErrors.value[inputKey]) {
        const next = { ...fieldErrors.value };
        delete next[inputKey];
        fieldErrors.value = next;
    }
}

async function handleSubmit(): Promise<void> {
    if (submitting.value) {
        return;
    }

    const formEl = formRef.value;
    if (formEl && !formEl.checkValidity()) {
        formEl.reportValidity();
        const firstInvalid = formEl.querySelector<HTMLElement>(':invalid');
        firstInvalid?.focus();
        return;
    }

    submitting.value = true;
    submitError.value = '';
    fieldErrors.value = {};

    const payload: Record<string, unknown> = {
        _hp_website: honeypot.value,
    };

    for (const field of props.form.field_schema) {
        const inputKey = inputKeyFor(field.key);
        payload[inputKey] = values[inputKey];
    }

    try {
        const res = await crmApi.submitPublicLeadForm(props.form.slug, payload);
        submittedMessage.value = res.message || props.form.success_message;
    } catch (err) {
        if (err instanceof ValidationRequestError) {
            fieldErrors.value = extractFirstFieldErrors(err.errors);
            submitError.value = err.message || 'Please review the highlighted fields.';
            await nextTick();
            const firstErrorKey = Object.keys(fieldErrors.value)[0];
            if (firstErrorKey && formRef.value) {
                const target = formRef.value.querySelector<HTMLElement>(`[name="${firstErrorKey}"]`);
                target?.focus();
            }
        } else {
            submitError.value = err instanceof Error ? err.message : 'Unable to submit form. Please try again.';
        }
    } finally {
        submitting.value = false;
    }
}

const hasFields = computed(() => props.form.field_schema.length > 0);
</script>

<template>
    <Head :title="props.form.name" />

    <div class="min-h-screen bg-canvas px-4 py-10 text-primary">
        <main class="mx-auto w-full max-w-[560px]">
            <!-- Minimal Header -->
            <div class="mb-5 flex items-center gap-2.5">
                <span
                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-[6px] border border-default bg-surface font-mono text-[12px] font-semibold text-primary"
                    aria-hidden="true"
                >
                    C
                </span>
                <span class="text-[13px] font-semibold tracking-[-0.01em] text-secondary">
                    Standalone CRM
                </span>
            </div>

            <!-- Form Card -->
            <section class="rounded-[8px] border border-default bg-surface p-6">
                <header class="border-b border-default pb-4">
                    <h1 class="text-[18px] font-semibold leading-6 tracking-[-0.02em] text-primary">
                        {{ props.form.name }}
                    </h1>
                    <p v-if="props.form.description" class="mt-1 text-[13px] leading-5 text-secondary">
                        {{ props.form.description }}
                    </p>
                </header>

                <!-- Submitted State -->
                <div
                    v-if="submittedMessage"
                    role="status"
                    aria-live="polite"
                    class="mt-5 flex items-start gap-2.5 rounded-[6px] border border-status-success/30 bg-status-success/10 p-4 text-[13px] text-primary"
                >
                    <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-status-success" :stroke-width="1.75" aria-hidden="true" />
                    <div>
                        <p class="font-medium">Inquiry received</p>
                        <p class="mt-0.5 text-secondary">{{ submittedMessage }}</p>
                    </div>
                </div>

                <!-- Form Controls -->
                <form
                    v-else
                    ref="formRef"
                    method="POST"
                    :action="`/forms/${props.form.slug}`"
                    class="mt-5 space-y-4"
                    novalidate
                    @submit.prevent="handleSubmit"
                >
                    <!-- Visually hidden honeypot field -->
                    <div class="sr-only" aria-hidden="true">
                        <label :for="`${instanceId}-hp`">Leave this field empty</label>
                        <input
                            :id="`${instanceId}-hp`"
                            v-model="honeypot"
                            name="_hp_website"
                            type="text"
                            tabindex="-1"
                            autocomplete="off"
                        />
                    </div>

                    <div
                        v-if="submitError"
                        role="alert"
                        class="flex items-start gap-2 rounded-[6px] border border-status-danger/30 bg-status-danger/10 px-3 py-2 text-[12px] text-status-danger"
                    >
                        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
                        <span>{{ submitError }}</span>
                    </div>

                    <div v-if="!hasFields" class="py-4 text-[13px] text-secondary">
                        This form has no fields configured yet.
                    </div>

                    <div
                        v-for="field in props.form.field_schema"
                        :key="field.key"
                        class="space-y-1.5"
                    >
                        <template v-if="field.type === 'boolean'">
                            <div class="flex items-start gap-2 pt-1">
                                <input
                                    :id="controlIdFor(field.key)"
                                    v-model="values[inputKeyFor(field.key)]"
                                    :name="inputKeyFor(field.key)"
                                    type="checkbox"
                                    :required="field.required"
                                    :data-error="errorIdFor(field.key)"
                                    :aria-invalid="fieldErrors[inputKeyFor(field.key)] ? 'true' : 'false'"
                                    class="mt-0.5 h-4 w-4 rounded border-default accent-accent-primary focus-visible:outline-2 focus-visible:outline-accent-primary"
                                    @change="clearFieldError(field.key)"
                                />
                                <label :for="controlIdFor(field.key)" class="text-[13px] font-medium text-primary">
                                    {{ field.label }}
                                    <span v-if="field.required" class="text-status-danger" aria-hidden="true">*</span>
                                </label>
                            </div>
                        </template>

                        <template v-else>
                            <label :for="controlIdFor(field.key)" class="block text-[13px] font-medium text-primary">
                                {{ field.label }}
                                <span v-if="field.required" class="text-status-danger" aria-hidden="true">*</span>
                            </label>

                            <textarea
                                v-if="field.type === 'textarea'"
                                :id="controlIdFor(field.key)"
                                v-model="values[inputKeyFor(field.key)] as string"
                                :name="inputKeyFor(field.key)"
                                rows="4"
                                :placeholder="field.placeholder ?? ''"
                                :required="field.required"
                                :data-error="errorIdFor(field.key)"
                                :aria-invalid="fieldErrors[inputKeyFor(field.key)] ? 'true' : 'false'"
                                :aria-describedby="fieldErrors[inputKeyFor(field.key)] ? errorIdFor(field.key) : undefined"
                                class="w-full rounded-[6px] border border-default bg-surface px-3 py-2 text-[14px] text-primary placeholder:text-muted focus-visible:outline-2 focus-visible:outline-accent-primary user-invalid:border-status-danger"
                                @input="clearFieldError(field.key)"
                            />

                            <select
                                v-else-if="field.type === 'select'"
                                :id="controlIdFor(field.key)"
                                v-model="values[inputKeyFor(field.key)] as string"
                                :name="inputKeyFor(field.key)"
                                :required="field.required"
                                :data-error="errorIdFor(field.key)"
                                :aria-invalid="fieldErrors[inputKeyFor(field.key)] ? 'true' : 'false'"
                                :aria-describedby="fieldErrors[inputKeyFor(field.key)] ? errorIdFor(field.key) : undefined"
                                class="min-h-[40px] w-full rounded-[6px] border border-default bg-surface px-3 text-[14px] text-primary focus-visible:outline-2 focus-visible:outline-accent-primary user-invalid:border-status-danger"
                                @change="clearFieldError(field.key)"
                            >
                                <option value="">Select an option...</option>
                                <option v-for="opt in field.options ?? []" :key="opt" :value="opt">
                                    {{ opt }}
                                </option>
                            </select>

                            <input
                                v-else
                                :id="controlIdFor(field.key)"
                                v-model="values[inputKeyFor(field.key)] as string"
                                :name="inputKeyFor(field.key)"
                                :type="field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : field.type"
                                :placeholder="field.placeholder ?? ''"
                                :autocomplete="autocompleteFor(field)"
                                :autocorrect="isIdentifierField(field) ? 'off' : undefined"
                                :autocapitalize="isIdentifierField(field) ? 'none' : undefined"
                                :spellcheck="isIdentifierField(field) ? false : undefined"
                                :required="field.required"
                                :data-error="errorIdFor(field.key)"
                                :aria-invalid="fieldErrors[inputKeyFor(field.key)] ? 'true' : 'false'"
                                :aria-describedby="fieldErrors[inputKeyFor(field.key)] ? errorIdFor(field.key) : undefined"
                                class="min-h-[40px] w-full rounded-[6px] border border-default bg-surface px-3 text-[14px] text-primary placeholder:text-muted focus-visible:outline-2 focus-visible:outline-accent-primary user-invalid:border-status-danger"
                                @input="clearFieldError(field.key)"
                            />
                        </template>

                        <p
                            v-if="fieldErrors[inputKeyFor(field.key)]"
                            :id="errorIdFor(field.key)"
                            role="alert"
                            class="text-[12px] text-status-danger"
                        >
                            {{ fieldErrors[inputKeyFor(field.key)] }}
                        </p>
                    </div>

                    <div class="pt-2">
                        <Button
                            type="submit"
                            variant="primary"
                            class="h-10 w-full text-[13px] font-medium"
                            :loading="submitting"
                            :disabled="!hasFields"
                        >
                            Submit Inquiry
                        </Button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</template>
