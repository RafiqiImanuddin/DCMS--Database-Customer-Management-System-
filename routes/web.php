<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BroadcastMediaController;
use App\Http\Controllers\BroadcastReportController;
use App\Http\Controllers\BroadcastTemplateController;
use App\Http\Controllers\CrmFollowUpController;
use App\Http\Controllers\CrossSellingImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeSettingController;
use App\Http\Controllers\EncryptedRouteController;
use App\Http\Controllers\GuidanceController;
use App\Http\Controllers\LeadCustomerController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RepeatOrderPredictionController;
use App\Http\Controllers\SalesMonitoringController;
use App\Http\Controllers\WatzapSettingController;
use App\Http\Controllers\WorkspaceSosmedController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
});

// Endpoint publik untuk akses file media broadcast (agar WatZap server dapat mengunduh gambar)
Route::get('/media/broadcasts/{media}/{filename?}', [BroadcastMediaController::class, 'show'])->name('broadcasts.media.show');

// Live Dashboard Publik (Views Only: Report Matrix Sosmed & Jadwal Shift Karyawan - Tanpa Login)
Route::get('/public-dashboard', [\App\Http\Controllers\PublicDashboardController::class, 'index'])->name('public.dashboard');
Route::get('/display', [\App\Http\Controllers\PublicDashboardController::class, 'index']);
Route::get('/live-dashboard', [\App\Http\Controllers\PublicDashboardController::class, 'index']);

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:5,1');
    Route::match(['get', 'post'], '/login/guest', [AuthController::class, 'loginAsGuest'])->name('login.guest');
    Route::get('/register', [\App\Http\Controllers\UserController::class, 'create'])->name('register');
    Route::post('/register', [\App\Http\Controllers\UserController::class, 'store'])->name('register.store')->middleware('throttle:5,1');
    Route::get('/register/verify-otp', [\App\Http\Controllers\UserController::class, 'showOtpForm'])->name('register.otp.form');
    Route::post('/register/verify-otp', [\App\Http\Controllers\UserController::class, 'verifyOtp'])->name('register.otp.verify')->middleware('throttle:10,1');
    Route::post('/register/resend-otp', [\App\Http\Controllers\UserController::class, 'resendOtp'])->name('register.otp.resend')->middleware('throttle:3,1');
    Route::post('/register/cancel', [\App\Http\Controllers\UserController::class, 'cancelRegistration'])->name('register.cancel');
});

