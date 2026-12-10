<?php

use App\Http\Controllers\SuperAdmin\SuperAdminController;
use App\Http\Controllers\SuperAdmin\SuperAdminBookingController;
use App\Http\Controllers\SuperAdmin\SuperAdminStaffController;
use App\Http\Controllers\SuperAdmin\SuperAdminInventoryController;
use App\Http\Controllers\SuperAdmin\SuperAdminAcUnitController;
use App\Http\Controllers\SuperAdmin\SuperAdminSparePartController;
use App\Http\Controllers\SuperAdmin\SuperAdminSalesController;
use App\Http\Controllers\SuperAdmin\SuperAdminDocumentController;
use App\Http\Controllers\SuperAdmin\SuperAdminAnnouncementController;
use App\Http\Controllers\SuperAdmin\SuperAdminPerformanceController;
use App\Http\Controllers\Shared\CatalogManagementController;
use App\Http\Controllers\Shared\RoleManagementController;
use App\Http\Controllers\Shared\InventoryFolderController;
use App\Http\Controllers\Shared\DisabledBookingDateController;

use App\Http\Controllers\Manager\ManagerDashboardController;
use App\Http\Controllers\Manager\ManagerBookingController;
use App\Http\Controllers\Manager\ManagerBusinessCustomerController;
use App\Http\Controllers\Manager\ManagerAnnouncementController;
use App\Http\Controllers\Manager\ManagerSalesController;

use App\Http\Controllers\AdminAssistant\AdminAssistantDashboardController;
use App\Http\Controllers\AdminAssistant\AdminAssistantStaffController;
use App\Http\Controllers\AdminAssistant\AdminAssistantAcUnitController;
use App\Http\Controllers\AdminAssistant\AdminAssistantSparePartController;
use App\Http\Controllers\AdminAssistant\AdminAssistantSalesController;
use App\Http\Controllers\AdminAssistant\AdminAssistantAnnouncementController;
use App\Http\Controllers\AdminAssistant\AdminAssistantInventoryController;
use App\Http\Controllers\AdminAssistant\AdminAssistantItemOrderController;
use App\Http\Controllers\AdminAssistant\AdminAssistantOcularController;
use App\Http\Controllers\AdminAssistant\AdminAssistantBookingController;

use App\Http\Controllers\ToolsMan\ToolsManDashboardController;
use App\Http\Controllers\ToolsMan\ToolsManInventoryController;
use App\Http\Controllers\ToolsMan\ToolsManSparePartController;
use App\Http\Controllers\ToolsMan\ToolsManAnnouncementController;

use App\Http\Controllers\Technician\TechnicianDashboardController;
use App\Http\Controllers\Technician\TechnicianBookingController;
use App\Http\Controllers\Technician\TechnicianAnnouncementController;
use App\Http\Controllers\Technician\TechnicianPerformanceController;

use App\Http\Controllers\Customer\CustomerDashboardController;
use App\Http\Controllers\Customer\CustomerBookingController;
use App\Http\Controllers\Customer\CustomerItemOrderController;
use App\Http\Controllers\Customer\CustomerFeedbackController;
use App\Http\Controllers\Customer\CustomerComplaintController;
use App\Http\Controllers\Shared\CustomerSupportController;
use App\Http\Controllers\Shared\ReceiptController;
use App\Http\Controllers\Shared\TechnicianTeamController;
use App\Http\Controllers\Shared\ChecklistTemplateController;
use App\Http\Controllers\Shared\ToolChecklistController;
use App\Http\Controllers\Shared\CustomerMasterlistController;
use App\Http\Controllers\Shared\CalendarSummaryController;
use App\Http\Controllers\Shared\LocationAutocompleteController;
use App\Http\Controllers\HeadTechnician\HeadTechnicianDashboardController;
use App\Http\Controllers\UserPresenceController;

use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (\Illuminate\Http\Request $request) {
    if (\Illuminate\Support\Facades\Auth::guard('web')->check()) {
        if ($user = $request->user()) {
            $user->update([
                'is_online' => false,
                'last_seen_at' => now(),
            ]);
        }

        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();
    }

    return Inertia::render('Welcome', [
        'canLogin'       => Route::has('login'),
        'canRegister'    => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion'     => PHP_VERSION,
    ]);
});

// Public & Authenticated Geospatial Address Autocomplete + Forward Geocoding
Route::get('/api/location/autocomplete', [LocationAutocompleteController::class, 'autocomplete'])
    ->name('location.autocomplete');

// Public / Authenticated Official Receipt Cryptographic Verification
Route::get('/verify-receipt/{receiptNumber}/{code}', [ReceiptController::class, 'verify'])
    ->name('receipts.verify');

Route::get('/dashboard', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    return match ((int) auth()->user()->role_id) {
        1 => redirect()->route('super-admin.dashboard'),
        2 => redirect()->route('manager.dashboard'),
        3 => redirect()->route('admin-assistant.dashboard'),
        4 => redirect()->route('tools-man.dashboard'),
        5 => redirect()->route('technician.dashboard'),
        6 => redirect()->route('customer.dashboard'),
        7 => redirect()->route('head-technician.dashboard'),
        default => redirect()->route('login'),
    };
})->middleware(['auth'])->name('dashboard');

