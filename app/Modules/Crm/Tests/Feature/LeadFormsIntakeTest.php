<?php

use App\Modules\Core\Rbac\Enums\RoleEnum;
use App\Modules\Core\Users\Actions\RebuildUserHierarchyClosureAction;
use App\Modules\Core\Users\Enums\UserStatusEnum;
use App\Modules\Core\Users\Models\Department;
use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\Companies\Models\Company;
use App\Modules\Crm\Contacts\Models\Contact;
use App\Modules\Crm\CustomFields\Enums\CustomFieldEntityTypeEnum;
use App\Modules\Crm\CustomFields\Enums\CustomFieldTypeEnum;
use App\Modules\Crm\CustomFields\Models\CustomFieldDefinition;
use App\Modules\Crm\LeadForms\Enums\LeadFormChannelEnum;
use App\Modules\Crm\LeadForms\Enums\LeadFormProviderEnum;
use App\Modules\Crm\LeadForms\Enums\LeadFormSubmissionStatusEnum;
use App\Modules\Crm\LeadForms\Models\LeadForm;
use App\Modules\Crm\LeadForms\Models\LeadFormSubmission;
use App\Modules\Crm\Leads\Enums\LeadSourceEnum;
use App\Modules\Crm\Leads\Enums\LeadStatusEnum;
use App\Modules\Crm\Leads\Models\Lead;
use App\Modules\Crm\Notes\Models\Note;
use App\Modules\Crm\Timeline\Enums\ActivityTypeEnum;
use App\Modules\Crm\Timeline\Models\Activity;
use Database\Seeders\CrmDefaultsSeeder;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

function createLeadFormTestUser(
    Department $department,
    string $code,
    string $email,
    RoleEnum $role,
    ?User $manager = null,
    UserStatusEnum $status = UserStatusEnum::Active,
    ?string $jobTitle = null,
): User {
    $user = User::query()->create([
        'employee_code' => $code,
        'name' => $code,
        'email' => $email,
        'department_id' => $department->id,
        'manager_id' => $manager?->id,
        'job_title' => $jobTitle,
        'status' => $status,
    ]);

    $user->assignRole($role->value);
    app(RebuildUserHierarchyClosureAction::class)->execute($user);

    return $user;
}

function signTypeformPayload(string $rawBody, string $secret): string
{
    return 'sha256='.base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
}

beforeEach(function (): void {
    Cache::flush();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RolesPermissionsSeeder::class);
    $this->seed(CrmDefaultsSeeder::class);
});