Route::middleware('auth')->group(function () {
    // Gateway Routing Terenkripsi (Semua modul DCMS & Workspace - Format xxxx-xxxx-xxxx)
    Route::get('/r/{token}', EncryptedRouteController::class)->name('encrypted.route');
    Route::get('/app/{token}', EncryptedRouteController::class);
    Route::get('/{token}', EncryptedRouteController::class)
        ->where('token', '^[a-zA-Z0-9]{4}-[a-zA-Z0-9]{4}-[a-zA-Z0-9]{4}$');

    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/first-login/password', [AuthController::class, 'showFirstLoginPasswordForm'])->name('first-login.password.form');
    Route::post('/first-login/password', [AuthController::class, 'storeFirstLoginPassword'])->name('first-login.password.store');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Dashboard Repeat Order dialihkan langsung ke Master Customer
    Route::get('/repeat-orders', fn () => redirect()->route('predictions.index'))->name('repeat-orders.dashboard');

    // Fitur Import Data (Khusus Superadmin)
    Route::get('/imports/template', [CrossSellingImportController::class, 'template'])->name('imports.template');
    Route::get('/imports/template-turnover', [CrossSellingImportController::class, 'templateTurnover'])->name('imports.template_turnover');
    Route::get('/imports', [CrossSellingImportController::class, 'index'])->name('imports.index');
    Route::post('/imports', [CrossSellingImportController::class, 'store'])->name('imports.store');
    Route::get('/imports/{import}/status', [CrossSellingImportController::class, 'status'])->name('imports.status');
    Route::delete('/imports/bulk', [CrossSellingImportController::class, 'bulkDestroy'])->name('imports.bulk_destroy');
    Route::delete('/imports/turnover-bulk', [CrossSellingImportController::class, 'bulkDestroyTurnover'])->name('imports.bulk_destroy_turnover');
    Route::delete('/imports/{import}', [CrossSellingImportController::class, 'destroy'])->name('imports.destroy');
    Route::delete('/imports/turnover/{import}', [CrossSellingImportController::class, 'destroyTurnover'])->name('imports.destroy_turnover');
    Route::get('/imports/{import}', fn () => redirect()->route('imports.index'));
    Route::get('/imports/turnover/{import}', fn () => redirect()->route('imports.index'));

    // Fitur Data Master Customer & Download (Sudah Terpadu dengan Repeat Order Dashboard)
    Route::get('/predictions/download', [RepeatOrderPredictionController::class, 'download'])->name('predictions.download');
    Route::post('/predictions/rebuild', [RepeatOrderPredictionController::class, 'rebuild'])->name('predictions.rebuild');
    Route::get('/predictions', RepeatOrderPredictionController::class)->name('predictions.index');
    Route::post('/predictions/assign', [LeadCustomerController::class, 'assign'])->name('predictions.assign');
    Route::post('/predictions/assign-sosmed', [RepeatOrderPredictionController::class, 'assignSosmed'])->name('predictions.assign_sosmed');

    // Fitur Leads Customer & Download
    Route::get('/leads/download', [LeadCustomerController::class, 'download'])->name('leads.download');
    Route::get('/leads/import-template', [LeadCustomerController::class, 'downloadImportTemplate'])->name('leads.import_template');
    Route::get('/leads/lose-keep/preview', [LeadCustomerController::class, 'previewLoseKeepLeads'])->name('leads.lose_keep.preview');
    Route::post('/leads/lose-keep/import', [LeadCustomerController::class, 'importLoseKeepLeads'])->name('leads.lose_keep.import');
    Route::get('/leads', [LeadCustomerController::class, 'index'])->name('leads.index');
    Route::post('/leads', [LeadCustomerController::class, 'store'])->name('leads.store');
    Route::delete('/leads/bulk', [LeadCustomerController::class, 'bulkDestroy'])->name('leads.bulkDestroy');
    Route::delete('/leads/all', [LeadCustomerController::class, 'destroyAll'])->name('leads.destroyAll');
    Route::delete('/leads/{lead}', [LeadCustomerController::class, 'destroy'])->name('leads.destroy');

    // Fitur CRM Follow-Up Hasil Broadcast (Multi-User: Manager semua data, Admin per kode admin sosmed)
    Route::get('/crm', [CrmFollowUpController::class, 'index'])->name('crm.index');
    Route::get('/crm/export', [CrmFollowUpController::class, 'export'])->name('crm.export');
    Route::post('/crm/sync', [CrmFollowUpController::class, 'sync'])->name('crm.sync');
    Route::post('/crm/bulk-assign', [CrmFollowUpController::class, 'bulkAssign'])->name('crm.bulk_assign');
    Route::patch('/crm/{crm}', [CrmFollowUpController::class, 'update'])->name('crm.update');
    Route::delete('/crm/{crm}', [CrmFollowUpController::class, 'destroy'])->name('crm.destroy');

    // Fitur Broadcast, Template & Download
    Route::get('/broadcasts/template-feed/products', [BroadcastReportController::class, 'templateFeedProducts'])->name('broadcasts.template_feed.products');
    Route::get('/broadcasts/template-feed/photo', [BroadcastReportController::class, 'templateFeedPhoto'])->name('broadcasts.template_feed.photo');
    Route::get('/broadcasts/templates', [BroadcastTemplateController::class, 'index'])->name('broadcasts.templates.index');
    Route::post('/broadcasts/templates', [BroadcastTemplateController::class, 'store'])->name('broadcasts.templates.store');
    Route::put('/broadcasts/templates/{template}', [BroadcastTemplateController::class, 'update'])->name('broadcasts.templates.update');
    Route::delete('/broadcasts/templates/{template}', [BroadcastTemplateController::class, 'destroy'])->name('broadcasts.templates.destroy');

    Route::get('/broadcasts', [BroadcastReportController::class, 'index'])->name('broadcasts.index');
    Route::get('/broadcasts/download', [BroadcastReportController::class, 'download'])->name('broadcasts.download');
    Route::get('/broadcasts/batches/{batch}', [BroadcastReportController::class, 'showBatch'])->name('broadcasts.batches.show');
    Route::match(['get', 'post'], '/broadcasts/batches/{batch}/resume-data', [BroadcastReportController::class, 'resumeBatchData'])->name('broadcasts.batches.resume_data');
    Route::get('/broadcasts/batches/{batch}/download', [BroadcastReportController::class, 'downloadBatch'])->name('broadcasts.batches.download');

    // Menu Pricelist & Skema Gadget (Superadmin View-Only)
    Route::get('/pricelist', [\App\Http\Controllers\PricelistController::class, 'index'])->name('pricelist.index');
    Route::post('/pricelist/refresh', [\App\Http\Controllers\PricelistController::class, 'updateFromExcel'])->name('pricelist.refresh');
    Route::post('/pricelist/sync-dropbox', [\App\Http\Controllers\PricelistController::class, 'syncDropbox'])->name('pricelist.sync_dropbox');
    Route::get('/pricelist/check-status', [\App\Http\Controllers\PricelistController::class, 'checkDropboxStatus'])->name('pricelist.check_status');
    Route::delete('/broadcasts/batches/{batch}', [BroadcastReportController::class, 'destroyBatch'])->name('broadcasts.batches.destroy');
    Route::post('/broadcasts/bulk', [BroadcastReportController::class, 'bulkStore'])->name('broadcasts.bulk');
    Route::post('/broadcasts/init-batch', [BroadcastReportController::class, 'initBatch'])->name('broadcasts.init_batch');
    Route::post('/broadcasts/send-item', [BroadcastReportController::class, 'sendItem'])->name('broadcasts.send_item');
    Route::post('/broadcasts/pause-batch', [BroadcastReportController::class, 'pauseBatch'])->name('broadcasts.pause_batch');
    Route::post('/broadcasts/finish-batch', [BroadcastReportController::class, 'finishBatch'])->name('broadcasts.finish_batch');
    Route::post('/broadcasts/settings', [BroadcastReportController::class, 'updateSettings'])->name('broadcasts.settings.update');
    Route::post('/broadcasts/reset-cycle', [BroadcastReportController::class, 'resetCycle'])->name('broadcasts.reset-cycle');
    Route::delete('/broadcasts/{report}', [BroadcastReportController::class, 'destroy'])->name('broadcasts.destroy');
    Route::post('/predictions/{prediction}/broadcast', [BroadcastReportController::class, 'store'])->name('broadcasts.store');

    // Setup & Pengaturan WhatsApp Gateway (One Gateway Baileys Bot)
    Route::get('/whatsapp', [WatzapSettingController::class, 'index'])->name('whatsapp.index');
    Route::get('/settings/watzap', [WatzapSettingController::class, 'index'])->name('settings.watzap.index');
    Route::post('/settings/watzap', [WatzapSettingController::class, 'update'])->name('settings.watzap.update');
    Route::post('/settings/watzap/test-send', [WatzapSettingController::class, 'testSend'])->name('settings.watzap.test_send');
    Route::post('/settings/watzap/check-baileys', [WatzapSettingController::class, 'checkBaileys'])->name('settings.watzap.check_baileys');
    Route::post('/settings/watzap/reset-baileys', [WatzapSettingController::class, 'resetBaileys'])->name('settings.watzap.reset_baileys');
    Route::post('/settings/watzap/devices', [WatzapSettingController::class, 'storeDevice'])->name('settings.watzap.devices.store');
    Route::patch('/settings/watzap/devices/{device}', [WatzapSettingController::class, 'updateDevice'])->name('settings.watzap.devices.update');
    Route::post('/settings/watzap/devices/{device}/check', [WatzapSettingController::class, 'checkDevice'])->name('settings.watzap.devices.check');
    Route::post('/settings/watzap/devices/{device}/pair', [WatzapSettingController::class, 'pairDevice'])->name('settings.watzap.devices.pair');
    Route::post('/settings/watzap/devices/{device}/reset', [WatzapSettingController::class, 'resetDevice'])->name('settings.watzap.devices.reset');
    Route::delete('/settings/watzap/devices/{device}', [WatzapSettingController::class, 'destroyDevice'])->name('settings.watzap.devices.destroy');
    Route::get('/settings/baileys-logs', [WatzapSettingController::class, 'baileysLogs'])->name('settings.baileys_logs.index');
    Route::get('/api/settings/baileys-logs/data', [WatzapSettingController::class, 'baileysLogsData'])->name('api.settings.baileys_logs_data');
    Route::post('/api/settings/baileys-logs/trigger-cron', [WatzapSettingController::class, 'triggerCron'])->name('api.settings.baileys_logs_trigger_cron');

    // Dashboard Manager: Monitoring Kinerja Admin Sales (Manager & Admin)
    Route::get('/monitoring/sales', [SalesMonitoringController::class, 'index'])->name('monitoring.sales.index');
    Route::post('/monitoring/sales/assessments', [SalesMonitoringController::class, 'storeAssessment'])->name('monitoring.sales.assessment.store');
    Route::get('/monitoring/sales/assessments/{assessment}', [SalesMonitoringController::class, 'showAssessment'])->name('monitoring.sales.assessment.show');
    Route::post('/monitoring/sales/assessments/{assessment}/send-wa', [SalesMonitoringController::class, 'sendAssessmentWhatsApp'])->name('monitoring.sales.assessment.send_wa');
    Route::get('/monitoring/sales/export', [SalesMonitoringController::class, 'export'])->name('monitoring.sales.export');
    Route::post('/monitoring/sales/auto-sync', [SalesMonitoringController::class, 'autoSyncMetrics'])->name('monitoring.sales.auto_sync');

    // Dashboard Manager: Pembuat Surat Penawaran Harga
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::get('/quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
    Route::post('/quotations', [QuotationController::class, 'store'])->name('quotations.store');
    Route::get('/quotations/pricelist/search', [QuotationController::class, 'searchPricelist'])->name('quotations.pricelist.search');
    Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
    Route::get('/quotations/{quotation}/edit', [QuotationController::class, 'edit'])->name('quotations.edit');
    Route::put('/quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
    Route::delete('/quotations/{quotation}', [QuotationController::class, 'destroy'])->name('quotations.destroy');
    Route::post('/quotations/{quotation}/duplicate', [QuotationController::class, 'duplicate'])->name('quotations.duplicate');
    Route::get('/quotations/{quotation}/print', [QuotationController::class, 'print'])->name('quotations.print');

    // Dashboard Manager: Kelola Jadwal Shift Admin Sosmed
    Route::get('/shifts', [\App\Http\Controllers\SosmedShiftController::class, 'index'])->name('shifts.index');
    Route::post('/shifts', [\App\Http\Controllers\SosmedShiftController::class, 'store'])->name('shifts.store');
    Route::post('/shifts/batch', [\App\Http\Controllers\SosmedShiftController::class, 'batchStore'])->name('shifts.batch');
    Route::put('/shifts/{shift}', [\App\Http\Controllers\SosmedShiftController::class, 'update'])->name('shifts.update');
    Route::delete('/shifts/{shift}', [\App\Http\Controllers\SosmedShiftController::class, 'destroy'])->name('shifts.destroy');

    // Pengaturan Data Karyawan & Bobot Penilaian KPI
    Route::get('/settings/karyawan', [EmployeeSettingController::class, 'index'])->name('settings.karyawan.index');
    Route::post('/settings/karyawan', [EmployeeSettingController::class, 'storeEmployee'])->name('settings.karyawan.store');
    Route::put('/settings/karyawan/{employee}', [EmployeeSettingController::class, 'updateEmployee'])->name('settings.karyawan.update');
    Route::delete('/settings/karyawan/{employee}', [EmployeeSettingController::class, 'destroyEmployee'])->name('settings.karyawan.destroy');
    Route::post('/settings/kpi-weights', [EmployeeSettingController::class, 'updateKpiWeights'])->name('settings.kpi_weights.update');
    Route::post('/settings/kpi-criteria', [EmployeeSettingController::class, 'storeKpiCriterion'])->name('settings.kpi_criteria.store');
    Route::put('/settings/kpi-criteria/{criterion}', [EmployeeSettingController::class, 'updateKpiCriterion'])->name('settings.kpi_criteria.update');
    Route::delete('/settings/kpi-criteria/{criterion}', [EmployeeSettingController::class, 'destroyKpiCriterion'])->name('settings.kpi_criteria.destroy');
    Route::post('/settings/monthly-targets', [EmployeeSettingController::class, 'updateMonthlyTargets'])->name('settings.monthly_targets.update');

    // Guidance & SOP (Rumus Potensi & Penilaian untuk Superadmin, Guidance Umum untuk Staff, serta Modul Step-by-Step)
    Route::get('/guidance', [GuidanceController::class, 'index'])->name('guidance.index');
    Route::post('/guidance/modules', [GuidanceController::class, 'saveModule'])->name('guidance.modules.save');
    Route::post('/guidance/modules/reset', [GuidanceController::class, 'resetModules'])->name('guidance.modules.reset');
    Route::delete('/guidance/modules/{moduleId}', [GuidanceController::class, 'deleteModule'])->name('guidance.modules.destroy');
    Route::post('/guidance/dismiss', [GuidanceController::class, 'dismissLoginPrompt'])->name('guidance.dismiss');

    // Manajemen Akun & Checklist Hak Akses Fitur (Khusus Superadmin)
    Route::get('/settings/users', [\App\Http\Controllers\UserController::class, 'manageUsers'])->name('settings.users.index');
    Route::post('/settings/users', [\App\Http\Controllers\UserController::class, 'storeByAdmin'])->name('settings.users.store');
    Route::post('/settings/users/generate-sosmed', [\App\Http\Controllers\UserController::class, 'generateSosmedAccounts'])->name('settings.users.generate_sosmed');
    Route::post('/settings/users/seed-default-sosmed', [\App\Http\Controllers\UserController::class, 'seedDefaultSosmedAccounts'])->name('settings.users.seed_default_sosmed');
    Route::post('/settings/users/leave-impersonation', [\App\Http\Controllers\UserController::class, 'leaveImpersonation'])->name('settings.users.leave_impersonation');
    Route::post('/settings/users/{user}/force-first-login', [\App\Http\Controllers\UserController::class, 'forceFirstLogin'])->name('settings.users.force_first_login');
    Route::post('/settings/users/{user}/login-as', [\App\Http\Controllers\UserController::class, 'impersonate'])->name('settings.users.login_as');
    Route::post('/settings/users/sync-sosmed-defaults', [\App\Http\Controllers\UserController::class, 'syncSosmedDefaultPermissions'])->name('settings.users.sync_sosmed_defaults');
    Route::put('/settings/users/{user}/permissions', [\App\Http\Controllers\UserController::class, 'updatePermissions'])->name('settings.users.permissions.update');
    Route::delete('/settings/users/{user}', [\App\Http\Controllers\UserController::class, 'destroy'])->name('settings.users.destroy');

    // Pengaturan Akun Sendiri (Untuk semua user yang login)
    Route::get('/settings/profile', [\App\Http\Controllers\UserController::class, 'profile'])->name('profile.edit');
    Route::put('/settings/profile', [\App\Http\Controllers\UserController::class, 'updateProfile'])->name('profile.update');
    Route::put('/settings/profile/password', [\App\Http\Controllers\UserController::class, 'updatePassword'])->name('profile.password');
    Route::post('/settings/profile/toggle-live-chat-widget', [\App\Http\Controllers\UserController::class, 'toggleLiveChatWidget'])->name('settings.profile.toggle_live_chat_widget');

    // Modul Terintegrasi: Workspace Sosmed (Sosmed KPI, Report, Cek AR, Keep & Follow-Up)
    Route::get('/workspace-sosmed/{token?}', [WorkspaceSosmedController::class, 'index'])->name('workspace-sosmed.index');
});

// Workspace Sosmed API Endpoints (REPORT Engine)
Route::prefix('api')->group(function () {
    Route::get('/database-status', [WorkspaceSosmedController::class, 'databaseStatus'])->name('api.sosmed.database_status');
    Route::get('/workspace-settings', [WorkspaceSosmedController::class, 'workspaceSettings'])->name('api.sosmed.workspace_settings');
    Route::match(['get', 'post'], '/monthly-targets', [WorkspaceSosmedController::class, 'monthlyTargets'])->name('api.sosmed.monthly_targets');
    Route::match(['get', 'post'], '/sales-photos', [WorkspaceSosmedController::class, 'salesPhotos'])->name('api.sosmed.sales_photos');
    Route::match(['get', 'post'], '/monthly-archives', [WorkspaceSosmedController::class, 'monthlyArchives'])->name('api.sosmed.monthly_archives');
    Route::get('/sync-keep', [WorkspaceSosmedController::class, 'syncKeep'])->name('api.sosmed.sync_keep');
    Route::match(['get', 'post'], '/update-keep-status', [WorkspaceSosmedController::class, 'updateKeepStatus'])->name('api.sosmed.update_keep_status');
    Route::match(['get', 'post'], '/update-report-ar', [WorkspaceSosmedController::class, 'updateReportAr'])->name('api.sosmed.update_report_ar');
    Route::match(['get', 'post'], '/update-keep-phone', [WorkspaceSosmedController::class, 'updateKeepPhone'])->name('api.sosmed.update_keep_phone');
    Route::match(['get', 'post'], '/assign-keep-fu', [WorkspaceSosmedController::class, 'assignKeepFU'])->name('api.sosmed.assign_keep_fu');
    Route::match(['get', 'post', 'delete'], '/delete-keep', [WorkspaceSosmedController::class, 'deleteKeep'])->name('api.sosmed.delete_keep');
    Route::match(['get', 'post'], '/toggle-keep-delete', [WorkspaceSosmedController::class, 'toggleKeepDeleteFeature'])->name('api.sosmed.toggle_keep_delete');
    Route::match(['get', 'post'], '/fonnte-webhook', [\App\Http\Controllers\Api\SosmedKeepWebhookController::class, 'handle'])->name('api.fonnte_webhook');
    Route::get('/sosmed-keeps', [\App\Http\Controllers\Api\SosmedKeepWebhookController::class, 'getKeeps'])->name('api.sosmed.get_keeps');
    Route::get('/sosmed-keeps/kpi-summary', [\App\Http\Controllers\Api\SosmedKeepWebhookController::class, 'getKeepsKpiSummary'])->name('api.sosmed.keeps_kpi_summary');
    Route::get('/sosmed-keeps/latest', [\App\Http\Controllers\Api\SosmedKeepWebhookController::class, 'getLatestKeeps'])->name('api.sosmed.get_latest_keeps');
    Route::get('/sosmed-keeps/google-sheet-status', [WorkspaceSosmedController::class, 'googleSheetKeepStatus'])->name('api.sosmed.google_sheet_status');
    Route::post('/sosmed-keeps/import-google-sheet', [WorkspaceSosmedController::class, 'importKeepGoogleSheet'])->name('api.sosmed.import_google_sheet');
    Route::post('/chat-ai', [WorkspaceSosmedController::class, 'chatAi'])->name('api.sosmed.chat_ai');
    Route::post('/watzap-send', [WorkspaceSosmedController::class, 'watzapSend'])->name('api.sosmed.watzap_send');
    Route::post('/watzap-subscribe', [WorkspaceSosmedController::class, 'watzapSubscribe'])->name('api.sosmed.watzap_subscribe');
    Route::match(['get', 'post'], '/watzap-webhook', [WorkspaceSosmedController::class, 'watzapWebhook'])->name('api.sosmed.watzap_webhook');
    Route::match(['get', 'post', 'delete'], '/baileys-session', [WorkspaceSosmedController::class, 'baileysSession'])->name('api.sosmed.baileys_session');
    Route::get('/watzap-status', [WorkspaceSosmedController::class, 'watzapStatus'])->name('api.sosmed.watzap_status');
    Route::match(['get', 'post'], '/omni-resolve', [WorkspaceSosmedController::class, 'omniResolve'])->name('api.sosmed.omni_resolve');
    Route::post('/omni-delete-chats', [WorkspaceSosmedController::class, 'deleteOmniChats'])->name('api.sosmed.omni_delete_chats');
    Route::get('/watzap-media', [WorkspaceSosmedController::class, 'watzapMedia'])->name('api.sosmed.watzap_media');
    Route::get('/whatsapp-profile-pic', [WorkspaceSosmedController::class, 'whatsappProfilePic'])->name('api.sosmed.whatsapp_profile_pic');
    Route::post('/watzap-simulate-receive', [WorkspaceSosmedController::class, 'watzapSimulateReceive'])->name('api.sosmed.watzap_simulate_receive');
    Route::match(['get', 'delete'], '/get-excel', [WorkspaceSosmedController::class, 'getExcel'])->name('api.sosmed.get_excel');
    Route::post('/save-excel', [WorkspaceSosmedController::class, 'saveExcel'])->name('api.sosmed.save_excel');
    Route::post('/upload-excel-chunk', [WorkspaceSosmedController::class, 'uploadExcelChunk'])->name('api.sosmed.upload_excel_chunk');
    Route::get('/search-ar', [WorkspaceSosmedController::class, 'searchAr'])->name('api.sosmed.search_ar');
    Route::get('/turnover-records', [WorkspaceSosmedController::class, 'turnoverRecords'])->name('api.sosmed.turnover_records');
    Route::get('/croselling-records', [WorkspaceSosmedController::class, 'crosellingRecords'])->name('api.sosmed.croselling_records');
    Route::match(['get', 'post'], '/ar-claims', [WorkspaceSosmedController::class, 'arClaims'])->name('api.sosmed.ar_claims');
    Route::get('/auto-fu-h1', [WorkspaceSosmedController::class, 'autoFuH1Data'])->name('api.sosmed.auto_fu_h1_data');
    Route::post('/auto-fu-h1/send-digest', [WorkspaceSosmedController::class, 'autoFuH1SendDigest'])->name('api.sosmed.auto_fu_h1_send_digest');
    Route::post('/auto-fu-h1/settings', [WorkspaceSosmedController::class, 'autoFuH1SaveSettings'])->name('api.sosmed.auto_fu_h1_save_settings');
    Route::post('/auto-fu-h1/update-pic-phone', [WorkspaceSosmedController::class, 'autoFuH1UpdatePicPhone'])->name('api.sosmed.auto_fu_h1_update_pic_phone');
    Route::get('/notifications', [\App\Http\Controllers\ActivityNotificationController::class, 'index'])->name('api.notifications.index');
    Route::delete('/notifications', [\App\Http\Controllers\ActivityNotificationController::class, 'clear'])->name('api.notifications.clear');
});

// Backward compatibility alias jika dipanggil langsung tanpa prefix /api
Route::match(['get', 'post'], '/watzap-webhook', [WorkspaceSosmedController::class, 'watzapWebhook']);
Route::match(['get', 'post'], '/fonnte-webhook', [\App\Http\Controllers\Api\SosmedKeepWebhookController::class, 'handle']);
Route::match(['get', 'post'], '/webhook/fonnte-keep', [\App\Http\Controllers\Api\SosmedKeepWebhookController::class, 'handle']);

// Route Helper untuk migrasi database & clear cache via browser (solusi cPanel tanpa Terminal)
Route::get('/system/migrate', function (\Illuminate\Http\Request $request) {
    if ($request->query('key') !== 'dcms2026') {
        abort(403, 'Akses Ditolak. Gunakan parameter key yang benar: ?key=dcms2026');
    }

    $action = strtolower((string) $request->query('action', 'migrate'));
    $actionOutput = '';
    $actionTitle = 'DATABASE MIGRATION & OPTIMIZATION';

    try {
        if ($action === 'import-keeps') {
            $actionTitle = 'IMPOR DATA KEEP DARI CSV';
            \Illuminate\Support\Facades\Artisan::call('keep:import-csv', ['--truncate' => true]);
            $actionOutput = \Illuminate\Support\Facades\Artisan::output();
        } elseif ($action === 'sync-google-sheet') {
            $actionTitle = 'SINKRONISASI DATA KEEP DARI GOOGLE SPREADSHEET';
            $args = ['--latest-only' => $request->query('scope') === 'latest'];
            if ($request->boolean('truncate')) {
                $args['--truncate'] = true;
            }
            \Illuminate\Support\Facades\Artisan::call('keep:sync-google-sheet', $args);
            $actionOutput = \Illuminate\Support\Facades\Artisan::output();
        } elseif ($action === 'export-core') {
            $actionTitle = 'EKSPOR CORE DATABASE SQL & DATA KEEP';
            \Illuminate\Support\Facades\Artisan::call('db:export-cpanel');
            $actionOutput = \Illuminate\Support\Facades\Artisan::output();
        } elseif ($action === 'match-cross-selling') {
            $actionTitle = 'PENCOCOKAN FORMAT KEEP VS CROSS-SELLING (CLOSING WIN)';
            \Illuminate\Support\Facades\Artisan::call('keep:match-cross-selling');
            $actionOutput = \Illuminate\Support\Facades\Artisan::output();
        } elseif ($action === 'clean-duplicate-keeps') {
            $actionTitle = 'PEMBERSIHAN DUPLIKASI DATA FORMAT KEEP';
            $duplicates = \App\Models\SosmedKeep::whereNotNull('nomor_wa')
                ->where('nomor_wa', '!=', '')
                ->select('nomor_wa', 'barang_keep', 'grup_id', \Illuminate\Support\Facades\DB::raw('COUNT(*) as total'))
                ->groupBy('nomor_wa', 'barang_keep', 'grup_id')
                ->having('total', '>', 1)
                ->get();

            $deletedCount = 0;
            foreach ($duplicates as $dup) {
                $query = \App\Models\SosmedKeep::where('nomor_wa', $dup->nomor_wa)
                    ->where('barang_keep', $dup->barang_keep);
                if (! empty($dup->grup_id)) {
                    $query->where('grup_id', $dup->grup_id);
                }
                $rows = $query->orderByDesc('id')->get();

                // Cari baris yang paling lengkap (misal yang sudah di-claim ON PROGRESS / WIN)
                $keepRow = $rows->first(fn ($r) => in_array(strtoupper((string) $r->status), ['ON PROGRESS', 'WIN', 'LOSE']) || ! empty($r->nomor_fu))
                    ?? $rows->first();

                foreach ($rows as $r) {
                    if ($r->id !== $keepRow->id) {
                        $r->delete();
                        $deletedCount++;
                    }
                }
            }
            $actionOutput = "Berhasil membersihkan {$deletedCount} baris data keep duplikat!\nData keep yang memiliki status aktif (On Progress / Win) dan nomor follow up tetap dipertahankan.";
        } elseif ($action === 'cron' || $action === 'auto-fu-h1') {
            $actionTitle = 'EKSEKUSI CRON AUTO FOLLOW-UP H+1 STRICT 24 JAM';
            @set_time_limit(300);
            \Illuminate\Support\Facades\Artisan::call('keep:send-auto-fu-h1');
            $actionOutput = \Illuminate\Support\Facades\Artisan::output() ?: "Tidak ada format keep yang jatuh tempo saat ini.";
        } else {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            $migrateOutput = \Illuminate\Support\Facades\Artisan::output();

            \Illuminate\Support\Facades\Artisan::call('optimize:clear');
            $clearOutput = \Illuminate\Support\Facades\Artisan::output();

            $actionOutput = ($migrateOutput ?: "Semua tabel database sudah yang terbaru (Nothing to migrate).\n")
                . "\n🧹 === CLEAR CACHE & OPTIMIZATION ===\n\n" . $clearOutput;

            // Auto-Fix Cabang SESQ untuk format keep yang memuat teks SESQ tapi masih terlabeli BATAS KOTA/BBK
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('sosmed_keeps')) {
                    $sesqUpdated = \Illuminate\Support\Facades\DB::table('sosmed_keeps')
                        ->where(function ($q) {
                            $q->where('catatan', 'LIKE', '%SESQ%')
                              ->orWhere('remarks', 'LIKE', '%SESQ%')
                              ->orWhere('barang_keep', 'LIKE', '%SESQ%')
                              ->orWhere('catatan', 'LIKE', '%SES Q%')
                              ->orWhere('remarks', 'LIKE', '%SES Q%')
                              ->orWhere('catatan', 'LIKE', '%SES QMALL%');
                        })
                        ->where(function ($q) {
                            $q->whereIn('cabang', ['BATAS KOTA', 'BBK', 'GM BBK - QMALL', '-', '', null])
                              ->orWhereNull('cabang');
                        })
                        ->update(['cabang' => 'SESQ']);
                    if ($sesqUpdated > 0) {
                        $actionOutput .= "\n✅ Auto-Fix SESQ: Berhasil memperbarui {$sesqUpdated} data keep menjadi cabang 'SESQ'.\n";
                    }
                }
            } catch (\Throwable) {}
        }

        $totalKeeps = \Illuminate\Support\Facades\Schema::hasTable('sosmed_keeps')
            ? \Illuminate\Support\Facades\DB::table('sosmed_keeps')->count()
            : 0;
        $totalUsers = \Illuminate\Support\Facades\Schema::hasTable('users')
            ? \Illuminate\Support\Facades\DB::table('users')->count()
            : 0;

        $phpInfo = sprintf(
            "PHP Version       : %s\nupload_max_filesize: %s\npost_max_size      : %s\nmemory_limit       : %s\nmax_execution_time : %ss",
            PHP_VERSION,
            ini_get('upload_max_filesize') ?: 'N/A',
            ini_get('post_max_size') ?: 'N/A',
            ini_get('memory_limit') ?: 'N/A',
            ini_get('max_execution_time') ?: 'N/A'
        );

        $actionsHtml = <<<HTML
<div style="margin: 20px 0; display: flex; gap: 10px; flex-wrap: wrap;">
    <a href="?key=dcms2026&action=migrate" style="background:#2563eb; color:#fff; text-decoration:none; padding:10px 16px; border-radius:8px; font-weight:bold; font-size:13px;">⚡ 1. Jalankan Migrasi Skema</a>
    <a href="?key=dcms2026&action=import-keeps" style="background:#059669; color:#fff; text-decoration:none; padding:10px 16px; border-radius:8px; font-weight:bold; font-size:13px;">📥 2. Impor 13k+ Data Keep dari CSV</a>
    <a href="?key=dcms2026&action=sync-google-sheet" style="background:#d97706; color:#fff; text-decoration:none; padding:10px 16px; border-radius:8px; font-weight:bold; font-size:13px;">🔄 3. Sinkronisasi Langsung dari Google Sheet</a>
    <a href="?key=dcms2026&action=match-cross-selling" style="background:#7c3aed; color:#fff; text-decoration:none; padding:10px 16px; border-radius:8px; font-weight:bold; font-size:13px;">🎯 4. Cocokkan Keep vs Cross-Selling</a>
    <a href="?key=dcms2026&action=clean-duplicate-keeps" style="background:#e11d48; color:#fff; text-decoration:none; padding:10px 16px; border-radius:8px; font-weight:bold; font-size:13px;">🧹 5. Bersihkan Data Keep Duplikat</a>
    <a href="?key=dcms2026&action=auto-fu-h1" style="background:#0d9488; color:#fff; text-decoration:none; padding:10px 16px; border-radius:8px; font-weight:bold; font-size:13px;">⏰ 6. Eksekusi Auto Follow-Up H+1 (Strict 24h)</a>
    <a href="?key=dcms2026&action=export-core" style="background:#4b5563; color:#fff; text-decoration:none; padding:10px 16px; border-radius:8px; font-weight:bold; font-size:13px;">📦 7. Generate Ulang Core Dump</a>
</div>
HTML;

        return response('<div style="background:#0f172a; color:#f8fafc; padding:30px; font-family:monospace; font-size:14px; border-radius:12px; line-height:1.6; max-width:900px; margin:20px auto; box-shadow:0 10px 25px -5px rgba(0,0,0,0.5);">'
            . '<h2 style="color:#38bdf8; margin:0 0 10px 0;">🚀 DCMS DATABASE MANAGEMENT CONSOLE</h2>'
            . '<p style="color:#94a3b8; margin:0 0 15px 0;">Panel kontrol migrasi mandiri dan migrasi data untuk hosting cPanel.</p>'
            . $actionsHtml
            . '<div style="background:#1e293b; padding:15px; border-radius:8px; margin:15px 0; border-left:4px solid #10b981;">'
            . '📊 <strong>Status Database:</strong> ' . number_format($totalUsers) . ' Pengguna | ' . number_format($totalKeeps) . ' Data Keep Tercatat'
            . '</div>'
            . '<h3 style="color:#10b981; margin:20px 0 10px 0;">=== ' . $actionTitle . ' ===</h3>'
            . '<pre style="color:#a7f3d0; background:#020617; padding:16px; border-radius:8px; overflow-x:auto;">' . htmlspecialchars($actionOutput) . '</pre>'
            . '<h3 style="color:#94a3b8; margin:20px 0 10px 0;">⚙️ === SERVER ENVIRONMENT ===</h3>'
            . '<pre style="color:#cbd5e1; background:#020617; padding:16px; border-radius:8px; overflow-x:auto;">' . htmlspecialchars($phpInfo) . '</pre>'
            . '<div style="margin-top:20px; color:#10b981; font-weight:bold;">✅ PROSES SELESAI DENGAN SUKSES!</div>'
            . '</div>');
    } catch (\Throwable $e) {
        return response('<div style="background:#0f172a; color:#ef4444; padding:30px; font-family:monospace; font-size:14px; border-radius:12px; line-height:1.6; max-width:900px; margin:20px auto;">'
            . '<h2 style="color:#f87171; margin:0 0 10px 0;">❌ TERJADI KESALAHAN SAAT MIGRASI</h2>'
            . '<pre style="color:#fca5a5; background:#020617; padding:16px; border-radius:8px; overflow-x:auto;">' . htmlspecialchars($e->getMessage()) . '</pre>'
            . '</div>', 500);
    }
})->name('system.migrate');