// ══════════════════════════════════════════════════════════════════
// Super Admin  (role_id = 1)
// ══════════════════════════════════════════════════════════════════
Route::prefix('super-admin')
    ->middleware(['auth', 'role:1'])
    ->name('super-admin.')
    ->group(function () {

        // ─── Dashboard ───
        Route::controller(SuperAdminController::class)->group(function () {
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/dashboard/data', 'dashboardData')->name('dashboard.data');
        });

        // ─── Bookings ───
        Route::controller(SuperAdminBookingController::class)->group(function () {
            Route::get('/bookings', 'bookingsIndex')->name('bookings.index');
            Route::patch('/bookings/{bookingId}/approve', 'approveBooking')->name('bookings.approve');
            Route::match(['post', 'patch'], '/bookings/{bookingId}/reschedule', 'rescheduleBooking')->name('bookings.reschedule');
            Route::match(['post', 'patch'], '/bookings/{bookingId}/complete', 'completeBooking')->name('bookings.complete');
            Route::patch('/bookings/{bookingId}/invalidate-turnover', 'invalidateTurnover')->name('bookings.invalidate-turnover');
            Route::post('/bookings/{bookingId}/failed-booking/review', 'reviewFailedBooking')->name('bookings.failed.review');
            Route::post('/bookings/{bookingId}/report', 'reportBooking')->name('bookings.report');
            Route::post('/bookings/{bookingId}/report/confirm', 'confirmReportReview')->name('bookings.report.confirm');
            Route::post('/unit-orders/{orderId}/confirm', 'confirmUnitOrder')->name('unit-orders.confirm');
            Route::post('/unit-orders/{orderId}/schedule-installation', 'scheduleUnitOrderInstallation')->name('unit-orders.schedule-installation');
        });

        // ─── Disabled Booking Dates ───
        Route::controller(DisabledBookingDateController::class)->group(function () {
            Route::get('/disabled-dates', 'index')->name('disabled-dates.index');
            Route::post('/disabled-dates', 'store')->name('disabled-dates.store');
            Route::delete('/disabled-dates/{id}', 'destroy')->name('disabled-dates.destroy');
        });

        // ─── Technician Teams ───
        Route::controller(TechnicianTeamController::class)->group(function () {
            Route::get('/teams', 'index')->name('teams.index');
            Route::post('/teams', 'store')->name('teams.store');
            Route::match(['put', 'patch'], '/teams/{teamId}', 'update')->name('teams.update');
            Route::match(['patch', 'delete'], '/teams/{teamId}/archive', 'archive')->name('teams.archive');
            Route::patch('/teams/{teamId}/restore', 'restore')->name('teams.restore');
            Route::delete('/teams/{teamId}', 'destroy')->name('teams.destroy');
            Route::delete('/teams/{teamId}/force-delete', 'forceDelete')->name('teams.force-delete');
            Route::get('/teams/available-technicians', 'availableTechnicians')->name('teams.available-technicians');
            Route::post('/teams/{teamId}/members', 'addMember')->name('teams.members.add');
            Route::delete('/teams/{teamId}/members/{technicianId}', 'removeMember')->name('teams.members.remove');
        });

        // ─── Tool Checklists ───
        Route::controller(ToolChecklistController::class)->group(function () {
            Route::get('/checklists', 'toolsManIndex')->name('checklists.index');
            Route::patch('/checklists/{checklistId}/partial-approve', 'partialApprove')->name('checklists.partial-approve');
            Route::patch('/checklists/{checklistId}/approve', 'approve')->name('checklists.approve');
            Route::patch('/checklists/{checklistId}/items', 'toolsManUpdateItems')->name('checklists.items.update');
            Route::delete('/checklists/{checklistId}/items', 'removeItems')->name('checklists.items.remove');
            Route::patch('/checklists/{checklistId}/items/{itemId}/status', 'updateToolStatus')->name('checklists.items.status');
            Route::patch('/checklists/{checklistId}/items/batch-status', 'batchUpdateToolStatus')->name('checklists.items.batch-status');
            Route::post('/checklists/{checklistId}/items/{itemId}/return-material', 'returnMaterial')->name('checklists.items.return-material');
            Route::post('/checklists/{checklistId}/partial-complete', 'partialComplete')->name('checklists.partial-complete');
            Route::post('/checklists/{checklistId}/complete', 'complete')->name('checklists.complete');
            Route::post('/checklists/{checklistId}/undo-complete', 'undoComplete')->name('checklists.undo-complete');
        });

        // ─── Dynamic Checklist Templates ───
        Route::controller(ChecklistTemplateController::class)->group(function () {
            Route::get('/checklist-templates', 'index')->name('checklist-templates.index');
            Route::post('/checklist-templates', 'store')->name('checklist-templates.store');
            Route::put('/checklist-templates/{templateId}', 'update')->name('checklist-templates.update');
            Route::patch('/checklist-templates/{templateId}/archive', 'archive')->name('checklist-templates.archive');
            Route::patch('/checklist-templates/{templateId}/restore', 'restore')->name('checklist-templates.restore');
            Route::delete('/checklist-templates/{templateId}', 'destroy')->name('checklist-templates.destroy');
            Route::get('/bookings/{bookingId}/checklist-templates', 'matchingForBooking')->name('bookings.checklist-templates');
        });

        // ─── Staff & Dynamic Roles & B2B Customer Verification ───
        Route::controller(SuperAdminStaffController::class)->group(function () {
            Route::get('/staff', 'staffIndex')->name('staff.index');
            Route::post('/staff', 'storeStaff')->name('staff.store');
            Route::patch('/staff/{userId}', 'updateStaff')->name('staff.update');
            Route::patch('/staff/{userId}/deactivate', 'deactivateStaff')->name('staff.deactivate');
            Route::patch('/staff/{userId}/reactivate', 'reactivateStaff')->name('staff.reactivate');
            Route::patch('/staff/{userId}/archive', 'archiveStaff')->name('staff.archive');
            Route::patch('/staff/{userId}/restore', 'restoreStaff')->name('staff.restore');

            // B2B Customer Verification Queue
            Route::get('/customers/business', 'businessCustomersIndex')->name('customers.business.index');
            Route::match(['post', 'patch'], '/customers/{userId}/verify', 'verifyBusinessCustomer')->name('customers.business.verify');
        });

        Route::controller(RoleManagementController::class)->group(function () {
            Route::get('/roles', 'index')->name('roles.index');
            Route::post('/roles', 'storeRole')->name('roles.store');
            Route::patch('/roles/{roleId}', 'updateRole')->name('roles.update');
            Route::delete('/roles/{roleId}', 'destroyRole')->name('roles.destroy');
        });

        // ─── Inventory ───
        Route::controller(SuperAdminInventoryController::class)->group(function () {
            // Legacy routes (keep for backward compatibility)
            Route::get('/inventory-items', 'inventoryIndex')->name('inventory.index');
            Route::post('/inventory-items', 'storeInventoryItem')->name('inventory.store');
            Route::patch('/inventory-items/{itemId}', 'updateInventoryItem')->name('inventory.update');
            Route::delete('/inventory-items/{itemId}', 'destroyInventoryItem')->name('inventory.destroy');

            // Enhanced routes
            Route::get('/inventory', 'inventoryIndex')->name('inventory.enhanced');
            Route::get('/inventory/grouped', 'inventoryGroupedIndex')->name('inventory.grouped');
            Route::post('/inventory', 'storeInventoryItem')->name('inventory.store.enhanced');
            Route::patch('/inventory/{itemId}', 'updateInventoryItem')->name('inventory.update.enhanced');
            Route::delete('/inventory/{itemId}', 'destroyInventoryItem')->name('inventory.destroy.enhanced');
            Route::match(['post', 'patch', 'delete'], '/inventory/{itemId}/archive', 'archiveInventoryItem')->name('inventory.archive');
            Route::match(['post', 'patch'], '/inventory/{itemId}/restore', 'restoreInventoryItem')->name('inventory.restore');
            Route::match(['post', 'patch', 'delete'], '/inventory-items/{itemId}/archive', 'archiveInventoryItem')->name('inventory.archive.legacy');
            Route::match(['post', 'patch'], '/inventory-items/{itemId}/restore', 'restoreInventoryItem')->name('inventory.restore.legacy');

            // Checkout & Usage Tracking routes
            Route::post('/inventory-items/checkout', 'checkoutItem')->name('inventory.checkout');
            Route::post('/inventory/checkout', 'checkoutItem')->name('inventory.checkout.enhanced');
            Route::post('/inventory-items/return', 'returnItem')->name('inventory.return');
            Route::post('/inventory/return', 'returnItem')->name('inventory.return.enhanced');
            Route::get('/inventory-checkouts', 'checkoutsIndex')->name('inventory.checkouts.index');
            Route::get('/inventory/checkouts', 'checkoutsIndex')->name('inventory.checkouts.enhanced');
            Route::get('/inventory-checkouts/options', 'checkoutOptions')->name('inventory.checkouts.options');
            Route::get('/inventory/checkout-options', 'checkoutOptions')->name('inventory.checkouts.options.enhanced');

            // Selling & Customer Lookup routes
            Route::get('/inventory/customers', 'searchCustomers')->name('inventory.customers');
            Route::post('/inventory/{itemId}/sell', 'sellItem')->name('inventory.sell');
        });

        // ─── Inventory Sub-folders ───
        Route::controller(InventoryFolderController::class)->group(function () {
            Route::get('/inventory/folders', 'index')->name('inventory.folders.index');
            Route::post('/inventory/folders', 'store')->name('inventory.folders.store');
            Route::patch('/inventory/folders/{id}', 'update')->name('inventory.folders.update');
            Route::delete('/inventory/folders/{id}', 'destroy')->name('inventory.folders.destroy');
        });

        // ─── AC Units ───
        Route::controller(SuperAdminAcUnitController::class)->group(function () {
            Route::get('/ac-units', 'acUnitsIndex')->name('ac-units.index');
            Route::post('/ac-units', 'storeAcUnit')->name('ac-units.store');
            Route::match(['post', 'patch'], '/ac-units/{acUnitId}', 'updateAcUnit')->name('ac-units.update');
            Route::delete('/ac-units/{acUnitId}', 'destroyAcUnit')->name('ac-units.destroy');
        });

        // ─── Ocular Inspections & Unit Recommendations ───
        Route::controller(AdminAssistantOcularController::class)->group(function () {
            Route::get('/ocular-inspections', 'index')->name('ocular.index');
            Route::post('/ocular-inspections/{bookingId}/rooms', 'storeRoom')->name('ocular.rooms.store');
            Route::patch('/ocular-inspections/{bookingId}/rooms/{roomId}', 'updateRoom')->name('ocular.rooms.update');
            Route::delete('/ocular-inspections/{bookingId}/rooms/{roomId}', 'destroyRoom')->name('ocular.rooms.destroy');
            Route::post('/ocular-inspections/{bookingId}/recommendations', 'storeRecommendation')->name('ocular.recommendations.store');
            Route::match(['post', 'patch'], '/ocular-inspections/{bookingId}/recommendations/{recommendationId}', 'updateRecommendation')->name('ocular.recommendations.update');
            Route::delete('/ocular-inspections/{bookingId}/recommendations/{recommendationId}', 'destroyRecommendation')->name('ocular.recommendations.destroy');
            Route::post('/ocular-inspections/{bookingId}/submit', 'submitToCustomer')->name('ocular.submit');
            Route::get('/unit-orders', 'unitOrdersIndex')->name('ocular.unit-orders.index');
            Route::post('/unit-orders/{orderId}/review-down-payment', 'reviewDownPayment')->name('ocular.unit-orders.review-down-payment');
            Route::post('/unit-orders/{orderId}/undo-down-payment-review', 'undoDownPaymentReview')->name('ocular.unit-orders.undo-down-payment-review');
            Route::post('/ocular-inspections/unit-orders/{orderId}/schedule-installation', 'scheduleInstallation')->name('ocular.unit-orders.schedule-installation');
        });

        // ─── Spare Parts ───
        Route::controller(SuperAdminSparePartController::class)->group(function () {
            Route::get('/spare-parts', 'sparePartsIndex')->name('spare-parts.index');
            Route::post('/spare-parts', 'storeSparePart')->name('spare-parts.store');
            Route::patch('/spare-parts/{itemId}', 'updateSparePart')->name('spare-parts.update');
            Route::delete('/spare-parts/{itemId}', 'destroySparePart')->name('spare-parts.destroy');
        });

        // ─── Sales Records & Official Receipts ───
        Route::controller(SuperAdminSalesController::class)->group(function () {
            Route::get('/sales-records', 'salesRecordsIndex')->name('sales-records.index');
        });

        Route::controller(ReceiptController::class)->group(function () {
            Route::get('/receipts', 'index')->name('receipts.index');
            Route::get('/receipts/{receiptId}/print', 'staffPrint')->name('receipts.print');
            Route::get('/receipts/{receiptId}/pdf', 'staffPdf')->name('receipts.pdf');
            Route::post('/receipts/{receiptId}/request-void', 'requestVoid')->name('receipts.request-void');
            Route::post('/receipts/{receiptId}/approve-void', 'approveVoid')->name('receipts.approve-void');
        });

        // ─── Documents ───
        Route::controller(SuperAdminDocumentController::class)->group(function () {
            Route::get('/documents', 'documentsIndex')->name('documents.index');
            Route::get('/documents/next-number', 'nextDocumentNumber')->name('documents.next-number');
            Route::get('/documents/customers', 'searchCustomers')->name('documents.customers');
            Route::post('/documents', 'storeDocument')->name('documents.store');
            Route::get('/documents/{docId}', 'showDocument')->name('documents.show');
            Route::match(['put', 'patch'], '/documents/{docId}', 'updateDocument')->name('documents.update');
            Route::delete('/documents/{docId}', 'destroyDocument')->name('documents.destroy');
            Route::get('/documents/{docId}/pdf', 'downloadPdf')->name('documents.pdf');
            Route::get('/documents/{docId}/print', 'printDocument')->name('documents.print');
        });

        // ─── Announcements & Activity Logs ───
        Route::controller(SuperAdminAnnouncementController::class)->group(function () {
            Route::get('/announcements', 'announcementsIndex')->name('announcements.index');
            Route::post('/announcements', 'storeAnnouncement')->name('announcements.store');
            Route::patch('/announcements/{announcementId}', 'updateAnnouncement')->name('announcements.update');
            Route::delete('/announcements/{announcementId}', 'destroyAnnouncement')->name('announcements.destroy');
            Route::get('/activity-logs', 'activityLogsIndex')->name('activity-logs.index');
        });

        // ─── Performance ───
        Route::controller(SuperAdminPerformanceController::class)->group(function () {
            Route::get('/performance', 'performanceIndex')->name('performance.index');
        });

        // ─── Customer Problem Reports & Support Chat ───
        Route::controller(CustomerSupportController::class)->group(function () {
            Route::get('/customer-reports', 'staffReportsIndex')->name('customer-reports.index');
            Route::patch('/customer-reports/{complaintId}', 'updateReportStatus')->name('customer-reports.update');
            Route::get('/customer-chat/threads', 'staffThreadsIndex')->name('customer-chat.threads');
            Route::post('/customer-chat/threads/{customerId}/messages', 'staffSendMessage')->name('customer-chat.send');
            Route::post('/customer-chat/threads/{customerId}/read', 'staffMarkThreadRead')->name('customer-chat.read');
        });

        // ─── Service Catalog & Pricing / Unit Types / Brands ───
        Route::controller(CatalogManagementController::class)->group(function () {
            Route::get('/catalog', 'index')->name('catalog.index');

            // Services
            Route::post('/catalog/services', 'storeService')->name('catalog.services.store');
            Route::patch('/catalog/services/{serviceId}', 'updateService')->name('catalog.services.update');
            Route::patch('/catalog/services/{serviceId}/toggle', 'toggleServiceStatus')->name('catalog.services.toggle');
            Route::match(['patch', 'delete'], '/catalog/services/{serviceId}/archive', 'archiveService')->name('catalog.services.archive');
            Route::patch('/catalog/services/{serviceId}/restore', 'restoreService')->name('catalog.services.restore');
            Route::delete('/catalog/services/{serviceId}', 'destroyService')->name('catalog.services.destroy');
            Route::delete('/catalog/services/{serviceId}/force-delete', 'forceDeleteService')->name('catalog.services.force-delete');

            // Unit Types
            Route::post('/catalog/unit-types', 'storeUnitType')->name('catalog.unit-types.store');
            Route::patch('/catalog/unit-types/{id}', 'updateUnitType')->name('catalog.unit-types.update');
            Route::patch('/catalog/unit-types/{id}/toggle', 'toggleUnitTypeStatus')->name('catalog.unit-types.toggle');
            Route::match(['patch', 'delete'], '/catalog/unit-types/{id}/archive', 'archiveUnitType')->name('catalog.unit-types.archive');
            Route::patch('/catalog/unit-types/{id}/restore', 'restoreUnitType')->name('catalog.unit-types.restore');
            Route::delete('/catalog/unit-types/{id}', 'destroyUnitType')->name('catalog.unit-types.destroy');
            Route::delete('/catalog/unit-types/{id}/force-delete', 'forceDeleteUnitType')->name('catalog.unit-types.force-delete');

            // Brands
            Route::post('/catalog/brands', 'storeBrand')->name('catalog.brands.store');
            Route::patch('/catalog/brands/{id}', 'updateBrand')->name('catalog.brands.update');
            Route::patch('/catalog/brands/{id}/toggle', 'toggleBrandStatus')->name('catalog.brands.toggle');
            Route::match(['patch', 'delete'], '/catalog/brands/{id}/archive', 'archiveBrand')->name('catalog.brands.archive');
            Route::patch('/catalog/brands/{id}/restore', 'restoreBrand')->name('catalog.brands.restore');
            Route::delete('/catalog/brands/{id}', 'destroyBrand')->name('catalog.brands.destroy');
            Route::delete('/catalog/brands/{id}/force-delete', 'forceDeleteBrand')->name('catalog.brands.force-delete');

            // Catalog & Booking Settings
            Route::get('/catalog/settings', 'getSettings')->name('catalog.settings');
            Route::patch('/catalog/settings', 'updateSettings')->name('catalog.settings.update');
        });

        Route::controller(CustomerMasterlistController::class)->group(function () {
            Route::get('/my-customers', 'index')->name('my-customers.index');
            Route::get('/my-customers/{customerId}', 'show')->name('my-customers.show');
        });

        Route::controller(CalendarSummaryController::class)->group(function () {
            Route::get('/calendar-summary', 'index')->name('calendar-summary.index');
            Route::patch('/calendar-summary/forecasts/{forecastId}', 'updateForecastDate')->name('calendar-summary.forecasts.update');
            Route::post('/calendar-summary/technician-status', 'storeTechnicianStatus')->name('calendar-summary.technician-status.store');
            Route::delete('/calendar-summary/technician-status/{id}', 'destroyTechnicianStatus')->name('calendar-summary.technician-status.destroy');
        });
    });

