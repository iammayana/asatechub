<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\Admin\AuditLogViewerController;
use App\Http\Controllers\Admin\InventoryAdjustmentController;
use App\Http\Controllers\Admin\InventoryMovementController;
use App\Http\Controllers\Admin\InventoryRestockController;
use App\Http\Controllers\Admin\OperationalReportController;
use App\Http\Controllers\Admin\ProductCatalogController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\ProductLifecycleController;
use App\Http\Controllers\Admin\ProductWizardController;
use App\Http\Controllers\Admin\SalesDashboardController;
use App\Http\Controllers\Admin\StaffManagementController;
use App\Http\Controllers\Admin\StockAlertController;
use App\Http\Controllers\Admin\StockCountController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\StaffInvitationAcceptanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Customer\CustomerAccountController;
use App\Http\Controllers\Customer\CustomerAddressController;
use App\Http\Controllers\Customer\CustomerDashboardController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\Phase0Controller;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ServiceBookingController;
use App\Http\Controllers\ServiceCatalogController;
use App\Http\Controllers\ServiceTrackingController;
use App\Http\Controllers\Admin\ServiceManagementController;
use App\Http\Controllers\Admin\ServiceEstimateController;
use App\Http\Controllers\Admin\ServiceFeeWaiverController;
use App\Http\Controllers\Admin\TechnicianJobController;
use App\Http\Controllers\Admin\WorkshopPartsController;
use App\Http\Controllers\Admin\ServiceJobPartsController;
use App\Http\Controllers\Admin\TechnicianJobPartsController;
use App\Http\Controllers\Admin\RetailToWorkshopTransferController;
use App\Http\Controllers\Admin\ServicePaymentVerificationController;
use App\Http\Controllers\Customer\CustomerEstimateDecisionController;
use App\Http\Controllers\Customer\ServicePaymentController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ASATECHUB Public Storefront Routes (Phase 1)
|--------------------------------------------------------------------------
*/

// Customer Storefront Homepage
Route::get('/', [StorefrontController::class, 'index'])->name('home');

// Product Catalog & Product Details
Route::get('/shop', [StorefrontController::class, 'shop'])->name('shop');
Route::get('/products/{slug}', [StorefrontController::class, 'show'])->name('products.show');

// Checkout Workflows (Stage 0-C.3 Customer-Only Authentication Gated)
Route::middleware(['role:customer'])->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout');
    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('checkout.store');
});

// Order Tracking & Evidence Submission
Route::get('/orders/track', [OrderTrackingController::class, 'lookup'])->name('orders.track');
Route::get('/orders/{reference}', [OrderTrackingController::class, 'show'])->name('orders.show');
Route::post('/orders/{reference}/evidence', [OrderTrackingController::class, 'submitEvidence'])
    ->middleware('throttle:10,1')
    ->name('orders.evidence');
Route::post('/orders/{reference}/cancel', [OrderTrackingController::class, 'cancel'])
    ->name('orders.cancel');
Route::post('/orders/{reference}/confirm-delivery', [OrderTrackingController::class, 'confirmDeliveryReceived'])
    ->middleware('throttle:15,1')
    ->name('orders.confirm-delivery');
Route::post('/orders/{reference}/delivery-problems', [OrderTrackingController::class, 'reportDeliveryProblem'])
    ->middleware('throttle:10,1')
    ->name('orders.delivery-problems.store');
Route::get('/orders/{reference}/delivery-problems/{problem:reference}/evidence/{index}', [OrderTrackingController::class, 'downloadProblemEvidence'])
    ->name('orders.delivery-problems.evidence');

// Paid-Only Receipt Route
Route::get('/orders/{reference}/receipt', [ReceiptController::class, 'show'])->name('orders.receipt');

/*
|--------------------------------------------------------------------------
| ASATECHUB Public Services & Repairs Routes (Phase 3 — Stage 3.1)
|--------------------------------------------------------------------------
*/
Route::get('/services', [ServiceCatalogController::class, 'index'])->name('services.index');
Route::get('/services/book', [ServiceBookingController::class, 'create'])->name('services.book');
Route::post('/services/book', [ServiceBookingController::class, 'store'])->middleware('throttle:10,1')->name('services.book.store');
Route::get('/services/track', [ServiceTrackingController::class, 'lookup'])->name('services.track');
Route::post('/services/track/lookup', [ServiceTrackingController::class, 'verify'])->middleware('throttle:5,1')->name('services.track.verify');
Route::get('/services/estimate/{token}', [CustomerEstimateDecisionController::class, 'show'])->name('services.estimate.show');
Route::post('/services/estimate/{token}/decide', [CustomerEstimateDecisionController::class, 'decide'])->middleware('throttle:10,1')->name('services.estimate.decide');

