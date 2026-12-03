<?php

use App\Modules\Core\Rbac\Enums\CollaboratorAccessLevel;
use App\Modules\Core\Rbac\Enums\CollaboratorRoleLabel;
use App\Modules\Core\Rbac\Enums\RoleEnum;
use App\Modules\Core\Users\Actions\RebuildUserHierarchyClosureAction;
use App\Modules\Core\Users\Enums\UserStatusEnum;
use App\Modules\Core\Users\Models\Department;
use App\Modules\Core\Users\Models\User;
use App\Modules\Crm\Companies\Enums\CompanyLifecycleStageEnum;
use App\Modules\Crm\Companies\Models\Company;
use App\Modules\Crm\Contacts\Models\Contact;
use App\Modules\Crm\Contacts\Models\ContactEmail;
use App\Modules\Crm\Deals\Events\SiloBoardInvalidated;
use App\Modules\Crm\Deals\Models\Deal;
use App\Modules\Crm\Leads\Enums\LeadSourceEnum;
use App\Modules\Crm\Leads\Enums\LeadStatusEnum;
use App\Modules\Crm\Leads\Models\Lead;
use App\Modules\Crm\Pipelines\Enums\PipelineStageTypeEnum;
use App\Modules\Crm\Pipelines\Models\Pipeline;
use App\Modules\Crm\Timeline\Models\Activity;
use Database\Seeders\CrmDefaultsSeeder;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

