<?php

use App\Modules\Crm\LeadForms\Http\Controllers\PublicLeadFormController;
use App\Modules\Crm\LeadForms\Http\Controllers\TypeformWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/api/webhooks/lead-forms/{slug}/typeform', [TypeformWebhookController::class, 'handle'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('throttle:120,1')
    ->name('crm.webhooks.lead-forms.typeform');

Route::options('/api/public/lead-forms/{slug}/submit', [PublicLeadFormController::class, 'preflightPublicApi'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('crm.api.public-lead-forms.preflight');

Route::post('/api/public/lead-forms/{slug}/submit', [PublicLeadFormController::class, 'submitPublicApi'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('throttle:30,1')
    ->name('crm.api.public-lead-forms.submit');
