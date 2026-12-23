<?php

use App\Http\Controllers\AccessRuleController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ApiEndpointMapperController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataConfigurationController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\IntegrationSettingsController;
use App\Http\Controllers\LanguageStringController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SiteSettingController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\LoadTranslations;
// Removed controller imports for AI, Pricing, SystemSettings and EmailIngestion
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('admin.dashboard')
        : redirect()->route('login');
});

Route::view('/docs/mysimconnect-api', 'docs.mysimconnect-api')->name('docs.mysimconnect-api');

Route::get('/surl/{code}', [\App\Http\Controllers\ShortUrlRedirectController::class, 'show'])
    ->where('code', '[A-Za-z0-9]{8}')
    ->name('short-url.redirect');

// Auth routes (Laravel Breeze - provided in routes/auth.php)
if (file_exists(__DIR__.'/auth.php')) {
    require __DIR__.'/auth.php';
}

// Outside admin permission and tenant checks so returning still works
// when the signed-in user cannot open the admin panel.
Route::middleware('auth')->post('/impersonation/leave', [\App\Http\Controllers\ImpersonationController::class, 'leave'])
    ->name('impersonation.leave');

// Authenticated user routes (same access rules as /admin — keep login redirect consistent)
Route::middleware([
    'auth',
    'verified',
    LoadTranslations::class,
    'permission:admin-panel-access',
    'tenant.active',
])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