function createCoreCrmEdgeUser(
    Department $department,
    string $code,
    string $email,
    RoleEnum $role,
    ?User $manager = null,
    UserStatusEnum $status = UserStatusEnum::Active,
): User {
    $user = User::query()->create([
        'employee_code' => $code,
        'name' => $code,
        'email' => $email,
        'department_id' => $department->id,
        'manager_id' => $manager?->id,
        'status' => $status,
    ]);

    $user->assignRole($role->value);
    app(RebuildUserHierarchyClosureAction::class)->execute($user);

    return $user;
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

it('enforces input boundaries, length limits, UTF-8 round-trip, and deduplication across Leads, Contacts, Companies, and Deals', function (): void {
    $dept = Department::query()->create(['name' => 'QA Edge', 'slug' => 'qa-edge-bounds-'.Str::lower(Str::random(4))]);
    $rep = createCoreCrmEdgeUser($dept, 'QA-REP1', 'qa-rep1@example.com', RoleEnum::Sales);

    // TC-01: Lead whitespace, invalid email, bad currency, negative value -> 422 & 0 writes
    $this->actingAs($rep)
        ->postJson('/api/internal/crm/leads', [
            'first_name' => '   ',
            'last_name' => '   ',
            'email' => 'not-an-email',
            'currency' => 'US',
            'estimated_value_cents' => -1,
            'source' => LeadSourceEnum::Outbound->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name', 'last_name', 'email', 'currency', 'estimated_value_cents']);
    expect(Lead::query()->count())->toBe(0);

    // TC-02: Lead max+1 -> 422; Unicode/punctuation -> 201 + lowercased email
    $this->actingAs($rep)
        ->postJson('/api/internal/crm/leads', [
            'first_name' => str_repeat('a', 101),
            'last_name' => 'Valid',
            'company_name' => str_repeat('b', 201),
            'source' => LeadSourceEnum::Referral->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name', 'company_name']);

    $leadRes = $this->actingAs($rep)
        ->postJson('/api/internal/crm/leads', [
            'first_name' => "Dana O'Neil",
            'last_name' => 'Müller 🚀',
            'email' => 'DANA.ONEIL@EXAMPLE.COM',
            'company_name' => 'Acme GmbH',
            'source' => LeadSourceEnum::Referral->value,
        ])
        ->assertCreated();
    expect($leadRes->json('first_name'))->toBe("Dana O'Neil")
        ->and($leadRes->json('last_name'))->toBe('Müller 🚀')
        ->and($leadRes->json('email'))->toBe('dana.oneil@example.com');

    // TC-03: Contact array caps (>25 emails, >10 phones, bad primary_email) -> 422; valid dedupes case-insensitively
    $tooManyEmails = array_map(static fn (int $i): string => "sec{$i}@example.com", range(1, 26));
    $tooManyPhones = array_map(static fn (int $i): string => "+1555000{$i}", range(1, 11));

    $this->actingAs($rep)
        ->postJson('/api/internal/crm/contacts', [
            'first_name' => 'Dana',
            'last_name' => "O'Neil",
            'primary_email' => 'bad',
            'secondary_emails' => $tooManyEmails,
            'phones' => $tooManyPhones,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['primary_email', 'secondary_emails', 'phones']);

    $contactRes = $this->actingAs($rep)
        ->postJson('/api/internal/crm/contacts', [
            'first_name' => 'Dana',
            'last_name' => "O'Neil",
            'primary_email' => 'Dana@Example.com',
            'secondary_emails' => ['DANA@EXAMPLE.COM', 'alt@example.com', 'ALT@example.com'],
            'phones' => ['+1-415-555-0100'],
        ])
        ->assertCreated();
    $contactId = $contactRes->json('id');
    expect(ContactEmail::query()->where('contact_id', $contactId)->count())->toBe(2);

    // TC-04: Company whitespace, max+1, negative revenue, bad enum -> 422; 0 boundary -> 201
    $this->actingAs($rep)
        ->postJson('/api/internal/crm/companies', [
            'name' => '   ',
            'annual_revenue_cents' => -50,
            'lifecycle_stage' => 'vip',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'annual_revenue_cents', 'lifecycle_stage']);

    $this->actingAs($rep)
        ->postJson('/api/internal/crm/companies', [
            'name' => str_repeat('x', 201),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $companyRes = $this->actingAs($rep)
        ->postJson('/api/internal/crm/companies', [
            'name' => 'Northstar',
            'annual_revenue_cents' => 0,
            'lifecycle_stage' => CompanyLifecycleStageEnum::Prospect->value,
        ])
        ->assertCreated();
    $companyId = $companyRes->json('id');
    expect($companyRes->json('annual_revenue_cents'))->toBe(0);

    // TC-05 & TC-27 (date): Deal bounds + invalid calendar date + missing expected_version on PATCH
    $this->actingAs($rep)
        ->postJson('/api/internal/crm/deals', [
            'company_id' => $companyId,
            'title' => str_repeat('d', 201),
            'amount_cents' => -1,
            'win_probability' => 101,
            'currency' => 'USDT',
            'expected_close_date' => '2026-02-30',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'amount_cents', 'win_probability', 'currency', 'expected_close_date']);

    $dealRes = $this->actingAs($rep)
        ->postJson('/api/internal/crm/deals', [
            'company_id' => $companyId,
            'title' => 'Boundary Valid Deal',
            'amount_cents' => 0,
        ])
        ->assertCreated();
    $dealId = $dealRes->json('id');

    $this->actingAs($rep)
        ->patchJson("/api/internal/crm/deals/{$dealId}", [
            'title' => 'Missing Version',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['expected_version']);
});

it('rejects mass assignment, protects SQLi/XSS payloads, and prevents unauthenticated or view-only mutations', function (): void {
    $dept = Department::query()->create(['name' => 'QA Auth', 'slug' => 'qa-auth-'.Str::lower(Str::random(4))]);
    $rep = createCoreCrmEdgeUser($dept, 'QA-REP2', 'qa-rep2@example.com', RoleEnum::Sales);
    $otherRep = createCoreCrmEdgeUser($dept, 'QA-OTHER', 'qa-other@example.com', RoleEnum::Sales);
    $viewOnly = createCoreCrmEdgeUser($dept, 'QA-VIEW', 'qa-view@example.com', RoleEnum::OperationsManager);

    // TC-09: Unauthenticated requests fail closed (302 /login for web, 401 for API)
    foreach (['leads', 'contacts', 'companies', 'deals'] as $mod) {
        $this->get("/app/crm/{$mod}")->assertRedirect('/login');
        $this->postJson("/api/internal/crm/{$mod}", [])->assertUnauthorized();
    }

    // TC-06: Protected fields & injection strings
    $this->actingAs($rep)
        ->postJson('/api/internal/crm/leads', [
            'first_name' => 'Inject',
            'last_name' => 'Test',
            'status' => LeadStatusEnum::Converted->value,
            'source' => LeadSourceEnum::Outbound->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);

    $leadRes = $this->actingAs($rep)
        ->postJson('/api/internal/crm/leads', [
            'first_name' => 'Inject',
            'last_name' => 'Safe',
            'owner_id' => $otherRep->id,
            'company_name' => "' OR 1=1 --",
            'job_title' => '<script>alert(1)</script>',
            'source' => LeadSourceEnum::Outbound->value,
        ])
        ->assertCreated();

    $lead = Lead::query()->findOrFail($leadRes->json('id'));
    expect((string) $lead->owner_id)->toBe((string) $rep->id)
        ->and($lead->company_name)->toBe("' OR 1=1 --")
        ->and($lead->job_title)->toBe('<script>alert(1)</script>');

    $company = Company::query()->create([
        'owner_id' => $rep->id,
        'name' => 'Seed Co',
        'lifecycle_stage' => CompanyLifecycleStageEnum::Prospect,
    ]);
    $contact = Contact::query()->create([
        'owner_id' => $rep->id,
        'company_id' => $company->id,
        'first_name' => 'Seed',
        'last_name' => 'Contact',
    ]);
    $pipeline = Pipeline::query()->where('slug', 'new-business')->firstOrFail();
    $stage1 = $pipeline->stages()->orderBy('sort_order')->firstOrFail();
    $stage2 = $pipeline->stages()->orderBy('sort_order')->skip(1)->firstOrFail();

    $deal = Deal::query()->create([
        'company_id' => $company->id,
        'owner_id' => $rep->id,
        'pipeline_id' => $pipeline->id,
        'stage_id' => $stage1->id,
        'title' => 'Seed Deal',
        'amount_cents' => 1000,
        'currency' => 'USD',
        'stage_entered_at' => now(),
        'version' => 1,
    ]);

    // Update Deal with ignored protected fields (version: 99, won_at)
    $this->actingAs($rep)
        ->patchJson("/api/internal/crm/deals/{$deal->id}", [
            'expected_version' => 1,
            'title' => 'Updated Deal',
            'version' => 99,
            'won_at' => '2026-01-01T00:00:00Z',
        ])
        ->assertOk();
    $deal->refresh();
    expect($deal->version)->toBe(2)
        ->and($deal->won_at)->toBeNull();

    // TC-10: View-only role (OperationsManager) blocked 403 from all mutations across all 4 modules
    $this->actingAs($viewOnly)->postJson('/api/internal/crm/leads', ['first_name' => 'X', 'last_name' => 'Y', 'source' => 'outbound'])->assertForbidden();
    $this->actingAs($viewOnly)->patchJson("/api/internal/crm/leads/{$lead->id}", ['first_name' => 'Z'])->assertForbidden();
    $this->actingAs($viewOnly)->deleteJson("/api/internal/crm/leads/{$lead->id}")->assertForbidden();
    $this->actingAs($viewOnly)->postJson("/api/internal/crm/leads/{$lead->id}/convert", ['company_mode' => 'create', 'company_name' => 'X'])->assertForbidden();

    $this->actingAs($viewOnly)->postJson('/api/internal/crm/contacts', ['first_name' => 'X', 'last_name' => 'Y'])->assertForbidden();
    $this->actingAs($viewOnly)->patchJson("/api/internal/crm/contacts/{$contact->id}", ['first_name' => 'Z'])->assertForbidden();
    $this->actingAs($viewOnly)->deleteJson("/api/internal/crm/contacts/{$contact->id}")->assertForbidden();

    $this->actingAs($viewOnly)->postJson('/api/internal/crm/companies', ['name' => 'X'])->assertForbidden();
    $this->actingAs($viewOnly)->patchJson("/api/internal/crm/companies/{$company->id}", ['name' => 'Z'])->assertForbidden();
    $this->actingAs($viewOnly)->deleteJson("/api/internal/crm/companies/{$company->id}")->assertForbidden();

    $this->actingAs($viewOnly)->postJson('/api/internal/crm/deals', ['company_id' => $company->id, 'title' => 'X'])->assertForbidden();
    $this->actingAs($viewOnly)->patchJson("/api/internal/crm/deals/{$deal->id}", ['expected_version' => 2, 'title' => 'Z'])->assertForbidden();
    $this->actingAs($viewOnly)->patchJson("/api/internal/crm/deals/{$deal->id}/move-stage", ['target_stage_id' => $stage2->id, 'expected_version' => 2])->assertForbidden();
    $this->actingAs($viewOnly)->deleteJson("/api/internal/crm/deals/{$deal->id}")->assertForbidden();
});

it('enforces cross-silo IDOR, soft-delete isolation, active.employee status, and Inertia index props', function (): void {
    $dept = Department::query()->create(['name' => 'QA Silo', 'slug' => 'qa-silo-'.Str::lower(Str::random(4))]);
    $repA = createCoreCrmEdgeUser($dept, 'QA-SA', 'qa-sa@example.com', RoleEnum::Sales);
    $repB = createCoreCrmEdgeUser($dept, 'QA-SB', 'qa-sb@example.com', RoleEnum::Sales);
    $suspended = createCoreCrmEdgeUser($dept, 'QA-SUSP', 'qa-susp@example.com', RoleEnum::Sales, null, UserStatusEnum::Suspended);
    $trashedUser = createCoreCrmEdgeUser($dept, 'QA-DELU', 'qa-delu@example.com', RoleEnum::Sales);
    $trashedUser->delete();

    // TC-07: Inertia index page shapes
    $this->actingAs($repA)->get('/app/crm/leads')->assertOk()->assertInertia(fn (Assert $p) => $p->component('crm/pages/LeadsIndexPage')->has('leads.data'));
    $this->actingAs($repA)->get('/app/crm/contacts')->assertOk()->assertInertia(fn (Assert $p) => $p->component('crm/pages/ContactsIndexPage')->has('contacts.data'));
    $this->actingAs($repA)->get('/app/crm/companies')->assertOk()->assertInertia(fn (Assert $p) => $p->component('crm/pages/CompaniesIndexPage')->has('companies.data'));
    $this->actingAs($repA)->get('/app/crm/deals')->assertOk()->assertInertia(fn (Assert $p) => $p->component('crm/pages/DealsIndexPage')->has('board.columns'));

    // TC-12: Suspended and soft-deleted users blocked by active.employee and HasSiloVisibility
    $this->actingAs($suspended)->get('/app/crm/leads')->assertRedirect('/login');
    $this->actingAs($suspended)->postJson('/api/internal/crm/leads', ['first_name' => 'Blocked', 'last_name' => 'User', 'source' => 'outbound'])->assertForbidden();
    $this->actingAs($trashedUser)->get('/app/crm/leads')->assertRedirect('/login');

    $leadB = Lead::query()->create([
        'owner_id' => $repB->id,
        'first_name' => 'SiloB',
        'last_name' => 'Lead',
        'status' => LeadStatusEnum::New,
        'source' => LeadSourceEnum::Outbound,
    ]);
    $companyB = Company::query()->create([
        'owner_id' => $repB->id,
        'name' => 'SiloB Co',
        'lifecycle_stage' => CompanyLifecycleStageEnum::Prospect,
    ]);
    $contactB = Contact::query()->create([
        'owner_id' => $repB->id,
        'company_id' => $companyB->id,
        'first_name' => 'SiloB',
        'last_name' => 'Contact',
    ]);
    $pipeline = Pipeline::query()->where('slug', 'new-business')->firstOrFail();
    $stage1 = $pipeline->stages()->orderBy('sort_order')->firstOrFail();
    $dealB = Deal::query()->create([
        'owner_id' => $repB->id,
        'company_id' => $companyB->id,
        'pipeline_id' => $pipeline->id,
        'stage_id' => $stage1->id,
        'title' => 'SiloB Deal',
        'amount_cents' => 5000,
        'currency' => 'USD',
        'stage_entered_at' => now(),
        'version' => 1,
    ]);

    expect(Lead::query()->visibleTo($suspended)->count())->toBe(0)
        ->and(Company::query()->visibleTo($trashedUser)->count())->toBe(0);

    // TC-11: Silo A cannot view/update/delete Silo B records or link Silo B company
    $this->actingAs($repA)->get("/app/crm/leads/{$leadB->id}")->assertForbidden();
    $this->actingAs($repA)->patchJson("/api/internal/crm/leads/{$leadB->id}", ['first_name' => 'Hijack'])->assertForbidden();
    $this->actingAs($repA)->deleteJson("/api/internal/crm/leads/{$leadB->id}")->assertForbidden();

    $this->actingAs($repA)->get("/app/crm/contacts/{$contactB->id}")->assertForbidden();
    $this->actingAs($repA)->postJson('/api/internal/crm/contacts', ['first_name' => 'Link', 'last_name' => 'B', 'company_id' => $companyB->id])->assertForbidden();

    $this->actingAs($repA)->get("/app/crm/companies/{$companyB->id}")->assertForbidden();
    $this->actingAs($repA)->get("/app/crm/deals/{$dealB->id}")->assertForbidden();
    $this->actingAs($repA)->postJson('/api/internal/crm/deals', ['company_id' => $companyB->id, 'title' => 'Hijack Deal'])->assertForbidden();

    // Viewer collaborator on Company B cannot edit or delete
    $companyB->collaborators()->create([
        'user_id' => $repA->id,
        'access_level' => CollaboratorAccessLevel::Viewer,
        'role_label' => CollaboratorRoleLabel::Observer,
        'granted_by_id' => $repB->id,
    ]);
    $this->actingAs($repA)->get("/app/crm/companies/{$companyB->id}")->assertOk();
    $this->actingAs($repA)->patchJson("/api/internal/crm/companies/{$companyB->id}", ['name' => 'Viewer Edit'])->assertForbidden();
    $this->actingAs($repA)->deleteJson("/api/internal/crm/companies/{$companyB->id}")->assertForbidden();

    // TC-08 & TC-13 & TC-24: ConvertLeadAction rollback on inaccessible company_id, then valid conversion + re-convert/un-convert blocks
    $leadA = Lead::query()->create([
        'owner_id' => $repA->id,
        'first_name' => 'Alice',
        'last_name' => 'Convert',
        'email' => 'alice@example.com',
        'company_name' => 'Alice Corp',
        'status' => LeadStatusEnum::Qualified,
        'source' => LeadSourceEnum::InboundWeb,
    ]);

    $this->actingAs($repA)
        ->postJson("/api/internal/crm/leads/{$leadA->id}/convert", [
            'company_mode' => 'existing',
            'existing_company_id' => $companyB->id,
            'create_deal' => true,
            'deal_title' => 'Rollback Deal',
        ])
        ->assertForbidden();
    $leadA->refresh();
    expect($leadA->status)->toBe(LeadStatusEnum::Qualified)
        ->and(Contact::query()->where('first_name', 'Alice')->count())->toBe(0);

    Event::fake([SiloBoardInvalidated::class]);
    $convertRes = $this->actingAs($repA)
        ->postJson("/api/internal/crm/leads/{$leadA->id}/convert", [
            'company_mode' => 'create',
            'company_name' => 'Alice Corp',
            'create_deal' => true,
            'deal_title' => 'Alice Initial Deal',
            'amount_cents' => 250000,
        ])
        ->assertCreated();

    $leadA->refresh();
    expect($leadA->status)->toBe(LeadStatusEnum::Converted)
        ->and((string) $leadA->converted_company_id)->toBe($convertRes->json('company_id'))
        ->and((string) $leadA->converted_contact_id)->toBe($convertRes->json('contact_id'))
        ->and((string) $leadA->converted_deal_id)->toBe($convertRes->json('deal_id'));

    Event::assertDispatched(SiloBoardInvalidated::class, function (SiloBoardInvalidated $event) use ($repA, $convertRes): bool {
        return $event->recipientUserId === (string) $repA->id && $event->dealId === $convertRes->json('deal_id');
    });

    // TC-24: Cannot un-convert or re-convert converted lead
    $this->actingAs($repA)->patchJson("/api/internal/crm/leads/{$leadA->id}", ['status' => LeadStatusEnum::Working->value])->assertUnprocessable();
    $this->actingAs($repA)->postJson("/api/internal/crm/leads/{$leadA->id}/convert", ['company_mode' => 'create', 'company_name' => 'Dup'])->assertUnprocessable();

    // TC-14: Soft-delete visibility across all 4 modules + linking deleted company fails closed
    $ownCompany = Company::query()->create(['owner_id' => $repA->id, 'name' => 'Disposable Co', 'lifecycle_stage' => CompanyLifecycleStageEnum::Prospect]);
    $ownContact = Contact::query()->create(['owner_id' => $repA->id, 'company_id' => $ownCompany->id, 'first_name' => 'Disp', 'last_name' => 'Contact']);
    $ownDeal = Deal::query()->create(['owner_id' => $repA->id, 'company_id' => $ownCompany->id, 'pipeline_id' => $pipeline->id, 'stage_id' => $stage1->id, 'title' => 'Disp Deal', 'amount_cents' => 100, 'currency' => 'USD', 'stage_entered_at' => now(), 'version' => 1]);
    $ownLead = Lead::query()->create(['owner_id' => $repA->id, 'first_name' => 'Disp', 'last_name' => 'Lead', 'status' => LeadStatusEnum::New, 'source' => LeadSourceEnum::Outbound]);

    $this->actingAs($repA)->deleteJson("/api/internal/crm/deals/{$ownDeal->id}")->assertOk();
    $this->actingAs($repA)->deleteJson("/api/internal/crm/contacts/{$ownContact->id}")->assertOk();
    $this->actingAs($repA)->deleteJson("/api/internal/crm/companies/{$ownCompany->id}")->assertOk();
    $this->actingAs($repA)->deleteJson("/api/internal/crm/leads/{$ownLead->id}")->assertOk();

    $this->actingAs($repA)->get("/app/crm/deals/{$ownDeal->id}")->assertNotFound();
    $this->actingAs($repA)->get("/app/crm/contacts/{$ownContact->id}")->assertNotFound();
    $this->actingAs($repA)->get("/app/crm/companies/{$ownCompany->id}")->assertNotFound();
    $this->actingAs($repA)->get("/app/crm/leads/{$ownLead->id}")->assertNotFound();

    // Linking soft-deleted company fails closed
    $this->actingAs($repA)->postJson('/api/internal/crm/contacts', ['first_name' => 'Stale', 'last_name' => 'Link', 'company_id' => $ownCompany->id])->assertForbidden();
    $this->actingAs($repA)->postJson('/api/internal/crm/deals', ['company_id' => $ownCompany->id, 'title' => 'Stale Deal'])->assertForbidden();
});

it('verifies Deal 409 optimistic locking, Kanban rebalance, stage gate override RBAC, LIKE wildcard escaping, uploads, and audit trails', function (): void {
    $dept = Department::query()->create(['name' => 'QA Deals', 'slug' => 'qa-deals-'.Str::lower(Str::random(4))]);
    $director = createCoreCrmEdgeUser($dept, 'QA-DIR', 'qa-dir@example.com', RoleEnum::Director);
    $rep = createCoreCrmEdgeUser($dept, 'QA-REP3', 'qa-rep3@example.com', RoleEnum::Sales, $director);

    $pipeline = Pipeline::query()->where('slug', 'new-business')->firstOrFail();
    $qualStage = $pipeline->stages()->where('name', 'Qualification')->firstOrFail();
    $negStage = $pipeline->stages()->where('name', 'Negotiation')->firstOrFail(); // requires expected_close_date + amount_cents
    $wonStage = $pipeline->stages()->where('stage_type', PipelineStageTypeEnum::Won)->firstOrFail();
    $lostStage = $pipeline->stages()->where('stage_type', PipelineStageTypeEnum::Lost)->firstOrFail();

    $company = Company::query()->create(['owner_id' => $rep->id, 'name' => '100% Alpha_Corp', 'lifecycle_stage' => CompanyLifecycleStageEnum::Prospect]);
    $company2 = Company::query()->create(['owner_id' => $rep->id, 'name' => 'Beta Normal Corp', 'lifecycle_stage' => CompanyLifecycleStageEnum::Prospect]);

    $dealA = Deal::query()->create([
        'owner_id' => $rep->id,
        'company_id' => $company->id,
        'pipeline_id' => $pipeline->id,
        'stage_id' => $qualStage->id,
        'title' => '50% Discount_Deal',
        'amount_cents' => 0,
        'currency' => 'USD',
        'board_position' => 1.0,
        'stage_entered_at' => now(),
        'version' => 2,
    ]);
    $dealB = Deal::query()->create([
        'owner_id' => $rep->id,
        'company_id' => $company2->id,
        'pipeline_id' => $pipeline->id,
        'stage_id' => $qualStage->id,
        'title' => 'Normal Deal',
        'amount_cents' => 10000,
        'currency' => 'USD',
        'board_position' => 1.00005,
        'stage_entered_at' => now(),
        'version' => 1,
    ]);
    $dealC = Deal::query()->create([
        'owner_id' => $rep->id,
        'company_id' => $company2->id,
        'pipeline_id' => $pipeline->id,
        'stage_id' => $qualStage->id,
        'title' => 'Rebalance Mover',
        'amount_cents' => 10000,
        'currency' => 'USD',
        'board_position' => 65536.0,
        'stage_entered_at' => now(),
        'version' => 1,
    ]);

    // TC-15 & TC-28: Stale expected_version (1 when DB is 2) -> 409 & 0 new Activity rows
    $activityCountBefore = Activity::query()->count();
    $this->actingAs($rep)
        ->patchJson("/api/internal/crm/deals/{$dealA->id}", [
            'expected_version' => 1,
            'title' => 'Stale Update',
        ])
        ->assertConflict()
        ->assertJsonPath('current_version', 2);

    $this->actingAs($rep)
        ->patchJson("/api/internal/crm/deals/{$dealA->id}/move-stage", [
            'target_stage_id' => $wonStage->id,
            'expected_version' => 1,
        ])
        ->assertConflict()
        ->assertJsonPath('current_version', 2);
    expect(Activity::query()->count())->toBe($activityCountBefore);

    // TC-16: Kanban tight midpoint (<0.0001) triggers rebalance cleanly
    $this->actingAs($rep)
        ->patchJson("/api/internal/crm/deals/{$dealC->id}/move-stage", [
            'target_stage_id' => $qualStage->id,
            'expected_version' => 1,
            'before_deal_id' => $dealA->id,
            'after_deal_id' => $dealB->id,
        ])
        ->assertOk();
    $dealA->refresh();
    $dealB->refresh();
    $dealC->refresh();
    expect((float) $dealA->board_position)->toBeLessThan((float) $dealC->board_position)
        ->and((float) $dealC->board_position)->toBeLessThan((float) $dealB->board_position);

    // TC-25 & TC-28: Stage gate 422 (0 new Activity rows), override_gates 403 for Sales, 200 for Director, won/lost timestamps
    $activityBeforeGate = Activity::query()->count();
    $this->actingAs($rep)
        ->patchJson("/api/internal/crm/deals/{$dealA->id}/move-stage", [
            'target_stage_id' => $negStage->id,
            'expected_version' => $dealA->version,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('missing_core_fields', ['expected_close_date', 'amount_cents']);
    expect(Activity::query()->count())->toBe($activityBeforeGate);

    $this->actingAs($rep)
        ->patchJson("/api/internal/crm/deals/{$dealA->id}/move-stage", [
            'target_stage_id' => $negStage->id,
            'expected_version' => $dealA->version,
            'override_gates' => true,
        ])
        ->assertForbidden();

    $this->actingAs($director)
        ->patchJson("/api/internal/crm/deals/{$dealA->id}/move-stage", [
            'target_stage_id' => $negStage->id,
            'expected_version' => $dealA->version,
            'override_gates' => true,
        ])
        ->assertOk();
    $dealA->refresh();
    expect(Activity::query()->count())->toBeGreaterThan($activityBeforeGate);

    // open -> won -> lost -> open timestamps
    $this->actingAs($rep)->patchJson("/api/internal/crm/deals/{$dealA->id}/move-stage", [
        'target_stage_id' => $wonStage->id,
        'expected_version' => $dealA->version,
        'custom_field_updates' => ['deployment_region' => 'eu_central'],
    ])->assertOk();
    $dealA->refresh();
    expect($dealA->won_at)->not->toBeNull()->and($dealA->lost_at)->toBeNull();

    $this->actingAs($rep)->patchJson("/api/internal/crm/deals/{$dealA->id}/move-stage", [
        'target_stage_id' => $lostStage->id,
        'expected_version' => $dealA->version,
        'core_field_updates' => ['lost_reason' => 'Budget frozen'],
    ])->assertOk();
    $dealA->refresh();
    expect($dealA->lost_at)->not->toBeNull()->and($dealA->won_at)->toBeNull();

    $this->actingAs($rep)->patchJson("/api/internal/crm/deals/{$dealA->id}/move-stage", ['target_stage_id' => $qualStage->id, 'expected_version' => $dealA->version])->assertOk();
    $dealA->refresh();
    expect($dealA->won_at)->toBeNull()->and($dealA->lost_at)->toBeNull();

    // TC-26: LIKE wildcard literal escaping across Leads, Contacts, Companies, Deals + per_page cap
    Lead::query()->create(['owner_id' => $rep->id, 'first_name' => 'Pct%Lead', 'last_name' => 'Wild_Card', 'company_name' => 'Back\\Slash', 'status' => LeadStatusEnum::New, 'source' => LeadSourceEnum::Outbound]);
    Lead::query()->create(['owner_id' => $rep->id, 'first_name' => 'Plain', 'last_name' => 'Person', 'company_name' => 'Regular Co', 'status' => LeadStatusEnum::New, 'source' => LeadSourceEnum::Outbound]);
    Contact::query()->create(['owner_id' => $rep->id, 'company_id' => $company->id, 'first_name' => 'Pct%Contact', 'last_name' => 'Wild_One']);
    Contact::query()->create(['owner_id' => $rep->id, 'company_id' => $company2->id, 'first_name' => 'Plain', 'last_name' => 'Contact']);

    $this->actingAs($rep)->get('/app/crm/leads?search='.urlencode('%'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('leads.data', 1));
    $this->actingAs($rep)->get('/app/crm/leads?search='.urlencode('\\'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('leads.data', 1));
    $this->actingAs($rep)->get('/app/crm/contacts?search='.urlencode('_'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('contacts.data', 1));
    $this->actingAs($rep)->get('/app/crm/companies?search='.urlencode('%'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('companies.data', 1));
    $this->actingAs($rep)->get('/app/crm/deals?view=table&search='.urlencode('%'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('tableDeals.data', 1));

    // per_page > 100 rejected 422 via JSON validation
    $this->actingAs($rep)->getJson('/app/crm/leads?per_page=200')->assertUnprocessable();

    // TC-27 (uploads): 0-byte CSV, SVG disguised as .csv, and javascript: website URL rejected 422
    $emptyCsv = UploadedFile::fake()->create('empty.csv', 0, 'text/csv');
    $this->actingAs($rep)->postJson('/api/internal/crm/leads/import/preview', ['file' => $emptyCsv])->assertUnprocessable();

    $svgAsCsv = UploadedFile::fake()->createWithContent('bad.csv', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $this->actingAs($rep)->postJson('/api/internal/crm/leads/import/preview', ['file' => $svgAsCsv])->assertUnprocessable();

    $this->actingAs($rep)
        ->postJson('/api/internal/crm/leads/import/commit', [
            'rows' => [[
                'first_name' => 'Bad',
                'last_name' => 'Url',
                'company_name' => 'Unsafe Co',
                'website' => 'javascript:alert(1)',
                'source' => LeadSourceEnum::Outbound->value,
                'currency' => 'USD',
            ]],
        ])
        ->assertUnprocessable();
});