// ══════════════════════════════════════════════════════════════════
// Manager  (role_id = 2)
// ══════════════════════════════════════════════════════════════════
Route::prefix('manager')
    ->middleware(['auth', 'role:2'])
    ->name('manager.')
    ->group(function () {

        Route::controller(ManagerDashboardController::class)->group(function () {
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/dashboard/data', 'dashboardData')->name('dashboard.data');
        });

        Route::controller(ManagerBookingController::class)->group(function () {
            Route::get('/bookings', 'bookingsIndex')->name('bookings.index');
            Route::patch('/bookings/{bookingId}/approve', 'approveBooking')->name('bookings.approve');
            Route::match(['post', 'patch'], '/bookings/{bookingId}/reschedule', 'rescheduleBooking')->name('bookings.reschedule');
            Route::match(['post', 'patch'], '/bookings/{bookingId}/complete', 'completeBooking')->name('bookings.complete');
            Route::patch('/bookings/{bookingId}/invalidate-turnover', 'invalidateTurnover')->name('bookings.invalidate-turnover');
            Route::post('/bookings/{bookingId}/failed-booking/review', 'reviewFailedBooking')->name('bookings.failed.review');
            Route::post('/bookings/{bookingId}/report', 'reportBooking')->name('bookings.report');
            Route::post('/unit-orders/{orderId}/confirm', 'confirmUnitOrder')->name('unit-orders.confirm');
            Route::post('/unit-orders/{orderId}/schedule-installation', 'scheduleUnitOrderInstallation')->name('unit-orders.schedule-installation');
        });

        Route::controller(AdminAssistantOcularController::class)->group(function () {
            Route::get('/ocular-inspections', 'index')->name('ocular.index');
            Route::get('/unit-orders', 'unitOrdersIndex')->name('ocular.unit-orders.index');
            Route::post('/unit-orders/{orderId}/review-down-payment', 'reviewDownPayment')->name('ocular.unit-orders.review-down-payment');
            Route::post('/unit-orders/{orderId}/undo-down-payment-review', 'undoDownPaymentReview')->name('ocular.unit-orders.undo-down-payment-review');
            Route::post('/ocular-inspections/unit-orders/{orderId}/schedule-installation', 'scheduleInstallation')->name('ocular.unit-orders.schedule-installation');
        });

        // ─── Business Customer Verification ───
        Route::controller(ManagerBusinessCustomerController::class)->group(function () {
            Route::get('/customers/business', 'businessCustomersIndex')->name('customers.business.index');
            Route::match(['post', 'patch'], '/customers/{userId}/verify', 'verifyBusinessCustomer')->name('customers.business.verify');
        });

        // ─── Disabled Booking Dates ───
        Route::controller(DisabledBookingDateController::class)->group(function () {
            Route::get('/disabled-dates', 'index')->name('disabled-dates.index');
            Route::post('/disabled-dates', 'store')->name('disabled-dates.store');
            Route::delete('/disabled-dates/{id}', 'destroy')->name('disabled-dates.destroy');
        });

        Route::controller(TechnicianTeamController::class)->group(function () {
            Route::get('/teams', 'index')->name('teams.index');
            Route::match(['patch', 'delete'], '/teams/{teamId}/archive', 'archive')->name('teams.archive');
            Route::patch('/teams/{teamId}/restore', 'restore')->name('teams.restore');
        });

        Route::controller(ManagerAnnouncementController::class)->group(function () {
            Route::get('/announcements', 'announcementsIndex')->name('announcements.index');
            Route::post('/announcements', 'storeAnnouncement')->name('announcements.store');
            Route::delete('/announcements/{announcementId}', 'destroyAnnouncement')->name('announcements.destroy');
        });

        // Manager also has access to the performance endpoint (shared with super-admin logic)
        Route::controller(TechnicianPerformanceController::class)->group(function () {
            Route::get('/performance', 'performanceIndex')->name('performance.index');
        });

        Route::controller(ManagerSalesController::class)->group(function () {
            Route::get('/sales-records', 'salesRecordsIndex')->name('sales-records.index');
        });

        Route::controller(ReceiptController::class)->group(function () {
            Route::get('/receipts', 'index')->name('receipts.index');
            Route::get('/receipts/{receiptId}/print', 'staffPrint')->name('receipts.print');
            Route::get('/receipts/{receiptId}/pdf', 'staffPdf')->name('receipts.pdf');
            Route::post('/receipts/{receiptId}/request-void', 'requestVoid')->name('receipts.request-void');
            Route::post('/receipts/{receiptId}/approve-void', 'approveVoid')->name('receipts.approve-void');
        });

        // ─── Documents / Forms ───
        Route::controller(SuperAdminDocumentController::class)->group(function () {
            Route::get('/documents', 'documentsIndex')->name('documents.index');
            Route::get('/documents/next-number', 'nextDocumentNumber')->name('documents.next-number');
            Route::get('/documents/customers', 'searchCustomers')->name('documents.customers');
            Route::post('/documents', 'storeDocument')->name('documents.store');
            Route::get('/documents/{docId}', 'showDocument')->name('documents.show');
            Route::match(['put', 'patch'], '/documents/{docId}', 'updateDocument')->name('documents.update');
            Route::get('/documents/{docId}/pdf', 'downloadPdf')->name('documents.pdf');
            Route::get('/documents/{docId}/print', 'printDocument')->name('documents.print');
        });

        // ─── Tool Checklists (Stage 2 Review & Final Approval) ───
        Route::controller(ToolChecklistController::class)->group(function () {
            Route::get('/checklists', 'toolsManIndex')->name('checklists.index');
            Route::patch('/checklists/{checklistId}/approve', 'approve')->name('checklists.approve');
            Route::patch('/checklists/{checklistId}/items', 'toolsManUpdateItems')->name('checklists.items.update');
            Route::delete('/checklists/{checklistId}/items', 'removeItems')->name('checklists.items.remove');
            Route::patch('/checklists/{checklistId}/items/{itemId}/status', 'updateToolStatus')->name('checklists.items.status');
            Route::patch('/checklists/{checklistId}/items/batch-status', 'batchUpdateToolStatus')->name('checklists.items.batch-status');
            Route::post('/checklists/{checklistId}/items/{itemId}/return-material', 'returnMaterial')->name('checklists.items.return-material');
            Route::post('/checklists/{checklistId}/partial-complete', 'partialComplete')->name('checklists.partial-complete');
            Route::post('/checklists/{checklistId}/complete', 'complete')->name('checklists.complete');
            Route::post('/checklists/{checklistId}/undo-complete', 'undoComplete')->name('checklists.undo-complete');
        });

        Route::controller(ChecklistTemplateController::class)->group(function () {
            Route::get('/checklist-templates', 'index')->name('checklist-templates.index');
        });

        // ─── Customer Problem Reports & Support Chat ───
        Route::controller(CustomerSupportController::class)->group(function () {
            Route::get('/customer-reports', 'staffReportsIndex')->name('customer-reports.index');
            Route::patch('/customer-reports/{complaintId}', 'updateReportStatus')->name('customer-reports.update');
            Route::get('/customer-chat/threads', 'staffThreadsIndex')->name('customer-chat.threads');
            Route::post('/customer-chat/threads/{customerId}/messages', 'staffSendMessage')->name('customer-chat.send');
            Route::post('/customer-chat/threads/{customerId}/read', 'staffMarkThreadRead')->name('customer-chat.read');
        });

        // ─── Service Catalog & Pricing / Unit Types / Brands ───
        Route::controller(CatalogManagementController::class)->group(function () {
            Route::get('/catalog', 'index')->name('catalog.index');

            // Services
            Route::post('/catalog/services', 'storeService')->name('catalog.services.store');
            Route::patch('/catalog/services/{serviceId}', 'updateService')->name('catalog.services.update');
            Route::patch('/catalog/services/{serviceId}/toggle', 'toggleServiceStatus')->name('catalog.services.toggle');
            Route::match(['patch', 'delete'], '/catalog/services/{serviceId}/archive', 'archiveService')->name('catalog.services.archive');
            Route::patch('/catalog/services/{serviceId}/restore', 'restoreService')->name('catalog.services.restore');
            Route::delete('/catalog/services/{serviceId}', 'destroyService')->name('catalog.services.destroy');

            // Unit Types
            Route::post('/catalog/unit-types', 'storeUnitType')->name('catalog.unit-types.store');
            Route::patch('/catalog/unit-types/{id}', 'updateUnitType')->name('catalog.unit-types.update');
            Route::patch('/catalog/unit-types/{id}/toggle', 'toggleUnitTypeStatus')->name('catalog.unit-types.toggle');
            Route::match(['patch', 'delete'], '/catalog/unit-types/{id}/archive', 'archiveUnitType')->name('catalog.unit-types.archive');
            Route::patch('/catalog/unit-types/{id}/restore', 'restoreUnitType')->name('catalog.unit-types.restore');
            Route::delete('/catalog/unit-types/{id}', 'destroyUnitType')->name('catalog.unit-types.destroy');

            // Brands
            Route::post('/catalog/brands', 'storeBrand')->name('catalog.brands.store');
            Route::patch('/catalog/brands/{id}', 'updateBrand')->name('catalog.brands.update');
            Route::patch('/catalog/brands/{id}/toggle', 'toggleBrandStatus')->name('catalog.brands.toggle');
            Route::match(['patch', 'delete'], '/catalog/brands/{id}/archive', 'archiveBrand')->name('catalog.brands.archive');
            Route::patch('/catalog/brands/{id}/restore', 'restoreBrand')->name('catalog.brands.restore');
            Route::delete('/catalog/brands/{id}', 'destroyBrand')->name('catalog.brands.destroy');

            // Catalog & Booking Settings
            Route::get('/catalog/settings', 'getSettings')->name('catalog.settings');
            Route::patch('/catalog/settings', 'updateSettings')->name('catalog.settings.update');
        });

        Route::controller(CustomerMasterlistController::class)->group(function () {
            Route::get('/my-customers', 'index')->name('my-customers.index');
            Route::get('/my-customers/{customerId}', 'show')->name('my-customers.show');
        });

        Route::controller(CalendarSummaryController::class)->group(function () {
            Route::get('/calendar-summary', 'index')->name('calendar-summary.index');
            Route::patch('/calendar-summary/forecasts/{forecastId}', 'updateForecastDate')->name('calendar-summary.forecasts.update');
            Route::post('/calendar-summary/technician-status', 'storeTechnicianStatus')->name('calendar-summary.technician-status.store');
            Route::delete('/calendar-summary/technician-status/{id}', 'destroyTechnicianStatus')->name('calendar-summary.technician-status.destroy');
        });
    });

