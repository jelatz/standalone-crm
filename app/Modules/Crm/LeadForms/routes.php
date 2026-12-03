<?php

use App\Modules\Crm\LeadForms\Http\Controllers\LeadFormSettingsController;
use App\Modules\Crm\LeadForms\Http\Controllers\PublicLeadFormController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active.employee'])->group(function (): void {
    Route::get('/app/crm/settings/lead-forms', [LeadFormSettingsController::class, 'page'])
        ->name('crm.settings.lead-forms');

    Route::get('/api/internal/crm/lead-forms', [LeadFormSettingsController::class, 'index'])
        ->name('crm.lead-forms.index');

    Route::post('/api/internal/crm/lead-forms', [LeadFormSettingsController::class, 'store'])
        ->name('crm.lead-forms.store');

    Route::patch('/api/internal/crm/lead-forms/{leadForm}', [LeadFormSettingsController::class, 'update'])
        ->whereUuid('leadForm')
        ->name('crm.lead-forms.update');

    Route::delete('/api/internal/crm/lead-forms/{leadForm}', [LeadFormSettingsController::class, 'destroy'])
        ->whereUuid('leadForm')
        ->name('crm.lead-forms.destroy');

    Route::post('/api/internal/crm/lead-forms/{leadForm}/rotate-secret', [LeadFormSettingsController::class, 'rotateSecret'])
        ->whereUuid('leadForm')
        ->name('crm.lead-forms.rotate-secret');

    Route::get('/api/internal/crm/lead-forms/{leadForm}/submissions', [LeadFormSettingsController::class, 'submissions'])
        ->whereUuid('leadForm')
        ->name('crm.lead-forms.submissions');
});

Route::get('/forms/{slug}', [PublicLeadFormController::class, 'show'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('crm.public-lead-forms.show');

Route::post('/forms/{slug}', [PublicLeadFormController::class, 'submitHosted'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('throttle:30,1')
    ->name('crm.public-lead-forms.submit');