afterEach(function (): void {
    Cache::flush();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('enforces RBAC on lead form management and validates eligible manager owners', function (): void {
    $dept = Department::query()->create([
        'name' => 'Revenue',
        'slug' => 'revenue-'.Str::lower(Str::random(4)),
    ]);

    $admin = createLeadFormTestUser($dept, 'ADM-LF1', 'adm-lf1@example.com', RoleEnum::Admin);
    $manager = createLeadFormTestUser($dept, 'MGR-LF1', 'mgr-lf1@example.com', RoleEnum::Director, jobTitle: 'Sales Manager');
    $salesRep = createLeadFormTestUser($dept, 'REP-LF1', 'rep-lf1@example.com', RoleEnum::Sales, manager: $manager);
    $supportUser = createLeadFormTestUser($dept, 'SUP-LF1', 'sup-lf1@example.com', RoleEnum::Support);

    // Sales rep lacks lead_forms.manage -> 403 on create
    $this->actingAs($salesRep)
        ->postJson('/api/internal/crm/lead-forms', [
            'name' => 'Blocked Form',
            'provider' => LeadFormProviderEnum::Both->value,
            'default_owner_id' => $manager->id,
        ])
        ->assertForbidden();

    // Support user cannot be assigned as form owner (lacks leads.create / leads.update / contacts.update)
    $this->actingAs($admin)
        ->postJson('/api/internal/crm/lead-forms', [
            'name' => 'Invalid Owner Form',
            'provider' => LeadFormProviderEnum::Both->value,
            'default_owner_id' => $supportUser->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['default_owner_id']);

    // Admin creates a Lead Form assigned to the Manager -> returns one-time revealed secret
    $createResponse = $this->actingAs($admin)
        ->postJson('/api/internal/crm/lead-forms', [
            'name' => 'Website Demo Request',
            'slug' => 'website-demo-request',
            'description' => 'Book an operational walkthrough.',
            'provider' => LeadFormProviderEnum::Both->value,
            'default_owner_id' => $manager->id,
            'default_source' => LeadSourceEnum::InboundWeb->value,
            'allowed_origins' => ['https://marketing.example.com'],
        ])
        ->assertCreated();

    $formId = $createResponse->json('id');
    $initialSecret = $createResponse->json('revealed_webhook_secret');

    expect($formId)->toBeString()
        ->and($initialSecret)->toBeString()->not->toBeEmpty()
        ->and($createResponse->json('has_webhook_secret'))->toBeTrue()
        ->and($createResponse->json('default_owner_id'))->toBe($manager->id);

    // Subsequent listing masks the secret (never re-exposes plaintext)
    $this->actingAs($admin)
        ->getJson('/api/internal/crm/lead-forms')
        ->assertOk()
        ->assertJsonPath('data.0.revealed_webhook_secret', null)
        ->assertJsonPath('data.0.has_webhook_secret', true);

    // Rotate secret produces a new secret
    $rotateResponse = $this->actingAs($admin)
        ->postJson("/api/internal/crm/lead-forms/{$formId}/rotate-secret")
        ->assertOk();

    expect($rotateResponse->json('revealed_webhook_secret'))
        ->toBeString()
        ->not->toBe($initialSecret);

    // CRM Settings page loads with lead_forms tab
    $this->actingAs($admin)
        ->get('/app/crm/settings/lead-forms')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('crm/pages/PipelineSettingsPage')
            ->where('initialTab', 'lead_forms')
            ->where('canManageLeadForms', true)
            ->has('leadForms', 1));
});

it('verifies Typeform HMAC signature, ingests new leads as status=new, deduplicates retries, and logs notes on duplicates', function (): void {
    $dept = Department::query()->create([
        'name' => 'Sales',
        'slug' => 'sales-'.Str::lower(Str::random(4)),
    ]);

    $admin = createLeadFormTestUser($dept, 'ADM-TF1', 'adm-tf1@example.com', RoleEnum::Admin);
    $manager = createLeadFormTestUser($dept, 'MGR-TF1', 'mgr-tf1@example.com', RoleEnum::Director, jobTitle: 'Sales Manager');

    CustomFieldDefinition::query()->create([
        'entity_type' => CustomFieldEntityTypeEnum::Lead,
        'key' => 'seat_count',
        'label' => 'Seat Count',
        'field_type' => CustomFieldTypeEnum::Number,
        'is_active' => true,
        'is_filterable' => true,
        'sort_order' => 1,
    ]);

    $createRes = $this->actingAs($admin)
        ->postJson('/api/internal/crm/lead-forms', [
            'name' => 'Typeform Enterprise Inquiry',
            'slug' => 'typeform-enterprise',
            'provider' => LeadFormProviderEnum::Typeform->value,
            'default_owner_id' => $manager->id,
            'default_source' => LeadSourceEnum::InboundWeb->value,
            'typeform_field_mapping' => [
                'ref_full_name' => 'full_name',
                'ref_email' => 'email',
                'ref_company' => 'company_name',
                'ref_seats' => 'custom_fields.seat_count',
                'ref_notes' => 'message',
            ],
        ])
        ->assertCreated();

    $secret = (string) $createRes->json('revealed_webhook_secret');
    $formId = (string) $createRes->json('id');

    $payload = [
        'event_id' => 'tf_evt_001',
        'event_type' => 'form_response',
        'form_response' => [
            'token' => 'tf_tok_001',
            'definition' => [
                'fields' => [
                    ['id' => 'f1', 'ref' => 'ref_full_name', 'title' => 'Your full name'],
                    ['id' => 'f2', 'ref' => 'ref_email', 'title' => 'Work email'],
                    ['id' => 'f3', 'ref' => 'ref_company', 'title' => 'Company'],
                    ['id' => 'f4', 'ref' => 'ref_seats', 'title' => 'Seats needed'],
                    ['id' => 'f5', 'ref' => 'ref_notes', 'title' => 'Project scope'],
                    ['id' => 'f6', 'ref' => 'ref_timeline', 'title' => 'Target rollout'],
                ],
            ],
            'answers' => [
                ['type' => 'text', 'text' => 'Jordan Alvarez', 'field' => ['id' => 'f1', 'ref' => 'ref_full_name']],
                ['type' => 'email', 'email' => 'Jordan@Northwind.Internal', 'field' => ['id' => 'f2', 'ref' => 'ref_email']],
                ['type' => 'text', 'text' => 'Northwind Logistics', 'field' => ['id' => 'f3', 'ref' => 'ref_company']],
                ['type' => 'number', 'number' => 150, 'field' => ['id' => 'f4', 'ref' => 'ref_seats']],
                ['type' => 'text', 'text' => 'Need SSO and team reporting.', 'field' => ['id' => 'f5', 'ref' => 'ref_notes']],
                ['type' => 'choice', 'choice' => ['label' => 'Q3 2026'], 'field' => ['id' => 'f6', 'ref' => 'ref_timeline']],
            ],
        ],
    ];
    $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);

    // 1. Missing or invalid signature fails closed with 401
    $this->call('POST', '/api/webhooks/lead-forms/typeform-enterprise/typeform', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], $rawBody)->assertUnauthorized();

    $this->call('POST', '/api/webhooks/lead-forms/typeform-enterprise/typeform', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_TYPEFORM_SIGNATURE' => 'sha256=invalid',
    ], $rawBody)->assertUnauthorized();

    expect(Lead::query()->count())->toBe(0);

    // 2. Valid signature creates new Lead assigned to Manager with status=new and custom fields
    $this->call('POST', '/api/webhooks/lead-forms/typeform-enterprise/typeform', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_TYPEFORM_SIGNATURE' => signTypeformPayload($rawBody, $secret),
    ], $rawBody)->assertOk()->assertJson(['ok' => true]);

    $lead = Lead::query()->where('email', 'jordan@northwind.internal')->first();
    expect($lead)->not->toBeNull()
        ->and($lead->status)->toBe(LeadStatusEnum::New)
        ->and($lead->source)->toBe(LeadSourceEnum::InboundWeb)
        ->and((string) $lead->owner_id)->toBe((string) $manager->id)
        ->and($lead->first_name)->toBe('Jordan')
        ->and($lead->last_name)->toBe('Alvarez')
        ->and($lead->company_name)->toBe('Northwind Logistics')
        ->and($lead->custom_fields['seat_count'] ?? null)->toBe(150);

    // Verify note with message + unmapped rollout answer was attached to the Lead
    expect(Note::query()->count())->toBe(1);
    $firstSubmission = LeadFormSubmission::query()->where('lead_form_id', $formId)->first();
    expect($firstSubmission->status)->toBe(LeadFormSubmissionStatusEnum::CreatedLead)
        ->and($firstSubmission->channel)->toBe(LeadFormChannelEnum::TypeformWebhook);

    // 3. Exact Typeform retry (same event_id) is idempotent
    $this->call('POST', '/api/webhooks/lead-forms/typeform-enterprise/typeform', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_TYPEFORM_SIGNATURE' => signTypeformPayload($rawBody, $secret),
    ], $rawBody)->assertOk();

    expect(Lead::query()->count())->toBe(1)
        ->and(Note::query()->count())->toBe(1)
        ->and(LeadFormSubmission::query()->where('lead_form_id', $formId)->count())->toBe(1);

    // 4. New Typeform event with same email logs a Note on the existing Lead (no second Lead)
    $repeatPayload = $payload;
    $repeatPayload['event_id'] = 'tf_evt_002';
    $repeatPayload['form_response']['token'] = 'tf_tok_002';
    $repeatPayload['form_response']['answers'][4]['text'] = 'Following up on security questionnaire.';
    $repeatRaw = json_encode($repeatPayload, JSON_THROW_ON_ERROR);

    $this->call('POST', '/api/webhooks/lead-forms/typeform-enterprise/typeform', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_TYPEFORM_SIGNATURE' => signTypeformPayload($repeatRaw, $secret),
    ], $repeatRaw)->assertOk();

    expect(Lead::query()->count())->toBe(1)
        ->and(Note::query()->count())->toBe(2);

    $secondSubmission = LeadFormSubmission::query()->where('external_event_id', 'tf_evt_002')->first();
    expect($secondSubmission->status)->toBe(LeadFormSubmissionStatusEnum::LoggedDuplicateNote)
        ->and($secondSubmission->matched_entity_type)->toBe('lead')
        ->and((string) $secondSubmission->matched_entity_id)->toBe((string) $lead->id)
        ->and($secondSubmission->created_lead_id)->toBeNull()
        ->and($secondSubmission->created_note_id)->not->toBeNull();

    // 5. Submission matching an existing Contact logs a Note on that Contact without creating a Lead
    $company = Company::query()->create([
        'owner_id' => $manager->id,
        'name' => 'Pacific Meridian Health',
    ]);
    $contact = Contact::query()->create([
        'company_id' => $company->id,
        'owner_id' => $manager->id,
        'first_name' => 'Elena',
        'last_name' => 'Reyes',
        'primary_email' => 'elena@pacificmeridian.internal',
    ]);

    $contactPayload = $payload;
    $contactPayload['event_id'] = 'tf_evt_003';
    $contactPayload['form_response']['token'] = 'tf_tok_003';
    $contactPayload['form_response']['answers'][0]['text'] = 'Elena Reyes';
    $contactPayload['form_response']['answers'][1]['email'] = 'ELENA@pacificmeridian.internal';
    $contactPayload['form_response']['answers'][2]['text'] = 'Pacific Meridian Health';
    $contactRaw = json_encode($contactPayload, JSON_THROW_ON_ERROR);

    $this->call('POST', '/api/webhooks/lead-forms/typeform-enterprise/typeform', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_TYPEFORM_SIGNATURE' => signTypeformPayload($contactRaw, $secret),
    ], $contactRaw)->assertOk();

    expect(Lead::query()->count())->toBe(1)
        ->and(Note::query()->count())->toBe(3);

    $thirdSubmission = LeadFormSubmission::query()->where('external_event_id', 'tf_evt_003')->first();
    expect($thirdSubmission->status)->toBe(LeadFormSubmissionStatusEnum::LoggedDuplicateNote)
        ->and($thirdSubmission->matched_entity_type)->toBe('contact')
        ->and((string) $thirdSubmission->matched_entity_id)->toBe((string) $contact->id);

    $contactNoteActivity = Activity::query()
        ->where('activity_type', ActivityTypeEnum::NoteCreated->value)
        ->where('source_id', (string) $thirdSubmission->created_note_id)
        ->first();
    expect($contactNoteActivity)->not->toBeNull();
});