// ══════════════════════════════════════════════════════════════════
// Admin Assistant  (role_id = 3)
// ══════════════════════════════════════════════════════════════════
Route::prefix('admin-assistant')
    ->middleware(['auth', 'role:3'])
    ->name('admin-assistant.')
    ->group(function () {

        Route::controller(AdminAssistantDashboardController::class)->group(function () {
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/dashboard/data', 'dashboardData')->name('dashboard.data');
        });

        Route::controller(AdminAssistantBookingController::class)->group(function () {
            Route::get('/bookings', 'bookingsIndex')->name('bookings.index');
            Route::patch('/bookings/{bookingId}/approve', 'approveBooking')->name('bookings.approve');
            Route::match(['post', 'patch'], '/bookings/{bookingId}/reschedule', 'rescheduleBooking')->name('bookings.reschedule');
            Route::post('/unit-orders/{orderId}/confirm', 'confirmUnitOrder')->name('unit-orders.confirm');
            Route::post('/unit-orders/{orderId}/schedule-installation', 'scheduleUnitOrderInstallation')->name('unit-orders.schedule-installation');
        });

        Route::controller(DisabledBookingDateController::class)->group(function () {
            Route::get('/disabled-dates', 'index')->name('disabled-dates.index');
        });

        Route::controller(AdminAssistantStaffController::class)->group(function () {
            Route::get('/staff', 'staffIndex')->name('staff.index');
            Route::post('/staff', 'storeStaff')->name('staff.store');
            Route::patch('/staff/{userId}', 'updateStaff')->name('staff.update');
            Route::patch('/staff/{userId}/deactivate', 'deactivateStaff')->name('staff.deactivate');
            Route::patch('/staff/{userId}/reactivate', 'reactivateStaff')->name('staff.reactivate');
            Route::patch('/staff/{userId}/archive', 'archiveStaff')->name('staff.archive');
            Route::patch('/staff/{userId}/restore', 'restoreStaff')->name('staff.restore');

            // B2B Customer Verification Queue
            Route::get('/customers/business', 'businessCustomersIndex')->name('customers.business.index');
            Route::match(['post', 'patch'], '/customers/{userId}/verify', 'verifyBusinessCustomer')->name('customers.business.verify');
        });

        Route::controller(RoleManagementController::class)->group(function () {
            Route::get('/roles', 'index')->name('roles.index');
            Route::post('/roles', 'storeRole')->name('roles.store');
            Route::patch('/roles/{roleId}', 'updateRole')->name('roles.update');
            Route::delete('/roles/{roleId}', 'destroyRole')->name('roles.destroy');
        });

        // ─── Inventory Sub-folders ───
        Route::controller(InventoryFolderController::class)->group(function () {
            Route::get('/inventory/folders', 'index')->name('inventory.folders.index');
            Route::post('/inventory/folders', 'store')->name('inventory.folders.store');
            Route::patch('/inventory/folders/{id}', 'update')->name('inventory.folders.update');
            Route::delete('/inventory/folders/{id}', 'destroy')->name('inventory.folders.destroy');
        });

        // ─── Inventory (For Sale & Materials/Tools Catalog) ───
        Route::controller(AdminAssistantInventoryController::class)->group(function () {
            Route::get('/inventory', 'inventoryIndex')->name('inventory.enhanced');
            Route::get('/inventory-items', 'inventoryIndex')->name('inventory.index');
            Route::get('/inventory/grouped', 'inventoryGroupedIndex')->name('inventory.grouped');
            Route::post('/inventory', 'storeInventoryItem')->name('inventory.store.enhanced');
            Route::patch('/inventory/{itemId}', 'updateInventoryItem')->name('inventory.update.enhanced');
            Route::delete('/inventory/{itemId}', 'destroyInventoryItem')->name('inventory.destroy.enhanced');
            Route::match(['post', 'patch', 'delete'], '/inventory/{itemId}/archive', 'archiveInventoryItem')->name('inventory.archive');
            Route::match(['post', 'patch'], '/inventory/{itemId}/restore', 'restoreInventoryItem')->name('inventory.restore');

            // Checkout & Usage Tracking
            Route::post('/inventory/checkout', 'checkoutItem')->name('inventory.checkout.enhanced');
            Route::post('/inventory/return', 'returnItem')->name('inventory.return.enhanced');
            Route::get('/inventory/checkouts', 'checkoutsIndex')->name('inventory.checkouts.enhanced');
            Route::get('/inventory/checkout-options', 'checkoutOptions')->name('inventory.checkouts.options.enhanced');

            // Selling & Customer Lookup routes
            Route::get('/inventory/customers', 'searchCustomers')->name('inventory.customers');
            Route::post('/inventory/{itemId}/sell', 'sellItem')->name('inventory.sell');
        });

        // ─── Service Catalog & Pricing / Unit Types / Brands ───
        Route::controller(CatalogManagementController::class)->group(function () {
            Route::get('/catalog', 'index')->name('catalog.index');

            // Services
            Route::post('/catalog/services', 'storeService')->name('catalog.services.store');
            Route::patch('/catalog/services/{serviceId}', 'updateService')->name('catalog.services.update');
            Route::patch('/catalog/services/{serviceId}/toggle', 'toggleServiceStatus')->name('catalog.services.toggle');
            Route::match(['patch', 'delete'], '/catalog/services/{serviceId}/archive', 'archiveService')->name('catalog.services.archive');
            Route::patch('/catalog/services/{serviceId}/restore', 'restoreService')->name('catalog.services.restore');
            Route::delete('/catalog/services/{serviceId}', 'destroyService')->name('catalog.services.destroy');

            // Unit Types
            Route::post('/catalog/unit-types', 'storeUnitType')->name('catalog.unit-types.store');
            Route::patch('/catalog/unit-types/{id}', 'updateUnitType')->name('catalog.unit-types.update');
            Route::patch('/catalog/unit-types/{id}/toggle', 'toggleUnitTypeStatus')->name('catalog.unit-types.toggle');
            Route::match(['patch', 'delete'], '/catalog/unit-types/{id}/archive', 'archiveUnitType')->name('catalog.unit-types.archive');
            Route::patch('/catalog/unit-types/{id}/restore', 'restoreUnitType')->name('catalog.unit-types.restore');
            Route::delete('/catalog/unit-types/{id}', 'destroyUnitType')->name('catalog.unit-types.destroy');

            // Brands
            Route::post('/catalog/brands', 'storeBrand')->name('catalog.brands.store');
            Route::patch('/catalog/brands/{id}', 'updateBrand')->name('catalog.brands.update');
            Route::patch('/catalog/brands/{id}/toggle', 'toggleBrandStatus')->name('catalog.brands.toggle');
            Route::match(['patch', 'delete'], '/catalog/brands/{id}/archive', 'archiveBrand')->name('catalog.brands.archive');
            Route::patch('/catalog/brands/{id}/restore', 'restoreBrand')->name('catalog.brands.restore');
            Route::delete('/catalog/brands/{id}', 'destroyBrand')->name('catalog.brands.destroy');

            // Catalog & Booking Settings
            Route::get('/catalog/settings', 'getSettings')->name('catalog.settings');
            Route::patch('/catalog/settings', 'updateSettings')->name('catalog.settings.update');
        });

        Route::controller(AdminAssistantAcUnitController::class)->group(function () {
            Route::get('/ac-units', 'acUnitsIndex')->name('ac-units.index');
            Route::post('/ac-units', 'storeAcUnit')->name('ac-units.store');
            Route::match(['post', 'patch'], '/ac-units/{acUnitId}', 'updateAcUnit')->name('ac-units.update');
            Route::delete('/ac-units/{acUnitId}', 'destroyAcUnit')->name('ac-units.destroy');
        });

        // ─── Ocular Inspections & Tools-Only Checklists ───
        Route::controller(AdminAssistantOcularController::class)->group(function () {
            Route::get('/ocular-inspections', 'index')->name('ocular.index');
            Route::post('/ocular-inspections/{bookingId}/rooms', 'storeRoom')->name('ocular.rooms.store');
            Route::patch('/ocular-inspections/{bookingId}/rooms/{roomId}', 'updateRoom')->name('ocular.rooms.update');
            Route::delete('/ocular-inspections/{bookingId}/rooms/{roomId}', 'destroyRoom')->name('ocular.rooms.destroy');
            Route::post('/ocular-inspections/{bookingId}/recommendations', 'storeRecommendation')->name('ocular.recommendations.store');
            Route::match(['post', 'patch'], '/ocular-inspections/{bookingId}/recommendations/{recommendationId}', 'updateRecommendation')->name('ocular.recommendations.update');
            Route::delete('/ocular-inspections/{bookingId}/recommendations/{recommendationId}', 'destroyRecommendation')->name('ocular.recommendations.destroy');
            Route::post('/ocular-inspections/{bookingId}/submit', 'submitToCustomer')->name('ocular.submit');
            Route::get('/unit-orders', 'unitOrdersIndex')->name('ocular.unit-orders.index');
            Route::post('/unit-orders/{orderId}/review-down-payment', 'reviewDownPayment')->name('ocular.unit-orders.review-down-payment');
            Route::post('/unit-orders/{orderId}/undo-down-payment-review', 'undoDownPaymentReview')->name('ocular.unit-orders.undo-down-payment-review');
            Route::post('/ocular-inspections/unit-orders/{orderId}/schedule-installation', 'scheduleInstallation')->name('ocular.unit-orders.schedule-installation');
        });

        Route::controller(ToolChecklistController::class)->group(function () {
            Route::get('/checklists', 'technicianIndex')->name('checklists.index');
            Route::get('/checklist-approvals', 'toolsManIndex')->name('checklist-approvals.index');
            Route::post('/checklists', 'store')->name('checklists.store');
            Route::patch('/checklists/{checklistId}', 'update')->name('checklists.update');
            Route::patch('/checklists/{checklistId}/approve', 'approve')->name('checklists.approve');
            Route::patch('/checklists/{checklistId}/items', 'toolsManUpdateItems')->name('checklists.items.update');
            Route::delete('/checklists/{checklistId}/items', 'removeItems')->name('checklists.items.remove');
            Route::patch('/checklists/{checklistId}/items/{itemId}/status', 'updateToolStatus')->name('checklists.items.status');
            Route::patch('/checklists/{checklistId}/items/batch-status', 'batchUpdateToolStatus')->name('checklists.items.batch-status');
            Route::post('/checklists/{checklistId}/items/{itemId}/return-material', 'returnMaterial')->name('checklists.items.return-material');
            Route::post('/checklists/{checklistId}/complete', 'complete')->name('checklists.complete');
            Route::post('/checklists/{checklistId}/undo-complete', 'undoComplete')->name('checklists.undo-complete');
            Route::get('/available-catalog', 'availableCatalog')->name('available-catalog');
        });

        Route::controller(ChecklistTemplateController::class)->group(function () {
            Route::get('/checklist-templates', 'index')->name('checklist-templates.index');
            Route::get('/bookings/{bookingId}/checklist-templates', 'matchingForBooking')->name('bookings.checklist-templates');
        });

        Route::controller(AdminAssistantSparePartController::class)->group(function () {
            Route::get('/spare-parts', 'sparePartsIndex')->name('spare-parts.index');
            Route::post('/spare-parts', 'storeSparePart')->name('spare-parts.store');
            Route::patch('/spare-parts/{itemId}', 'updateSparePart')->name('spare-parts.update');
            Route::delete('/spare-parts/{itemId}', 'destroySparePart')->name('spare-parts.destroy');
        });

        // ─── Customer Item Orders & Reservations ───
        Route::controller(AdminAssistantItemOrderController::class)->group(function () {
            Route::get('/item-orders', 'index')->name('item-orders.index');
            Route::post('/item-orders/{orderId}/review-payment', 'reviewPayment')->name('item-orders.review-payment');
            Route::post('/item-orders/{orderId}/confirm-pickup', 'confirmPickup')->name('item-orders.confirm-pickup');
        });

        Route::controller(AdminAssistantSalesController::class)->group(function () {
            Route::get('/sales-records', 'salesRecordsIndex')->name('sales-records.index');
        });

        Route::controller(ReceiptController::class)->group(function () {
            Route::get('/receipts', 'index')->name('receipts.index');
            Route::get('/receipts/{receiptId}/print', 'staffPrint')->name('receipts.print');
            Route::get('/receipts/{receiptId}/pdf', 'staffPdf')->name('receipts.pdf');
            Route::post('/receipts/{receiptId}/request-void', 'requestVoid')->name('receipts.request-void');
        });

        // ─── Documents / Forms ───
        Route::controller(SuperAdminDocumentController::class)->group(function () {
            Route::get('/documents', 'documentsIndex')->name('documents.index');
            Route::get('/documents/next-number', 'nextDocumentNumber')->name('documents.next-number');
            Route::get('/documents/customers', 'searchCustomers')->name('documents.customers');
            Route::post('/documents', 'storeDocument')->name('documents.store');
            Route::get('/documents/{docId}', 'showDocument')->name('documents.show');
            Route::match(['put', 'patch'], '/documents/{docId}', 'updateDocument')->name('documents.update');
            Route::get('/documents/{docId}/pdf', 'downloadPdf')->name('documents.pdf');
            Route::get('/documents/{docId}/print', 'printDocument')->name('documents.print');
        });

        Route::controller(AdminAssistantAnnouncementController::class)->group(function () {
            Route::get('/announcements', 'announcementsIndex')->name('announcements.index');
            Route::post('/announcements', 'storeAnnouncement')->name('announcements.store');
            Route::delete('/announcements/{announcementId}', 'destroyAnnouncement')->name('announcements.destroy');
        });

        Route::controller(CustomerMasterlistController::class)->group(function () {
            Route::get('/my-customers', 'index')->name('my-customers.index');
            Route::get('/my-customers/{customerId}', 'show')->name('my-customers.show');
        });

        Route::controller(CalendarSummaryController::class)->group(function () {
            Route::get('/calendar-summary', 'index')->name('calendar-summary.index');
            Route::patch('/calendar-summary/forecasts/{forecastId}', 'updateForecastDate')->name('calendar-summary.forecasts.update');
            Route::post('/calendar-summary/technician-status', 'storeTechnicianStatus')->name('calendar-summary.technician-status.store');
            Route::delete('/calendar-summary/technician-status/{id}', 'destroyTechnicianStatus')->name('calendar-summary.technician-status.destroy');
        });
    });