Route::get('/system/cron-run', function (\Illuminate\Http\Request $request) {
    if ($request->query('key') !== 'dcms2026') {
        return response()->json(['success' => false, 'message' => 'Akses ditolak. Parameter key salah.'], 403);
    }

    try {
        @ignore_user_abort(true);
        @set_time_limit(180);
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }

        $sheetSyncSummary = null;
        try {
            $sheetSyncSummary = app(\App\Services\GoogleSheetKeepSyncService::class)->runScheduledAutoSyncIfDue(15);
        } catch (\Throwable $sheetErr) {
            \Illuminate\Support\Facades\Log::warning('Scheduled Google Sheet Keep sync error: ' . $sheetErr->getMessage());
        }

        $limit = max(1, min(20, (int) $request->query('limit', 3)));
        \Illuminate\Support\Facades\Artisan::call('keep:send-auto-fu-h1', [
            '--limit' => $limit,
        ]);
        $output = \Illuminate\Support\Facades\Artisan::output();

        return response()->json([
            'success' => true,
            'message' => 'Cron Auto Follow-Up H+1 berhasil dijalankan.',
            'time' => now()->toDateTimeString(),
            'sheet_sync' => $sheetSyncSummary,
            'output' => $output,
        ])->header('X-Accel-Buffering', 'no');
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage(),
        ], 500);
    }
})->name('system.cron_run');