// Admin routes
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'verified', LoadTranslations::class, 'permission:admin-panel-access', 'tenant.active'])
    ->group(function () {
        // Dashboard alias
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // API Endpoint Mapper
        Route::get('/api-endpoint-mapper', [ApiEndpointMapperController::class, 'index'])
            ->name('api-endpoint-mapper.index');
        Route::get('/mapped-apis', [ApiEndpointMapperController::class, 'mappedApis'])
            ->name('mapped-apis.index');
        Route::get('/api-endpoint-mapper/system-endpoints', [ApiEndpointMapperController::class, 'systemEndpoints'])
            ->name('api-endpoint-mapper.system-endpoints');
        Route::post('/api-endpoint-mapper/mappings', [ApiEndpointMapperController::class, 'storeMapping'])
            ->name('api-endpoint-mapper.mappings.store');

        // Profile
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/company-logo', [ProfileController::class, 'storeLogo'])->name('profile.company-logo.store');
        Route::delete('/profile/company-logo', [ProfileController::class, 'destroyLogo'])->name('profile.company-logo.destroy');

        // Users
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/integration/external-options', [UserController::class, 'integrationExternalOptions'])->name('users.integration-external-options');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/impersonate', [\App\Http\Controllers\ImpersonationController::class, 'store'])->name('users.impersonate');
        Route::post('/users/{user}/assign-roles', [UserController::class, 'assignRoles'])->name('users.assignRoles');
        Route::post('/users/{user}/give-permissions', [UserController::class, 'givePermissions'])->name('users.givePermissions');
        Route::get('/access-rules', [AccessRuleController::class, 'index'])->name('access-rules.index');
        Route::put('/access-rules/tenant', [AccessRuleController::class, 'updateTenant'])->name('access-rules.tenant');
        Route::put('/access-rules/user', [AccessRuleController::class, 'updateUser'])->name('access-rules.user');

        // Roles
        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        Route::post('/roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->name('roles.syncPermissions');

        // Permissions
        Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
        Route::post('/permissions', [PermissionController::class, 'store'])->name('permissions.store');
        Route::put('/permissions/{permission}', [PermissionController::class, 'update'])->name('permissions.update');
        Route::delete('/permissions/{permission}', [PermissionController::class, 'destroy'])->name('permissions.destroy');

        // Settings
        Route::get('/settings', [SiteSettingController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SiteSettingController::class, 'update'])->name('settings.update');
        Route::get('/data-configuration', [DataConfigurationController::class, 'index'])->name('data-configuration.index');
        Route::put('/data-configuration', [DataConfigurationController::class, 'update'])->name('data-configuration.update');
        Route::patch('/data-configuration/integrations/{integration}/fields', [DataConfigurationController::class, 'updateIntegrationFields'])
            ->name('data-configuration.integration-fields.update');
        Route::get('/integrations', [IntegrationSettingsController::class, 'index'])->name('integrations.index');
        Route::put('/integrations/openai', [IntegrationSettingsController::class, 'updateOpenAi'])->name('integrations.openai.update');
        Route::post('/integrations/storage/supabase/verify', [IntegrationSettingsController::class, 'verifySupabase'])
            ->name('integrations.storage.supabase.verify');
        Route::put('/integrations/storage/{provider}', [IntegrationSettingsController::class, 'updateStorage'])
            ->where('provider', 'supabase|google_drive|dropbox|r2')
            ->name('integrations.storage.update');

        Route::get('/email-templates', [EmailTemplateController::class, 'index'])->name('email-templates.index');
        Route::put('/email-templates/{emailTemplate:slug}', [EmailTemplateController::class, 'update'])->name('email-templates.update');
        Route::post('/email-templates/{emailTemplate:slug}/preview', [EmailTemplateController::class, 'preview'])->name('email-templates.preview');

        // Settings routes for AI, Pricing, Pool Allocation and System Email Ingestion removed.

        // (Email management removed)

        // Skills autocomplete removed.

        // Job management and resume/candidate management removed.

        // Languages / Translations
        Route::get('/languages', [LanguageStringController::class, 'index'])->name('languages.index');
        Route::put('/languages', [LanguageStringController::class, 'update'])->name('languages.update');
        Route::post('/languages/sync', [LanguageStringController::class, 'syncLanguageFilesToDB'])->name('languages.sync');

        // Activity Logs
        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::get('/activity-logs/export', [ActivityLogController::class, 'export'])->name('activity-logs.export');
        Route::get('/activity-logs/{activityLog}', [ActivityLogController::class, 'show'])->name('activity-logs.show');
        Route::delete('/activity-logs/{activityLog}', [ActivityLogController::class, 'destroy'])->name('activity-logs.destroy');

        Route::get('/url-management', [\App\Http\Controllers\Admin\UrlManagementController::class, 'index'])
            ->middleware('permission:short-urls.view')
            ->name('url-management.index');

        Route::get('/reports', [\App\Http\Controllers\Admin\ReportController::class, 'index'])
            ->middleware('permission:reports.view')
            ->name('reports.index');
        Route::get('/reports/talk-time', [\App\Http\Controllers\Admin\ReportController::class, 'talkTime'])
            ->middleware('permission:reports.view')
            ->name('reports.talk-time');
        Route::get('/reports/talk-time/pdf', [\App\Http\Controllers\Admin\ReportController::class, 'talkTimePdf'])
            ->middleware('permission:reports.view')
            ->name('reports.talk-time.pdf');

        Route::get('/call-logs', [\App\Http\Controllers\Admin\CallLogController::class, 'index'])
            ->middleware('permission:call-logs.view')
            ->name('call-logs.index');
        Route::get('/call-logs/{callLog}/recordings', [\App\Http\Controllers\Admin\CallLogController::class, 'recordings'])
            ->middleware('permission:call-logs.view')
            ->name('call-logs.recordings');
        Route::delete('/call-logs/bulk', [\App\Http\Controllers\Admin\CallLogController::class, 'bulkDestroy'])
            ->middleware('permission:call-logs.delete')
            ->name('call-logs.bulk-destroy');
        Route::delete('/call-logs/{callLog}', [\App\Http\Controllers\Admin\CallLogController::class, 'destroy'])
            ->middleware('permission:call-logs.delete')
            ->name('call-logs.destroy');

        Route::get('/contacts', [\App\Http\Controllers\Admin\ContactController::class, 'index'])
            ->middleware('permission:contacts.view')
            ->name('contacts.index');
        Route::post('/contacts', [\App\Http\Controllers\Admin\ContactController::class, 'store'])
            ->middleware('permission:contacts.create')
            ->name('contacts.store');
        Route::get('/contacts/import/sample', [\App\Http\Controllers\Admin\ContactController::class, 'downloadImportSample'])
            ->middleware('permission:contacts.view')
            ->name('contacts.import.sample');
        Route::post('/contacts/import/preview', [\App\Http\Controllers\Admin\ContactController::class, 'previewImport'])
            ->middleware('permission:contacts.create')
            ->name('contacts.import.preview');
        Route::post('/contacts/import', [\App\Http\Controllers\Admin\ContactController::class, 'import'])
            ->middleware('permission:contacts.create')
            ->name('contacts.import.store');
        Route::put('/contacts/{contact}', [\App\Http\Controllers\Admin\ContactController::class, 'update'])
            ->middleware('permission:contacts.update')
            ->name('contacts.update');
        Route::delete('/contacts/{contact}', [\App\Http\Controllers\Admin\ContactController::class, 'destroy'])
            ->middleware('permission:contacts.delete')
            ->name('contacts.destroy');
        Route::get('/contacts/{contact}/notes', [\App\Http\Controllers\Admin\ContactController::class, 'notes'])
            ->middleware('permission:contacts.view')
            ->name('contacts.notes.index');
        Route::post('/contacts/{contact}/notes', [\App\Http\Controllers\Admin\ContactController::class, 'storeNote'])
            ->middleware('permission:contacts.view')
            ->name('contacts.notes.store');
        Route::put('/contacts/{contact}/notes/{note}', [\App\Http\Controllers\Admin\ContactController::class, 'updateNote'])
            ->middleware('permission:contacts.view')
            ->name('contacts.notes.update');
        Route::delete('/contacts/{contact}/notes/{note}', [\App\Http\Controllers\Admin\ContactController::class, 'destroyNote'])
            ->middleware('permission:contacts.view')
            ->name('contacts.notes.destroy');

        Route::get('/contact-categories', [\App\Http\Controllers\Admin\ContactCategoryController::class, 'index'])
            ->middleware('permission:contact-categories.view')
            ->name('contact-categories.index');
        Route::post('/contact-categories', [\App\Http\Controllers\Admin\ContactCategoryController::class, 'store'])
            ->middleware('permission:contact-categories.create')
            ->name('contact-categories.store');
        Route::put('/contact-categories', [\App\Http\Controllers\Admin\ContactCategoryController::class, 'update'])
            ->middleware('permission:contact-categories.update')
            ->name('contact-categories.update');
        Route::delete('/contact-categories', [\App\Http\Controllers\Admin\ContactCategoryController::class, 'destroy'])
            ->middleware('permission:contact-categories.delete')
            ->name('contact-categories.destroy');

        Route::get('/tags', [\App\Http\Controllers\Admin\TagController::class, 'index'])
            ->middleware('permission:tags.view')
            ->name('tags.index');
        Route::post('/tags', [\App\Http\Controllers\Admin\TagController::class, 'store'])
            ->middleware('permission:tags.create')
            ->name('tags.store');
        Route::put('/tags', [\App\Http\Controllers\Admin\TagController::class, 'update'])
            ->middleware('permission:tags.update')
            ->name('tags.update');
        Route::delete('/tags', [\App\Http\Controllers\Admin\TagController::class, 'destroy'])
            ->middleware('permission:tags.delete')
            ->name('tags.destroy');
        Route::post('/reminders/{reminder}/complete', [\App\Http\Controllers\Admin\ReminderController::class, 'complete'])
            ->name('reminders.complete');
        Route::post('/reminders/{reminder}/dismiss', [\App\Http\Controllers\Admin\ReminderController::class, 'dismiss'])
            ->name('reminders.dismiss');
        Route::post('/reminders/{reminder}/snooze', [\App\Http\Controllers\Admin\ReminderController::class, 'snooze'])
            ->name('reminders.snooze');

        Route::get('/tasks', [\App\Http\Controllers\Admin\TaskController::class, 'index'])
            ->middleware('permission:tasks.view')
            ->name('tasks.index');
        Route::get('/tasks/contacts', [\App\Http\Controllers\Admin\TaskController::class, 'searchContacts'])
            ->middleware('permission:tasks.view')
            ->name('tasks.contacts');
        Route::post('/tasks/voice-note-transcript', [\App\Http\Controllers\Admin\TaskController::class, 'transcript'])
            ->middleware('permission:tasks.view')
            ->name('tasks.voice-note.transcript');
        Route::post('/tasks', [\App\Http\Controllers\Admin\TaskController::class, 'store'])
            ->middleware('permission:tasks.create')
            ->name('tasks.store');
        Route::put('/tasks/{task}', [\App\Http\Controllers\Admin\TaskController::class, 'update'])
            ->middleware('permission:tasks.update')
            ->name('tasks.update');
        Route::post('/tasks/{task}/complete', [\App\Http\Controllers\Admin\TaskController::class, 'complete'])
            ->middleware('permission:tasks.update')
            ->name('tasks.complete');
        Route::post('/tasks/{task}/status', [\App\Http\Controllers\Admin\TaskController::class, 'status'])
            ->middleware('permission:tasks.update')
            ->name('tasks.status');
        Route::delete('/tasks/{task}', [\App\Http\Controllers\Admin\TaskController::class, 'destroy'])
            ->middleware('permission:tasks.delete')
            ->name('tasks.destroy');

        // Tenants (tenants.view / tenants.update permissions; see TenantPolicy)
        Route::get('/tenants', [\App\Http\Controllers\TenantController::class, 'index'])
            ->middleware('permission:tenants.view')
            ->name('tenants.index');
        Route::get('/tenants/create', [\App\Http\Controllers\TenantController::class, 'create'])
            ->name('tenants.create');
        Route::post('/tenants', [\App\Http\Controllers\TenantController::class, 'store'])
            ->name('tenants.store');
        Route::get('/tenants/{tenant}/edit', [\App\Http\Controllers\TenantController::class, 'edit'])
            ->middleware('permission:tenants.view')
            ->name('tenants.edit');
        Route::put('/tenants/{tenant}', [\App\Http\Controllers\TenantController::class, 'update'])
            ->middleware('permission:tenants.update')
            ->name('tenants.update');
        Route::post('/tenants/{tenant}/logo', [\App\Http\Controllers\TenantController::class, 'storeLogo'])
            ->middleware('permission:tenants.update')
            ->name('tenants.logo.store');
        Route::delete('/tenants/{tenant}/logo', [\App\Http\Controllers\TenantController::class, 'destroyLogo'])
            ->middleware('permission:tenants.update')
            ->name('tenants.logo.destroy');
        Route::patch('/tenants/{tenant}/status', [\App\Http\Controllers\TenantController::class, 'updateStatus'])
            ->middleware('permission:tenants.update')
            ->name('tenants.update-status');
        Route::get('/tenants/{tenant}/integrations/zoho/oauth/start', [\App\Http\Controllers\TenantZohoOAuthController::class, 'start'])
            ->middleware('permission:tenants.update')
            ->name('tenants.integrations.zoho.oauth.start');
        Route::get('/tenants/{tenant}/integrations/zoho/oauth/callback', [\App\Http\Controllers\TenantZohoOAuthController::class, 'callback'])
            ->middleware('permission:tenants.update')
            ->name('tenants.integrations.zoho.oauth.callback');
        Route::get('/tenants/{tenant}/integration/crm-users', [\App\Http\Controllers\TenantController::class, 'integrationCrmUsers'])
            ->middleware('permission:tenants.view')
            ->name('tenants.integration-crm-users');
    });