// ══════════════════════════════════════════════════════════════════
// Tools Man  (role_id = 4)
// ══════════════════════════════════════════════════════════════════
Route::prefix('tools-man')
    ->middleware(['auth', 'role:4'])
    ->name('tools-man.')
    ->group(function () {

        Route::controller(ToolsManDashboardController::class)->group(function () {
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/dashboard/data', 'dashboardData')->name('dashboard.data');
        });

        Route::controller(ToolsManInventoryController::class)->group(function () {
            Route::get('/inventory', 'inventoryIndex')->name('inventory.index');
            Route::post('/inventory', 'storeInventoryItem')->name('inventory.store');
            Route::patch('/inventory/{itemId}', 'updateInventoryItem')->name('inventory.update');
            Route::delete('/inventory/{itemId}', 'destroyInventoryItem')->name('inventory.destroy');
            Route::match(['post', 'patch', 'delete'], '/inventory/{itemId}/archive', 'archiveInventoryItem')->name('inventory.archive');
            Route::match(['post', 'patch'], '/inventory/{itemId}/restore', 'restoreInventoryItem')->name('inventory.restore');

            // Checkout & Usage Tracking routes
            Route::post('/inventory/checkout', 'checkoutItem')->name('inventory.checkout');
            Route::post('/inventory/return', 'returnItem')->name('inventory.return');
            Route::get('/inventory/checkouts', 'checkoutsIndex')->name('inventory.checkouts.index');
            Route::get('/inventory/checkout-options', 'checkoutOptions')->name('inventory.checkouts.options');

            // Selling & Customer Lookup routes
            Route::get('/inventory/customers', 'searchCustomers')->name('inventory.customers');
            Route::post('/inventory/{itemId}/sell', 'sellItem')->name('inventory.sell');
        });

        // ─── Inventory Sub-folders ───
        Route::controller(InventoryFolderController::class)->group(function () {
            Route::get('/inventory/folders', 'index')->name('inventory.folders.index');
            Route::post('/inventory/folders', 'store')->name('inventory.folders.store');
            Route::patch('/inventory/folders/{id}', 'update')->name('inventory.folders.update');
            Route::delete('/inventory/folders/{id}', 'destroy')->name('inventory.folders.destroy');
        });

        Route::controller(ToolsManSparePartController::class)->group(function () {
            Route::get('/spare-parts', 'sparePartsIndex')->name('spare-parts.index');
            Route::post('/spare-parts', 'storeSparePart')->name('spare-parts.store');
            Route::patch('/spare-parts/{itemId}', 'updateSparePart')->name('spare-parts.update');
            Route::delete('/spare-parts/{itemId}', 'destroySparePart')->name('spare-parts.destroy');
        });

        Route::controller(ToolChecklistController::class)->group(function () {
            Route::get('/checklists', 'toolsManIndex')->name('checklists.index');
            Route::patch('/checklists/{checklistId}/partial-approve', 'partialApprove')->name('checklists.partial-approve');
            Route::patch('/checklists/{checklistId}/approve', 'approve')->name('checklists.approve');
            Route::patch('/checklists/{checklistId}/items', 'toolsManUpdateItems')->name('checklists.items.update');
            Route::delete('/checklists/{checklistId}/items', 'removeItems')->name('checklists.items.remove');
            Route::patch('/checklists/{checklistId}/items/{itemId}/status', 'updateToolStatus')->name('checklists.items.status');
            Route::patch('/checklists/{checklistId}/items/batch-status', 'batchUpdateToolStatus')->name('checklists.items.batch-status');
            Route::post('/checklists/{checklistId}/items/{itemId}/return-material', 'returnMaterial')->name('checklists.items.return-material');
            Route::post('/checklists/{checklistId}/partial-complete', 'partialComplete')->name('checklists.partial-complete');
            Route::post('/checklists/{checklistId}/complete', 'complete')->name('checklists.complete');
            Route::post('/checklists/{checklistId}/undo-complete', 'undoComplete')->name('checklists.undo-complete');
        });

        Route::controller(ChecklistTemplateController::class)->group(function () {
            Route::get('/checklist-templates', 'index')->name('checklist-templates.index');
            Route::post('/checklist-templates', 'store')->name('checklist-templates.store');
            Route::put('/checklist-templates/{templateId}', 'update')->name('checklist-templates.update');
            Route::patch('/checklist-templates/{templateId}/archive', 'archive')->name('checklist-templates.archive');
            Route::patch('/checklist-templates/{templateId}/restore', 'restore')->name('checklist-templates.restore');
            Route::delete('/checklist-templates/{templateId}', 'destroy')->name('checklist-templates.destroy');
        });

        Route::controller(ToolsManAnnouncementController::class)->group(function () {
            Route::get('/announcements', 'announcementsIndex')->name('announcements.index');
            Route::post('/announcements', 'storeAnnouncement')->name('announcements.store');
            Route::delete('/announcements/{announcementId}', 'destroyAnnouncement')->name('announcements.destroy');
        });

        // My Customers Masterlist (Tools Man allowed; Calendar Summary intentionally excluded)
        Route::controller(CustomerMasterlistController::class)->group(function () {
            Route::get('/my-customers', 'index')->name('my-customers.index');
            Route::get('/my-customers/{customerId}', 'show')->name('my-customers.show');
        });
    });

