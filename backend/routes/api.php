<?php

use Illuminate\Session\Middleware\StartSession;
use App\Http\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\{
    UomController,
    CompanyController,
    BranchController,
    ColorController,
    TreatmentController,
    ExpenseCategoryController,
    PaymentMethodController,
    TransportTemplateController,
    ProductionStatusController,
    WorkerController,
    SupplierController,
    MaterialController,
    CustomerController,
    CustomerContactController,
    CustomerItemController,
    NanuKnowledgeController,
    PriceListController,
    PriceListLineController,
    GoodsReceiptController,
    CustodyController,
    AuthController,
    DeliveryOrderController,
    AcceptanceController,
    AuditLogController,
    CustomerReturnController,
    CustomerPoController,
    InvoiceController,
    PaymentController,
    DashboardController,
    ReportController,
    WarehouseController,
    MaterialReceiptController,
    MaterialUsageController,
    StockController,
    WorkOrderController,
    UserController,
    PuffyController,
    ErpDocumentationController,
};

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware([StartSession::class, 'throttle:5,1']);

    Route::middleware([StartSession::class, 'auth'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/change-password', [AuthController::class, 'changePassword']);

        Route::middleware(EnsurePasswordChanged::class)->group(function () {
        // Master Data (Protected by Auth)
        Route::post('master-data/import/{resource}', [\App\Http\Controllers\Api\V1\MasterDataImportController::class, 'store']);
        Route::apiResource('uoms', UomController::class);
        Route::apiResource('companies', CompanyController::class);
        Route::apiResource('branches', BranchController::class);
        Route::apiResource('colors', ColorController::class);
        Route::apiResource('treatments', TreatmentController::class);
        Route::apiResource('expense-categories', ExpenseCategoryController::class);
        Route::apiResource('payment-methods', PaymentMethodController::class);
        Route::apiResource('transport-templates', TransportTemplateController::class);
        Route::apiResource('production-statuses', ProductionStatusController::class);
        Route::apiResource('workers', WorkerController::class);
        Route::apiResource('suppliers', SupplierController::class);
        Route::apiResource('materials', MaterialController::class);
        Route::apiResource('customers', CustomerController::class);
        Route::apiResource('customer-contacts', CustomerContactController::class);
        Route::apiResource('customer-items', CustomerItemController::class);
        Route::apiResource('price-lists', PriceListController::class);
        Route::apiResource('price-list-lines', PriceListLineController::class);
        Route::get('custody-locations', [CustodyController::class, 'locations']);
        Route::get('custody-balances', [CustodyController::class, 'balances']);
        Route::get('custody-ledger', [CustodyController::class, 'ledger']);
        Route::post('goods-receipts/{goodsReceipt}/submit', [GoodsReceiptController::class, 'submit']);
        Route::post('goods-receipts/{goodsReceipt}/post', [GoodsReceiptController::class, 'post']);
        Route::post('goods-receipts/{goodsReceipt}/cancel', [GoodsReceiptController::class, 'cancel']);
        Route::apiResource('goods-receipts', GoodsReceiptController::class);

        // Phase 4: Customer PO
        Route::post('customer-pos/{customerPo}/activate', [CustomerPoController::class, 'activate']);
        Route::post('customer-pos/{customerPo}/cancel', [CustomerPoController::class, 'cancel']);
        Route::post('customer-pos/{customerPo}/close', [CustomerPoController::class, 'close']);
        Route::apiResource('customer-pos', CustomerPoController::class);

        // Phase 4: Delivery Orders (Surat Jalan)
        Route::post('delivery-orders/{deliveryOrder}/submit', [DeliveryOrderController::class, 'submit']);
        Route::post('delivery-orders/{deliveryOrder}/deliver', [DeliveryOrderController::class, 'deliver']);
        Route::post('delivery-orders/{deliveryOrder}/cancel', [DeliveryOrderController::class, 'cancel']);
        Route::apiResource('delivery-orders', DeliveryOrderController::class);

        // Phase 4: Customer Acceptance
                Route::post('acceptances/{acceptance}/submit', [AcceptanceController::class, 'submit']);
                Route::post('acceptances/{acceptance}/post', [AcceptanceController::class, 'post']);
                Route::post('acceptances/{acceptance}/cancel', [AcceptanceController::class, 'cancel']);
                Route::apiResource('acceptances', AcceptanceController::class)->except(['update', 'destroy']);

                // Customer returns after customer acceptance
                Route::post('customer-returns/{customerReturn}/post', [CustomerReturnController::class, 'post']);
                Route::post('customer-returns/{customerReturn}/cancel', [CustomerReturnController::class, 'cancel']);
                Route::apiResource('customer-returns', CustomerReturnController::class)->only(['index', 'store', 'show']);

                // Phase 5: Invoice
                Route::get('invoices/eligible-delivery-orders', [InvoiceController::class, 'eligibleDeliveryOrders']);
                Route::post('invoices/{invoice}/post', [InvoiceController::class, 'post']);
                Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel']);
                Route::apiResource('invoices', InvoiceController::class)->except(['update', 'destroy']);

                // Phase 5: Payment
                Route::get('customers/{customer}/outstanding', [PaymentController::class, 'customerOutstanding']);
                Route::apiResource('payments', PaymentController::class)->only(['index', 'store', 'show']);

                // Document Templates & HTML Editor
                Route::get('document-templates/{documentTemplate}/versions', [\App\Http\Controllers\Api\V1\DocumentTemplateController::class, 'versions']);
                Route::post('document-templates/{documentTemplate}/restore/{version}', [\App\Http\Controllers\Api\V1\DocumentTemplateController::class, 'restoreVersion']);
                Route::post('document-templates/{documentTemplate}/activate', [\App\Http\Controllers\Api\V1\DocumentTemplateController::class, 'activate']);
                Route::apiResource('document-templates', \App\Http\Controllers\Api\V1\DocumentTemplateController::class);

                // Global Audit History — Owner only until branch scope is persisted.
                Route::get('audit-logs', [AuditLogController::class, 'index']);
                Route::get('audit-logs/export.csv', [AuditLogController::class, 'exportCsv']);

                // Dashboard Summary
                Route::get('dashboard/summary', [DashboardController::class, 'summary']);

                // Advanced Reporting
                Route::get('reports/financial', [ReportController::class, 'financial']);
                Route::get('reports/receivables', [ReportController::class, 'receivables']);
                Route::get('reports/operational', [ReportController::class, 'operational']);
                Route::get('reports/custody', [ReportController::class, 'custody']);

                // Inventory & Material Module
                Route::apiResource('warehouses', WarehouseController::class);
                Route::post('material-receipts/{materialReceipt}/post', [MaterialReceiptController::class, 'post']);
                Route::post('material-receipts/{materialReceipt}/cancel', [MaterialReceiptController::class, 'cancel']);
                Route::apiResource('material-receipts', MaterialReceiptController::class);
                Route::post('material-usages/{materialUsage}/post', [MaterialUsageController::class, 'post']);
                Route::post('material-usages/{materialUsage}/cancel', [MaterialUsageController::class, 'cancel']);
                Route::apiResource('material-usages', MaterialUsageController::class);
                Route::get('stocks', [StockController::class, 'index']);
                Route::post('stocks/adjust', [StockController::class, 'adjust']);
                Route::get('stock-movements', [StockController::class, 'movements']);
                Route::get('stocks/low-stock', [StockController::class, 'lowStock']);

                // Work Order & Production Module
                Route::post('work-orders/{workOrder}/post', [WorkOrderController::class, 'post']);
                Route::apiResource('work-orders', WorkOrderController::class)->only(['index', 'store', 'show']);
                Route::post('work-order-lines/{line}/stage-movements', [WorkOrderController::class, 'storeStageMovement']);
                Route::post('work-order-lines/{line}/qc-inspections', [WorkOrderController::class, 'storeQcInspection']);

                // User Management
                Route::apiResource('users', UserController::class);

                // Puffy AI Assistant Routes
                Route::post('puffy/chat', [PuffyController::class, 'chat']);
                Route::get('puffy/quick-questions', [PuffyController::class, 'quickQuestions']);
                Route::get('puffy/knowledge/templates', [PuffyController::class, 'knowledgeTemplates']);
                Route::post('puffy/feedback', [PuffyController::class, 'feedback']);
                Route::get('nanu/candidates', [NanuKnowledgeController::class, 'indexCandidates']);
                Route::post('nanu/candidates', [NanuKnowledgeController::class, 'storeCandidate']);
                Route::post('nanu/candidates/{id}/review', [NanuKnowledgeController::class, 'reviewCandidate']);
                Route::get('nanu/official', [NanuKnowledgeController::class, 'indexOfficial']);
                // ERP Documentation Center
                Route::get('documentation/categories', [ErpDocumentationController::class, 'categories']);
                Route::get('documentation', [ErpDocumentationController::class, 'index']);
                Route::get('documentation/{slug}', [ErpDocumentationController::class, 'show']);
                Route::post('documentation', [ErpDocumentationController::class, 'store']);
                Route::put('documentation/{id}', [ErpDocumentationController::class, 'update']);
                Route::post('documentation/{id}/publish', [ErpDocumentationController::class, 'publish']);
                Route::post('documentation/{id}/feedback', [ErpDocumentationController::class, 'feedback']);
                Route::post('puffy/actions', [PuffyController::class, 'createAction']);
                Route::post('puffy/actions/{id}/confirm', [PuffyController::class, 'confirmAction']);
                Route::post('puffy/actions/{id}/cancel', [PuffyController::class, 'cancelAction']);
        });
        });
    });