it('supports hosted custom forms, stateless public API, honeypot protection, and CORS allowlist', function (): void {
    $dept = Department::query()->create([
        'name' => 'Commercial',
        'slug' => 'commercial-'.Str::lower(Str::random(4)),
    ]);

    $manager = createLeadFormTestUser($dept, 'MGR-CF1', 'mgr-cf1@example.com', RoleEnum::Director, jobTitle: 'Sales Manager');

    $form = LeadForm::query()->create([
        'name' => 'Partner Referral Form',
        'slug' => 'partner-referral',
        'description' => 'Submit a B2B partner referral.',
        'provider' => LeadFormProviderEnum::CustomForm,
        'is_active' => true,
        'default_owner_id' => $manager->id,
        'default_source' => LeadSourceEnum::Partner,
        'success_message' => 'Referral logged for our partner team.',
        'allowed_origins' => ['https://partners.northwind.internal'],
        'field_schema' => [
            ['key' => 'first_name', 'label' => 'First name', 'type' => 'text', 'required' => true],
            ['key' => 'last_name', 'label' => 'Last name', 'type' => 'text', 'required' => true],
            ['key' => 'email', 'label' => 'Work email', 'type' => 'email', 'required' => true],
            ['key' => 'company_name', 'label' => 'Company', 'type' => 'text', 'required' => true],
            ['key' => 'message', 'label' => 'Notes', 'type' => 'textarea', 'required' => false],
        ],
    ]);

    // Hosted page renders safely without exposing webhook_secret or internal owner IDs
    $this->get('/forms/partner-referral')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('crm/pages/PublicLeadFormPage')
            ->where('form.slug', 'partner-referral')
            ->where('form.name', 'Partner Referral Form')
            ->missing('form.webhook_secret')
            ->missing('form.default_owner_id'));

    // Hosted POST creates lead assigned to manager
    $this->postJson('/forms/partner-referral', [
        'first_name' => 'Devon',
        'last_name' => 'Park',
        'email' => 'devon@redwoodprecision.internal',
        'company_name' => 'Redwood Precision Components',
        'message' => 'Referred by channel partner.',
    ])
        ->assertOk()
        ->assertJson([
            'ok' => true,
            'message' => 'Referral logged for our partner team.',
        ]);

    $createdLead = Lead::query()->where('email', 'devon@redwoodprecision.internal')->first();
    expect($createdLead)->not->toBeNull()
        ->and($createdLead->status)->toBe(LeadStatusEnum::New)
        ->and($createdLead->source)->toBe(LeadSourceEnum::Partner)
        ->and((string) $createdLead->owner_id)->toBe((string) $manager->id);

    // Honeypot submission silently returns 200 without creating a Lead
    $this->postJson('/forms/partner-referral', [
        '_hp_website' => 'https://spam-bot.example.com',
        'first_name' => 'Bot',
        'last_name' => 'User',
        'email' => 'bot@spam.example.com',
        'company_name' => 'Spam Corp',
    ])->assertOk();

    expect(Lead::query()->where('email', 'bot@spam.example.com')->exists())->toBeFalse();

    // Disallowed CORS origin is blocked on public API
    $this->postJson('/api/public/lead-forms/partner-referral/submit', [
        'first_name' => 'Sam',
        'last_name' => 'Lee',
        'email' => 'sam@example.com',
        'company_name' => 'Example Co',
    ], ['Origin' => 'https://evil.example.com'])->assertForbidden();

    // Allowed CORS origin succeeds and logs duplicate Note when matching existing Lead email
    $this->postJson('/api/public/lead-forms/partner-referral/submit', [
        'first_name' => 'Devon',
        'last_name' => 'Park',
        'email' => 'DEVON@redwoodprecision.internal',
        'company_name' => 'Redwood Precision Components',
        'message' => 'Second submission via embedded site form.',
    ], ['Origin' => 'https://partners.northwind.internal'])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://partners.northwind.internal')
        ->assertJson([
            'ok' => true,
            'message' => 'Referral logged for our partner team.',
        ]);

    expect(Lead::query()->count())->toBe(1)
        ->and(Note::query()->count())->toBe(2)
        ->and($form->fresh()->submission_count)->toBe(2);
});