// ══════════════════════════════════════════════════════════════════
// Technician  (role_id = 5)
// ══════════════════════════════════════════════════════════════════
Route::prefix('technician')
    ->middleware(['auth', 'role:1,5,7'])
    ->name('technician.')
    ->group(function () {

        Route::controller(TechnicianDashboardController::class)->group(function () {
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/dashboard/data', 'dashboardData')->name('dashboard.data');
        });

        Route::controller(TechnicianBookingController::class)->group(function () {
            Route::get('/bookings', 'bookingsIndex')->name('bookings.index');
            Route::post('/bookings/{bookingId}/start', 'startJob')->name('bookings.start');
            Route::post('/bookings/{bookingId}/complete', 'completeJob')->name('bookings.complete');
            Route::post('/bookings/{bookingId}/failed-booking', 'reportFailedBooking')->name('bookings.failed');
            Route::post('/bookings/{bookingId}/ocular-result', 'submitOcularResult')->name('bookings.ocular-result');
            Route::post('/bookings/{bookingId}/materials', 'logMaterial')->name('bookings.materials');
            Route::get('/materials-list', 'materialsList')->name('materials.list');
            Route::get('/my-tools', 'myTools')->name('tools.mine');
        });

        Route::controller(ToolChecklistController::class)->group(function () {
            Route::get('/checklists', 'technicianIndex')->name('checklists.index');
            Route::post('/checklists', 'store')->name('checklists.store');
            Route::patch('/checklists/{checklistId}', 'update')->name('checklists.update');
            Route::delete('/checklists/{checklistId}/items', 'removeItems')->name('checklists.items.remove');
            Route::patch('/checklists/{checklistId}/items/{itemId}/status', 'updateToolStatus')->name('checklists.items.status');
            Route::patch('/checklists/{checklistId}/items/batch-status', 'batchUpdateToolStatus')->name('checklists.items.batch-status');
            Route::post('/checklists/{checklistId}/items/{itemId}/return-material', 'returnMaterial')->name('checklists.items.return-material');
            Route::get('/available-catalog', 'availableCatalog')->name('available-catalog');
        });

        Route::controller(ChecklistTemplateController::class)->group(function () {
            Route::get('/bookings/{bookingId}/checklist-templates', 'matchingForBooking')->name('bookings.checklist-templates');
        });

        Route::controller(TechnicianAnnouncementController::class)->group(function () {
            Route::get('/announcements', 'announcementsIndex')->name('announcements.index');
        });

        Route::controller(TechnicianPerformanceController::class)->group(function () {
            Route::get('/performance', 'performanceIndex')->name('performance.index');
        });

        Route::controller(CustomerMasterlistController::class)->group(function () {
            Route::get('/my-customers', 'index')->name('my-customers.index');
            Route::get('/my-customers/{customerId}', 'show')->name('my-customers.show');
        });

        Route::controller(CalendarSummaryController::class)->group(function () {
            Route::get('/calendar-summary', 'index')->name('calendar-summary.index');
            Route::patch('/calendar-summary/forecasts/{forecastId}', 'updateForecastDate')->name('calendar-summary.forecasts.update');
            Route::post('/calendar-summary/technician-status', 'storeTechnicianStatus')->name('calendar-summary.technician-status.store');
            Route::delete('/calendar-summary/technician-status/{id}', 'destroyTechnicianStatus')->name('calendar-summary.technician-status.destroy');
        });
    });