// Phase 3 — Stage 3.4 Customer Service Payment & Receipt Routes
Route::get('/services/{serviceJob:reference}/pay', [ServicePaymentController::class, 'pay'])->name('services.pay');
Route::post('/services/{serviceJob:reference}/pay/evidence', [ServicePaymentController::class, 'submitEvidence'])->middleware('throttle:10,1')->name('services.pay.evidence');
Route::get('/services/{serviceJob:reference}/payments/{evidence}/evidence', [ServicePaymentController::class, 'downloadEvidence'])->name('services.pay.evidence.download');
Route::get('/services/{serviceJob:reference}/receipt', [ServicePaymentController::class, 'viewReceipt'])->name('services.receipt');

// Phase 3 — Stage 3.5 Customer Service Warranty Routes
Route::get('/services/{reference}/warranty', [\App\Http\Controllers\Customer\ServiceWarrantyController::class, 'show'])->name('services.warranty');
Route::get('/services/{reference}/warranty/pdf', [\App\Http\Controllers\Customer\ServiceWarrantyController::class, 'downloadPdf'])->name('services.warranty.pdf');

Route::get('/services/{reference}', [ServiceTrackingController::class, 'show'])->name('services.show');

/*
|--------------------------------------------------------------------------
| Internal Diagnostic Dashboard (Protected Dev/Testing Facility ONLY)
| Strictly restricted to Owner staff in local/testing environments.
| Never exposed publicly or in production.
|--------------------------------------------------------------------------
*/
if (app()->environment('local', 'testing')) {
    Route::middleware(['auth', 'role:owner'])->group(function () {
        Route::get('/admin/foundation', [Phase0Controller::class, 'index'])->name('admin.foundation');
    });
}

