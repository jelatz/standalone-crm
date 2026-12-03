import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi, beforeEach } from 'vitest';
import LeadFormsSettingsPanel from '@/modules/crm/components/LeadFormsSettingsPanel.vue';
import PublicLeadFormPage from '@/modules/crm/pages/PublicLeadFormPage.vue';
import { crmApi, ValidationRequestError } from '@/modules/crm/api/crmApi';

vi.mock('@inertiajs/vue3', async () => {
    const vue = await import('vue');
    return {
        Link: vue.defineComponent({
            name: 'LinkStub',
            props: { href: { type: String, required: true } },
            setup(props, { slots }) {
                return () => vue.h('a', { href: props.href }, slots.default?.());
            },
        }),
        Head: vue.defineComponent({
            name: 'HeadStub',
            props: { title: { type: String, default: '' } },
            setup() {
                return () => null;
            },
        }),
    };
});

function makeLeadForm(overrides: Partial<App.Modules.Crm.LeadForms.Data.LeadFormData> = {}): App.Modules.Crm.LeadForms.Data.LeadFormData {
    return {
        id: '01950000-0000-7000-8000-000000000010',
        name: 'Website Demo Request',
        slug: 'website-demo-request',
        description: 'Request an operational CRM walkthrough.',
        provider: 'both',
        is_active: true,
        default_owner_id: '01950000-0000-7000-8000-000000000001',
        default_owner_name: 'Marcus Tan',
        default_owner_email: 'marcus@company.internal',
        default_source: 'inbound_web',
        success_message: 'Thank you — our team will follow up shortly.',
        allowed_origins: ['https://marketing.company.internal'],
        field_schema: [
            { key: 'first_name', label: 'First name', type: 'text', required: true, placeholder: 'Alex', options: null },
            { key: 'last_name', label: 'Last name', type: 'text', required: true, placeholder: 'Rivera', options: null },
            { key: 'email', label: 'Work email', type: 'email', required: true, placeholder: 'alex@northwind.internal', options: null },
        ],
        typeform_field_mapping: { email: 'email' },
        has_webhook_secret: true,
        webhook_secret_preview: '••••ab12',
        hosted_url: 'http://localhost:8000/forms/website-demo-request',
        public_api_url: 'http://localhost:8000/api/public/lead-forms/website-demo-request/submit',
        typeform_webhook_url: 'http://localhost:8000/api/webhooks/lead-forms/website-demo-request/typeform',
        submission_count: 3,
        last_submitted_at: null,
        created_at: '2026-11-30T10:00:00Z',
        updated_at: '2026-11-30T10:00:00Z',
        revealed_webhook_secret: null,
        ...overrides,
    };
}

describe('LeadFormsSettingsPanel and PublicLeadFormPage', () => {
    beforeEach(() => {
        vi.restoreAllMocks();
    });

    it('renders lead form endpoints, loads submissions, and reveals rotated webhook secret once', async () => {
        const fetchSubmissionsSpy = vi.spyOn(crmApi, 'fetchLeadFormSubmissions').mockResolvedValue({
            data: [
                {
                    id: '01950000-0000-7000-8000-000000000099',
                    lead_form_id: '01950000-0000-7000-8000-000000000010',
                    channel: 'typeform_webhook',
                    external_event_id: 'tf_evt_1',
                    status: 'logged_duplicate_note',
                    matched_entity_type: 'lead',
                    matched_entity_id: '01950000-0000-7000-8000-000000000055',
                    created_lead_id: null,
                    created_note_id: '01950000-0000-7000-8000-000000000077',
                    submitted_email: 'jordan@northwind.internal',
                    submitted_name: 'Jordan Alvarez',
                    error_message: null,
                    created_at: '2026-11-30T10:05:00Z',
                },
            ],
        });

        const rotateSpy = vi.spyOn(crmApi, 'rotateLeadFormSecret').mockResolvedValue(
            makeLeadForm({
                webhook_secret_preview: '••••9f8e',
                revealed_webhook_secret: 'new_secret_token_9f8e',
            }),
        );

        const wrapper = mount(LeadFormsSettingsPanel, {
            props: {
                leadForms: [makeLeadForm()],
                eligibleOwners: [
                    {
                        id: '01950000-0000-7000-8000-000000000001',
                        name: 'Marcus Tan',
                        email: 'marcus@company.internal',
                        job_title: 'Sales Manager',
                        roles: ['director'],
                    },
                ],
                customFieldDefinitions: [],
                canManage: true,
            },
        });

        await flushPromises();

        expect(fetchSubmissionsSpy).toHaveBeenCalledWith('01950000-0000-7000-8000-000000000010', 25);
        expect(wrapper.text()).toContain('http://localhost:8000/forms/website-demo-request');
        expect(wrapper.text()).toContain('http://localhost:8000/api/webhooks/lead-forms/website-demo-request/typeform');
        expect(wrapper.text()).toContain('Duplicate Note');
        expect(wrapper.text()).toContain('Jordan Alvarez');

        const rotateBtn = wrapper.findAll('button').find((b) => b.text().includes('Rotate Secret'));
        expect(rotateBtn).toBeDefined();
        await rotateBtn!.trigger('click');
        await flushPromises();

        expect(rotateSpy).toHaveBeenCalledWith('01950000-0000-7000-8000-000000000010');
        expect(wrapper.text()).toContain('new_secret_token_9f8e');
    });

    it('renders accessible public hosted form with honeypot, handles server validation, and displays confirmation', async () => {
        const submitSpy = vi.spyOn(crmApi, 'submitPublicLeadForm')
            .mockRejectedValueOnce(new ValidationRequestError('Please check the email field.', { email: ['Work email must be valid.'] }))
            .mockResolvedValueOnce({ ok: true, message: 'Thank you — our team will follow up shortly.' });

        const wrapper = mount(PublicLeadFormPage, {
            props: {
                form: {
                    slug: 'website-demo-request',
                    name: 'Website Demo Request',
                    description: 'Share your contact details.',
                    success_message: 'Thank you — our team will follow up shortly.',
                    field_schema: [
                        { key: 'first_name', label: 'First name', type: 'text', required: true, placeholder: 'Alex', options: null },
                        { key: 'last_name', label: 'Last name', type: 'text', required: true, placeholder: 'Rivera', options: null },
                        { key: 'email', label: 'Work email', type: 'email', required: true, placeholder: 'alex@northwind.internal', options: null },
                    ],
                },
            },
        });

        // Initial aria-invalid is false and honeypot is hidden from assistive tech & tab order
        const firstNameInput = wrapper.find('input[name="first_name"]');
        const lastNameInput = wrapper.find('input[name="last_name"]');
        const emailInput = wrapper.find('input[name="email"]');
        const honeypotInput = wrapper.find('input[name="_hp_website"]');

        expect(firstNameInput.attributes('aria-invalid')).toBe('false');
        expect(honeypotInput.attributes('tabindex')).toBe('-1');
        expect(honeypotInput.element.closest('[aria-hidden="true"]')).not.toBeNull();

        await firstNameInput.setValue('Alex');
        await lastNameInput.setValue('Rivera');
        await emailInput.setValue('alex@northwind.internal');

        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(submitSpy).toHaveBeenCalledTimes(1);
        expect(wrapper.text()).toContain('Work email must be valid.');
        expect(emailInput.attributes('aria-invalid')).toBe('true');

        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(submitSpy).toHaveBeenCalledTimes(2);
        expect(wrapper.text()).toContain('Inquiry received');
        expect(wrapper.text()).toContain('Thank you — our team will follow up shortly.');
    });
});