// ══════════════════════════════════════════════════════════════════
// Head Technician  (role_id = 7)
// ══════════════════════════════════════════════════════════════════
Route::prefix('head-technician')
    ->middleware(['auth', 'role:1,7'])
    ->name('head-technician.')
    ->group(function () {

        Route::controller(HeadTechnicianDashboardController::class)->group(function () {
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/dashboard/data', 'dashboardData')->name('dashboard.data');
        });

        // Dynamic Technician Teams Management
        Route::controller(TechnicianTeamController::class)->group(function () {
            Route::get('/teams', 'index')->name('teams.index');
            Route::post('/teams', 'store')->name('teams.store');
            Route::match(['put', 'patch'], '/teams/{teamId}', 'update')->name('teams.update');
            Route::match(['patch', 'delete'], '/teams/{teamId}/archive', 'archive')->name('teams.archive');
            Route::patch('/teams/{teamId}/restore', 'restore')->name('teams.restore');
            Route::delete('/teams/{teamId}', 'destroy')->name('teams.destroy');
            Route::get('/teams/available-technicians', 'availableTechnicians')->name('teams.available-technicians');
            Route::post('/teams/{teamId}/members', 'addMember')->name('teams.members.add');
            Route::delete('/teams/{teamId}/members/{technicianId}', 'removeMember')->name('teams.members.remove');
        });

        // Jobs and Service Reports
        Route::controller(TechnicianBookingController::class)->group(function () {
            Route::get('/bookings', 'bookingsIndex')->name('bookings.index');
            Route::post('/bookings/{bookingId}/start', 'startJob')->name('bookings.start');
            Route::post('/bookings/{bookingId}/complete', 'completeJob')->name('bookings.complete');
            Route::post('/bookings/{bookingId}/failed-booking', 'reportFailedBooking')->name('bookings.failed');
            Route::post('/bookings/{bookingId}/ocular-result', 'submitOcularResult')->name('bookings.ocular-result');
            Route::post('/bookings/{bookingId}/materials', 'logMaterial')->name('bookings.materials');
            Route::get('/materials-list', 'materialsList')->name('materials.list');
            Route::get('/my-tools', 'myTools')->name('tools.mine');
        });

        // Tool Checklists
        Route::controller(ToolChecklistController::class)->group(function () {
            Route::get('/checklists', 'technicianIndex')->name('checklists.index');
            Route::post('/checklists', 'store')->name('checklists.store');
            Route::patch('/checklists/{checklistId}', 'update')->name('checklists.update');
            Route::delete('/checklists/{checklistId}/items', 'removeItems')->name('checklists.items.remove');
            Route::patch('/checklists/{checklistId}/items/{itemId}/status', 'updateToolStatus')->name('checklists.items.status');
            Route::patch('/checklists/{checklistId}/items/batch-status', 'batchUpdateToolStatus')->name('checklists.items.batch-status');
            Route::post('/checklists/{checklistId}/items/{itemId}/return-material', 'returnMaterial')->name('checklists.items.return-material');
            Route::get('/available-catalog', 'availableCatalog')->name('available-catalog');
        });

        Route::controller(ChecklistTemplateController::class)->group(function () {
            Route::get('/bookings/{bookingId}/checklist-templates', 'matchingForBooking')->name('bookings.checklist-templates');
        });

        Route::controller(TechnicianAnnouncementController::class)->group(function () {
            Route::get('/announcements', 'announcementsIndex')->name('announcements.index');
        });

        Route::controller(TechnicianPerformanceController::class)->group(function () {
            Route::get('/performance', 'performanceIndex')->name('performance.index');
        });

        Route::controller(CustomerMasterlistController::class)->group(function () {
            Route::get('/my-customers', 'index')->name('my-customers.index');
            Route::get('/my-customers/{customerId}', 'show')->name('my-customers.show');
        });

        Route::controller(CalendarSummaryController::class)->group(function () {
            Route::get('/calendar-summary', 'index')->name('calendar-summary.index');
            Route::patch('/calendar-summary/forecasts/{forecastId}', 'updateForecastDate')->name('calendar-summary.forecasts.update');
            Route::post('/calendar-summary/technician-status', 'storeTechnicianStatus')->name('calendar-summary.technician-status.store');
            Route::delete('/calendar-summary/technician-status/{id}', 'destroyTechnicianStatus')->name('calendar-summary.technician-status.destroy');
        });
    });