/*
|--------------------------------------------------------------------------
| Authentication Routes (Stage 0-C.3)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store']);
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('register.store');

    // Stage 5.1 Guest Password Reset Routes
    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

// Stage 0-C.3 Dual-Method Logout (GET confirmation view; POST actual session termination)
Route::get('/logout', [AuthController::class, 'confirmLogout'])->name('logout.confirm');
Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Role-Guarded Verification Routes (Phase 0 Smoke Testing)
| Enforces AGENTS.md §4: Exactly three staff roles; server-side 403 on forbidden.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:owner'])->group(function () {
    // Owner-only Official Receiving Bank Settings (Milestone A)
    Route::get('/admin/settings/bank', [\App\Http\Controllers\Admin\BankSettingsController::class, 'edit'])->name('admin.settings.bank');
    Route::put('/admin/settings/bank', [\App\Http\Controllers\Admin\BankSettingsController::class, 'update'])->name('admin.settings.bank.update');
    Route::get('/admin/bank-settings', [\App\Http\Controllers\Admin\BankSettingsController::class, 'edit'])->name('admin.bank-settings');

    // Owner-only Product Lifecycle Management Actions
    Route::post('/admin/products/{product:slug}/publish', [ProductLifecycleController::class, 'publish'])->name('admin.products.publish');
    Route::post('/admin/products/{product:slug}/unpublish', [ProductLifecycleController::class, 'unpublish'])->name('admin.products.unpublish');
    Route::post('/admin/products/{product:slug}/archive', [ProductLifecycleController::class, 'archive'])->name('admin.products.archive');
    Route::delete('/admin/products/{product:slug}', [ProductLifecycleController::class, 'destroy'])->name('admin.products.destroy');

    // Stage 4.4 Owner-Only Staff Administration Routes
    Route::get('/admin/staff', [StaffManagementController::class, 'index'])->name('admin.staff.index');
    Route::post('/admin/staff/invitations', [StaffManagementController::class, 'invite'])
        ->middleware('throttle:15,1')
        ->name('admin.staff.invitations.store');
    Route::post('/admin/staff/invitations/{id}/resend', [StaffManagementController::class, 'resendInvitation'])
        ->middleware('throttle:15,1')
        ->name('admin.staff.invitations.resend');
    Route::delete('/admin/staff/invitations/{id}', [StaffManagementController::class, 'revokeInvitation'])
        ->name('admin.staff.invitations.revoke');
    Route::patch('/admin/staff/{user}/role', [StaffManagementController::class, 'updateRole'])->name('admin.staff.role');
    Route::patch('/admin/staff/{user}/deactivate', [StaffManagementController::class, 'deactivate'])->name('admin.staff.deactivate');
    Route::patch('/admin/staff/{user}/reactivate', [StaffManagementController::class, 'reactivate'])->name('admin.staff.reactivate');
});

Route::middleware(['auth', 'role:owner,sales'])->group(function () {
    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
    Route::get('/admin/sales/dashboard', [SalesDashboardController::class, 'index'])->name('admin.sales.dashboard');
    Route::get('/admin/products', [ProductCatalogController::class, 'index'])->name('admin.products');
    Route::get('/admin/products/create', [ProductWizardController::class, 'create'])->name('admin.products.create');
    Route::post('/admin/products', [ProductWizardController::class, 'store'])->name('admin.products.store');
    Route::get('/admin/products/{product:slug}/edit', [ProductWizardController::class, 'edit'])->name('admin.products.edit');
    Route::put('/admin/products/{product:slug}', [ProductWizardController::class, 'update'])->name('admin.products.update');
    Route::patch('/admin/products/{product:slug}', [ProductWizardController::class, 'update']);

    // DEC-P2-10 Image Management Pipeline
    Route::post('/admin/products/{product:slug}/images', [ProductImageController::class, 'store'])->name('admin.products.images.store');
    Route::post('/admin/products/{product:slug}/images/import-url', [ProductImageController::class, 'importUrl'])->name('admin.products.images.import-url');
    Route::patch('/admin/products/{product:slug}/images/reorder', [ProductImageController::class, 'reorder'])->name('admin.products.images.reorder');
    Route::patch('/admin/products/{product:slug}/images/{image}', [ProductImageController::class, 'update'])->name('admin.products.images.update');
    Route::patch('/admin/products/{product:slug}/images/{image}/primary', [ProductImageController::class, 'setPrimary'])->name('admin.products.images.primary');
    Route::delete('/admin/products/{product:slug}/images/{image}', [ProductImageController::class, 'destroy'])->name('admin.products.images.destroy');

    // Safe Product Duplication (Owner or Sales)
    Route::post('/admin/products/{product:slug}/duplicate', [ProductLifecycleController::class, 'duplicate'])->name('admin.products.duplicate');

    Route::get('/admin/inventory', [ProductCatalogController::class, 'inventory'])->name('admin.inventory');

    // Stage 4.3 Physical Inventory Receiving, Approvals & Write-Offs
    Route::post('/admin/inventory/restock/immediate', [InventoryRestockController::class, 'storeImmediate'])->name('admin.inventory.restock.immediate');
    Route::post('/admin/inventory/restock/pending', [InventoryRestockController::class, 'storePending'])->name('admin.inventory.restock.pending');
    Route::get('/admin/inventory/restock-queue', [InventoryRestockController::class, 'queue'])->name('admin.inventory.restock-queue');
    Route::post('/admin/inventory/restock/{stockIn}/approve', [InventoryRestockController::class, 'approve'])->name('admin.inventory.restock.approve');
    Route::post('/admin/inventory/restock/{stockIn}/reject', [InventoryRestockController::class, 'reject'])->name('admin.inventory.restock.reject');
    Route::post('/admin/inventory/damage', [InventoryAdjustmentController::class, 'recordDamage'])->name('admin.inventory.damage');

    // Stage 4.3 Physical Stock Counts
    Route::get('/admin/inventory/counts', [StockCountController::class, 'index'])->name('admin.inventory.counts.index');
    Route::post('/admin/inventory/counts', [StockCountController::class, 'store'])->name('admin.inventory.counts.store');
    Route::get('/admin/inventory/counts/{stockCount:count_reference}', [StockCountController::class, 'show'])->name('admin.inventory.counts.show');
    Route::post('/admin/inventory/counts/{stockCount:count_reference}/items', [StockCountController::class, 'recordItem'])->name('admin.inventory.counts.items');
    Route::post('/admin/inventory/counts/{stockCount:count_reference}/submit', [StockCountController::class, 'submit'])->name('admin.inventory.counts.submit');
    Route::post('/admin/inventory/counts/{stockCount:count_reference}/approve', [StockCountController::class, 'approve'])->name('admin.inventory.counts.approve');
    Route::post('/admin/inventory/counts/{stockCount:count_reference}/reject', [StockCountController::class, 'reject'])->name('admin.inventory.counts.reject');

    // Stage 4.3 Low-Stock Alerts
    Route::get('/admin/inventory/alerts', [StockAlertController::class, 'index'])->name('admin.inventory.alerts.index');
    Route::post('/admin/inventory/alerts/{stockAlert}/acknowledge', [StockAlertController::class, 'acknowledge'])->name('admin.inventory.alerts.acknowledge');

    // Stage 4.3 Inventory Movements History Ledger
    Route::get('/admin/inventory/movements', [InventoryMovementController::class, 'index'])->name('admin.inventory.movements.index');

    // Stage 4.5 Audit Trail & Operational Reports
    Route::get('/admin/audit', [AuditLogViewerController::class, 'index'])->name('admin.audit.index');
    Route::get('/admin/audit/export/xlsx', [AuditLogViewerController::class, 'exportXlsx'])->name('admin.audit.export.xlsx');
    Route::get('/admin/audit/export/pdf', [AuditLogViewerController::class, 'exportPdf'])->name('admin.audit.export.pdf');
    Route::get('/admin/audit/{id}', [AuditLogViewerController::class, 'show'])->name('admin.audit.show');

    Route::get('/admin/reports', [OperationalReportController::class, 'index'])->name('admin.reports.index');
    Route::get('/admin/reports/export/{type}/xlsx', [OperationalReportController::class, 'exportXlsx'])->name('admin.reports.export.xlsx');
    Route::get('/admin/reports/export/{type}/pdf', [OperationalReportController::class, 'exportPdf'])->name('admin.reports.export.pdf');

    // Payment Verification Administration (Owner & Sales)
    Route::get('/admin/payment-verification', [\App\Http\Controllers\Admin\OrderPaymentVerificationController::class, 'index'])->name('admin.payment-verification');
    Route::get('/admin/payments/{reference}', [\App\Http\Controllers\Admin\OrderPaymentVerificationController::class, 'show'])->name('admin.payments.show');
    Route::post('/admin/payments/{reference}/verify', [\App\Http\Controllers\Admin\OrderPaymentVerificationController::class, 'verify'])->name('admin.payments.verify');
    Route::post('/admin/payments/{reference}/reject', [\App\Http\Controllers\Admin\OrderPaymentVerificationController::class, 'reject'])->name('admin.payments.reject');
    Route::get('/admin/payments/{reference}/receipt/{evidenceId}', [\App\Http\Controllers\Admin\OrderPaymentVerificationController::class, 'downloadReceipt'])->name('admin.payments.receipt');

    // Phase 3 — Stage 3.4 Service Payments & Verification Queue (Owner/Sales)
    Route::get('/admin/services/payments', [ServicePaymentVerificationController::class, 'index'])->name('admin.services.payments.index');

    // Phase 3 — Stage 3.1 Services Management Workbench
    Route::get('/admin/services', [ServiceManagementController::class, 'index'])->name('admin.services.index');
    Route::get('/admin/services/create', [ServiceManagementController::class, 'create'])->name('admin.services.create');
    Route::post('/admin/services/intake', [ServiceManagementController::class, 'intake'])->name('admin.services.intake');
    Route::get('/admin/services/{reference}', [ServiceManagementController::class, 'show'])->where('reference', '^SRV-\d{4}-\d{4,5}$')->name('admin.services.show');
    Route::post('/admin/services/{reference}/assign', [ServiceManagementController::class, 'assign'])->where('reference', '^SRV-\d{4}-\d{4,5}$')->name('admin.services.assign');
    Route::get('/admin/services/{reference}/photos/{index}', [ServiceManagementController::class, 'photo'])->where('reference', '^SRV-\d{4}-\d{4,5}$')->name('admin.services.photo');

    // Phase 3 — Stage 3.2 Service Estimates & Fee Waivers
    Route::post('/admin/services/{reference}/estimates/{estimate}/send', [ServiceEstimateController::class, 'send'])->name('admin.services.estimates.send');
    Route::post('/admin/services/{reference}/fees/{assessment}/waive', [ServiceFeeWaiverController::class, 'waive'])->name('admin.services.fees.waive');

    // Phase 3 — Stage 3.3 Workshop Parts Catalog & Inventory Management
    Route::get('/admin/workshop/parts', [WorkshopPartsController::class, 'index'])->name('admin.workshop.parts.index');
    Route::post('/admin/workshop/parts', [WorkshopPartsController::class, 'store'])->name('admin.workshop.parts.store');
    Route::patch('/admin/workshop/parts/{part}', [WorkshopPartsController::class, 'update'])->name('admin.workshop.parts.update');
    Route::post('/admin/workshop/parts/{part}/threshold', [WorkshopPartsController::class, 'updateThreshold'])->name('admin.workshop.parts.threshold');

    // Phase 3 — Stage 3.3 Retail-to-Workshop Stock Transfers
    Route::get('/admin/workshop/transfers', [RetailToWorkshopTransferController::class, 'index'])->name('admin.workshop.transfers.index');
    Route::post('/admin/workshop/transfers', [RetailToWorkshopTransferController::class, 'store'])->name('admin.workshop.transfers.store');
    Route::post('/admin/workshop/transfers/{transfer}/approve', [RetailToWorkshopTransferController::class, 'approve'])->name('admin.workshop.transfers.approve');
    Route::post('/admin/workshop/transfers/{transfer}/reject', [RetailToWorkshopTransferController::class, 'reject'])->name('admin.workshop.transfers.reject');
    Route::post('/admin/workshop/transfers/{transfer}/reverse', [RetailToWorkshopTransferController::class, 'reverse'])->name('admin.workshop.transfers.reverse');

    // Phase 3 — Stage 3.3 Service Job Parts Administration (Owner/Sales)
    Route::post('/admin/services/{reference}/parts/{part}/allocate', [ServiceJobPartsController::class, 'allocateStockedPart'])->name('admin.services.parts.allocate');
    Route::post('/admin/services/{reference}/parts/{part}/order', [ServiceJobPartsController::class, 'recordOrder'])->name('admin.services.parts.order');
    Route::post('/admin/services/{reference}/parts/{part}/receive', [ServiceJobPartsController::class, 'recordReceipt'])->name('admin.services.parts.receive');
    Route::post('/admin/services/{reference}/parts/{part}/remove', [ServiceJobPartsController::class, 'removePart'])->name('admin.services.parts.remove');

    // Phase 3 — Stage 3.4 Service Payments & Verification (Owner/Sales)
    Route::post('/admin/services/{serviceJob}/verify-payment', [ServicePaymentVerificationController::class, 'verify'])->name('admin.services.payments.verify');
    Route::post('/admin/services/{serviceJob}/evidence/{evidence}/reject', [ServicePaymentVerificationController::class, 'reject'])->name('admin.services.evidence.reject');
    Route::post('/admin/services/payments/{payment}/reverse', [ServicePaymentVerificationController::class, 'reverse'])->name('admin.services.payments.reverse');
    Route::post('/admin/services/payments/{payment}/refund', [ServicePaymentVerificationController::class, 'recordExternalRefund'])->name('admin.services.payments.refund');
    Route::get('/admin/services/{serviceJob}/payments/{evidence}/evidence', [ServicePaymentVerificationController::class, 'downloadEvidence'])->name('admin.services.evidence.download');

    // Phase 3 — Stage 3.5 Device Handover & Collection Counter Routes (Owner/Sales)
    Route::get('/admin/services/{reference}/handover', [\App\Http\Controllers\Admin\ServiceHandoverController::class, 'show'])->name('admin.services.handover.show');
    Route::post('/admin/services/{reference}/verify-code', [\App\Http\Controllers\Admin\ServiceHandoverController::class, 'verifyCode'])->name('admin.services.handover.verify-code');
    Route::post('/admin/services/{reference}/handover', [\App\Http\Controllers\Admin\ServiceHandoverController::class, 'executeHandover'])->name('admin.services.handover.execute');
    Route::post('/admin/services/{reference}/override-lost-code', [\App\Http\Controllers\Admin\ServiceHandoverController::class, 'overrideLostCode'])->name('admin.services.handover.override');
    Route::post('/admin/services/{reference}/toggle-collection-hold', [\App\Http\Controllers\Admin\ServiceHandoverController::class, 'toggleHold'])->name('admin.services.handover.toggle-hold');
    Route::post('/admin/services/{reference}/reissue-collection-code', [\App\Http\Controllers\Admin\ServiceHandoverController::class, 'reissueCode'])->name('admin.services.handover.reissue-code');

    // Phase 4 — Stage 4.1 & 4.2 Product Fulfilment Queue, Triage & Reports (Owner/Sales)
    Route::get('/admin/fulfilment', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'index'])->name('admin.fulfilment.index');
    Route::get('/admin/fulfilment/problems', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'problemsIndex'])->name('admin.fulfilment.problems.index');
    Route::post('/admin/fulfilment/problems/{problem:reference}/triage', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'triageProblem'])->name('admin.fulfilment.problems.triage');
    Route::post('/admin/fulfilment/problems/{problem:reference}/resolve', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'resolveProblem'])->name('admin.fulfilment.problems.resolve');
    Route::get('/admin/fulfilment/problems/{problem:reference}/evidence/{index}', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'downloadProblemEvidence'])->name('admin.fulfilment.problems.evidence');
    Route::get('/admin/fulfilment/reports', [\App\Http\Controllers\Admin\FulfilmentReportController::class, 'index'])->name('admin.fulfilment.reports.index');
    Route::get('/admin/fulfilment/reports/export/csv', [\App\Http\Controllers\Admin\FulfilmentReportController::class, 'exportCsv'])->name('admin.fulfilment.reports.export.csv');
    Route::get('/admin/fulfilment/reports/export/pdf', [\App\Http\Controllers\Admin\FulfilmentReportController::class, 'exportPdf'])->name('admin.fulfilment.reports.export.pdf');
    Route::get('/admin/fulfilment/{order:reference}', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'show'])->name('admin.fulfilment.show');
    Route::post('/admin/fulfilment/{order:reference}/start-picking', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'startPicking'])->name('admin.fulfilment.start-picking');
    Route::post('/admin/fulfilment/{order:reference}/record-pick', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'recordPick'])->name('admin.fulfilment.record-pick');
    Route::post('/admin/fulfilment/{order:reference}/pack', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'pack'])->name('admin.fulfilment.pack');
    Route::post('/admin/fulfilment/{order:reference}/mark-ready', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'markReady'])->name('admin.fulfilment.mark-ready');
    Route::post('/admin/fulfilment/{order:reference}/dispatch', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'dispatch'])->name('admin.fulfilment.dispatch');
    Route::post('/admin/fulfilment/{order:reference}/delay', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'markDelayed'])->name('admin.fulfilment.delay');
    Route::post('/admin/fulfilment/{order:reference}/delivery-updates', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'recordDeliveryUpdate'])->name('admin.fulfilment.delivery-updates');
    Route::post('/admin/fulfilment/{order:reference}/deliver', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'markDelivered'])->name('admin.fulfilment.deliver');
    Route::post('/admin/fulfilment/{order:reference}/counter-problem', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'reportCounterProblem'])->name('admin.fulfilment.counter-problem');
    Route::post('/admin/fulfilment/{order:reference}/check-code', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'checkCode'])->name('admin.fulfilment.check-code');
    Route::post('/admin/fulfilment/{order:reference}/handover', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'handover'])->name('admin.fulfilment.handover');
    Route::post('/admin/fulfilment/{order:reference}/reissue-code', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'reissueCode'])->name('admin.fulfilment.reissue-code');
    Route::get('/admin/fulfilment/{order:reference}/pick-slip', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'pickSlip'])->name('admin.fulfilment.pick-slip');
    Route::get('/admin/fulfilment/{order:reference}/delivery-note', [\App\Http\Controllers\Admin\OrderFulfilmentController::class, 'deliveryNote'])->name('admin.fulfilment.delivery-note');
});

// Stage 4.4 Public Staff Invitation Onboarding Routes
Route::get('/staff/invitation/{token}', [StaffInvitationAcceptanceController::class, 'show'])->name('staff.invitations.show');
Route::post('/staff/invitation/{token}', [StaffInvitationAcceptanceController::class, 'accept'])
    ->middleware('throttle:10,1')
    ->name('staff.invitations.accept');

// Backwards-compatible redirect from /admin/invitations/accept?token={token}
Route::get('/admin/invitations/accept', function (Request $request) {
    $token = $request->query('token');
    if ($token && is_string($token) && strlen($token) === 64 && ctype_xdigit($token)) {
        return redirect()->route('staff.invitations.show', ['token' => $token]);
    }

    return response()->json([
        'status' => 'ready',
        'message' => 'Staff invitation acceptance endpoint active.',
        'has_token' => ! empty($token),
    ]);
})->name('admin.invitations.accept');

Route::middleware(['auth', 'role:technician,owner'])->group(function () {
    Route::get('/admin/technician/jobs', [TechnicianJobController::class, 'index'])->name('admin.technician.jobs');
    Route::get('/admin/technician/jobs/{reference}', [TechnicianJobController::class, 'show'])->name('admin.technician.jobs.show');
    Route::post('/admin/technician/jobs/{reference}/status', [TechnicianJobController::class, 'updateStatus'])->name('admin.technician.jobs.status');

    // Phase 3 — Stage 3.2 Technician Diagnostics & Estimate Workbench
    Route::get('/admin/technician/jobs/{reference}/diagnose', [TechnicianJobController::class, 'diagnose'])->name('admin.technician.jobs.diagnose');
    Route::post('/admin/technician/jobs/{reference}/diagnose/start', [TechnicianJobController::class, 'startDiagnosisAction'])->name('admin.technician.jobs.diagnose.start');
    Route::post('/admin/technician/jobs/{reference}/findings', [TechnicianJobController::class, 'saveFindingsAction'])->name('admin.technician.jobs.findings');
    Route::post('/admin/technician/jobs/{reference}/estimates', [TechnicianJobController::class, 'draftEstimateAction'])->name('admin.technician.jobs.estimates.draft');

    // Phase 3 — Stage 3.3 Technician Parts Requests & Fitting Actions
    Route::post('/admin/technician/jobs/{job}/parts/request', [TechnicianJobPartsController::class, 'requestPart'])->name('admin.technician.parts.request');
    Route::post('/admin/technician/jobs/{job}/parts/{part}/fit', [TechnicianJobPartsController::class, 'markFitted'])->name('admin.technician.parts.fit');
});

/*
|--------------------------------------------------------------------------
| Customer Account & Orders Routes (Stage 0-C.3)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:customer'])->group(function () {
    Route::get('/customer/dashboard', [CustomerDashboardController::class, 'index'])->name('customer.dashboard');
    Route::get('/customer/orders', [CustomerDashboardController::class, 'orders'])->name('customer.orders');
    Route::get('/customer/services', [CustomerDashboardController::class, 'services'])->name('customer.services');
    Route::get('/customer/addresses', [CustomerDashboardController::class, 'addresses'])->name('customer.addresses');
    Route::get('/customer/support', [CustomerDashboardController::class, 'support'])->name('customer.support');
    Route::get('/customer/profile', [CustomerDashboardController::class, 'profile'])->name('customer.profile');

    // Stage 5.1 Customer Account, Security & Email-Change Confirmation Routes
    Route::patch('/customer/profile', [CustomerAccountController::class, 'updateProfile'])->name('customer.profile.update');
    Route::patch('/customer/profile/password', [CustomerAccountController::class, 'updatePassword'])->name('customer.password.update');
    Route::get('/customer/email-change/{token}', [CustomerAccountController::class, 'showEmailChangeConfirmation'])->name('customer.email-change.show');
    Route::post('/customer/email-change/{token}', [CustomerAccountController::class, 'confirmEmailChange'])
        ->middleware('throttle:10,1')
        ->name('customer.email-change.confirm');

    // Stage 5.1 Delivery-Only Address Book Routes
    Route::post('/customer/addresses', [CustomerAddressController::class, 'store'])->name('customer.addresses.store');
    Route::patch('/customer/addresses/{address}', [CustomerAddressController::class, 'update'])->name('customer.addresses.update');
    Route::post('/customer/addresses/{address}/default', [CustomerAddressController::class, 'setDefault'])->name('customer.addresses.default');
    Route::delete('/customer/addresses/{address}', [CustomerAddressController::class, 'destroy'])->name('customer.addresses.destroy');
});