// ══════════════════════════════════════════════════════════════════
// Customer  (role_id = 6)
// ══════════════════════════════════════════════════════════════════
Route::prefix('customer')
    ->middleware(['auth', 'role:6'])
    ->name('customer.')
    ->group(function () {

        Route::controller(CustomerDashboardController::class)->group(function () {
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/dashboard/data', 'dashboardData')->name('dashboard.data');
            Route::post('/acknowledge-geospatial-alert', 'acknowledgeGeospatialAlert')->name('acknowledge-geospatial-alert');
            Route::post('/business-verification/resubmit', 'resubmitBusinessVerification')->name('business-verification.resubmit');
            Route::get('/announcements', 'announcementsIndex')->name('announcements.index');
        });

        Route::controller(CustomerBookingController::class)->group(function () {
            Route::get('/services', 'services')->name('services');
            Route::get('/catalog', 'catalog')->name('catalog');
            Route::get('/bookings', 'bookingsIndex')->name('bookings.index');
            Route::post('/bookings', 'storeBooking')->name('bookings.store');
            Route::match(['post', 'patch'], '/bookings/{bookingId}/reschedule', 'reschedule')->name('bookings.reschedule');
            Route::post('/bookings/{bookingId}/complete-payment', 'completePayment')->name('bookings.complete-payment');
            Route::patch('/bookings/{bookingId}/cancel', 'cancel')->name('bookings.cancel');
            Route::post('/bookings/{bookingId}/quotation-response', 'respondQuotation')->name('bookings.quotation-response');
            Route::post('/bookings/{bookingId}/ac-unit-order', 'storeAcUnitOrder')->name('bookings.ac-unit-order');
            Route::get('/unit-orders', 'unitOrdersIndex')->name('unit-orders.index');
            Route::post('/unit-orders/{orderId}/resubmit-down-payment', 'resubmitAcUnitOrderDownPayment')->name('unit-orders.resubmit-down-payment');
            Route::post('/unit-orders/{orderId}/fulfillment', 'selectAcUnitOrderFulfillment')->name('unit-orders.fulfillment');
        });

        Route::controller(CustomerItemOrderController::class)->group(function () {
            Route::get('/item-orders', 'index')->name('item-orders.index');
            Route::post('/item-orders', 'store')->name('item-orders.store');
            Route::post('/item-orders/{orderId}/complete-payment', 'completePayment')->name('item-orders.complete-payment');
            Route::post('/item-orders/{orderId}/fulfillment', 'selectFulfillment')->name('item-orders.fulfillment');
            Route::match(['post', 'patch'], '/item-orders/{orderId}/cancel', 'cancel')->name('item-orders.cancel');
        });

        Route::controller(ReceiptController::class)->group(function () {
            Route::get('/receipts/{receiptId}/print', 'customerPrint')->name('receipts.print');
            Route::get('/receipts/{receiptId}/pdf', 'customerPdf')->name('receipts.pdf');
        });

        Route::controller(CustomerFeedbackController::class)->group(function () {
            Route::post('/feedback', 'storeFeedback')->name('feedback.store');
        });

        Route::controller(CustomerComplaintController::class)->group(function () {
            Route::get('/complaints', 'complaintsIndex')->name('complaints.index');
            Route::post('/complaints', 'storeComplaint')->name('complaints.store');
        });

        Route::controller(CustomerSupportController::class)->group(function () {
            Route::get('/support-chat', 'customerChatIndex')->name('support-chat.index');
            Route::post('/support-chat', 'customerSendMessage')->name('support-chat.send');
            Route::post('/support-chat/mark-read', 'customerMarkRead')->name('support-chat.read');
        });

        Route::controller(\App\Http\Controllers\Shared\ForecastingController::class)->group(function () {
            Route::get('/warranty-tracking/context', 'customerWarrantyContext')->name('warranty.context');
            Route::match(['get', 'post'], '/warranty-tracking/track', 'trackAcWarranty')->name('warranty.track');
            Route::post('/forecasts/{forecastId}/complete-cycle', 'completeCustomerForecastCycle')->name('forecasts.complete-cycle');
            Route::post('/forecasts/{forecastId}/acknowledge', 'acknowledgeCustomerForecastAlert')->name('forecasts.acknowledge');
        });
    });

// ══════════════════════════════════════════════════════════════════
// Predictive Maintenance & Certification Forecasting (Shared Auth)
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth'])
    ->prefix('forecasting')
    ->name('forecasting.')
    ->controller(\App\Http\Controllers\Shared\ForecastingController::class)
    ->group(function () {
        Route::get('/certifications', 'indexCertifications')->name('certifications.index');
        Route::post('/certifications', 'storeCertification')->name('certifications.store');
        Route::match(['post', 'patch'], '/certifications/{certificationId}/renew', 'renewCertification')->name('certifications.renew');
        Route::post('/certifications/{certificationId}/remind', 'remindTechnician')->name('certifications.remind');
        Route::post('/evaluate-reminders', 'triggerReminderEvaluation')->name('evaluate');
        Route::match(['get', 'post'], '/warranty/track', 'trackAcWarranty')->name('warranty.track');
        Route::post('/warranty/{acUnitId}/status', 'updateAcUnitWarrantyStatus')->name('warranty.status');
    });

// Shared Role-Enforced Endpoints for My Customers & Calendar Summary
Route::middleware(['auth', 'role:1,2,3,4,5,7'])
    ->controller(CustomerMasterlistController::class)
    ->group(function () {
        Route::get('/my-customers', 'index')->name('shared.my-customers.index');
        Route::get('/my-customers/{customerId}', 'show')->name('shared.my-customers.show');
    });

Route::middleware(['auth', 'role:1,2,3,5,7'])
    ->controller(CalendarSummaryController::class)
    ->group(function () {
        Route::get('/calendar-summary', 'index')->name('shared.calendar-summary.index');
        Route::patch('/calendar-summary/forecasts/{forecastId}', 'updateForecastDate')->name('shared.calendar-summary.forecasts.update');
        Route::post('/calendar-summary/technician-status', 'storeTechnicianStatus')->name('shared.calendar-summary.technician-status.store');
        Route::delete('/calendar-summary/technician-status/{id}', 'destroyTechnicianStatus')->name('shared.calendar-summary.technician-status.destroy');
    });

// ══════════════════════════════════════════════════════════════════
// Topbar Widgets: Notifications, Employee Messages & Calendar
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth'])
    ->prefix('topbar')
    ->name('topbar.')
    ->controller(\App\Http\Controllers\Shared\TopbarWidgetController::class)
    ->group(function () {
        Route::get('/widgets', 'index')->name('widgets');
        Route::post('/messages', 'sendMessage')->name('messages.send');
        Route::post('/messages/mark-read', 'markMessagesRead')->name('messages.read');
        Route::post('/messages/clear', 'clearMessages')->name('messages.clear');
        Route::post('/notifications/mark-read', 'markNotificationsRead')->name('notifications.read');
        Route::post('/notifications/mark-one-read', 'markOneNotificationRead')->name('notifications.read_one');
        Route::post('/notifications/delete', 'deleteNotification')->name('notifications.delete');
        Route::get('/announcement-recipients', 'announcementRecipients')->name('announcements.recipients');
    });

// ══════════════════════════════════════════════════════════════════
// Profile Display & Settings (All 7 Roles) & Global Catalog Lookups
// ══════════════════════════════════════════════════════════════════
Route::middleware('auth')->group(function () {
    Route::get('/catalog/brands-list', [\App\Http\Controllers\Shared\CatalogManagementController::class, 'activeBrandsList'])->name('catalog.brands.list');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/profile/data', [ProfileController::class, 'data'])->name('profile.data');
    Route::post('/profile/update', [ProfileController::class, 'update'])->name('profile.update.post');
    Route::post('/profile/business', [ProfileController::class, 'updateBusinessDetails'])->name('profile.business.update');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto'])->name('profile.photo.destroy');
    Route::get('/profile/avatar/{filename}', [ProfileController::class, 'servePhoto'])->name('profile.avatar');
    Route::get('/uploads/profile-photos/{filename}', [ProfileController::class, 'servePhoto']);
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// ══════════════════════════════════════════════════════════════════
// Real-Time Staff Presence & Heartbeat
// ══════════════════════════════════════════════════════════════════
Route::middleware('auth')->group(function () {
    Route::post('/user/heartbeat', [UserPresenceController::class, 'heartbeat'])->name('user.heartbeat');
    Route::get('/user/presence/staff', [UserPresenceController::class, 'staffPresence'])->name('user.presence.staff');
    Route::post('/user/presence/toggle-visibility', [UserPresenceController::class, 'toggleVisibility'])->name('user.presence.toggle-visibility');
});

require __DIR__.'/auth.php';

// Public Storage File Delivery Fallback (ensures uploaded assets serve cleanly across all host/port configurations)
Route::get('/storage/{path}', function (string $path) {
    if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
        return \Illuminate\Support\Facades\Storage::disk('public')->response($path);
    }
    abort(404);
})->where('path', '.*');
