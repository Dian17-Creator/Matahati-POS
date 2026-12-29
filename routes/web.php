<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Master\CategoryController;
use App\Http\Controllers\Master\ProductController;
use App\Http\Controllers\Master\IngredientController;

use App\Http\Controllers\Master\ComboController;
use App\Http\Controllers\Master\CustomerTypeController;
use App\Http\Controllers\Master\PriceCategoryController;
use App\Http\Controllers\Master\ProductPriceController;
use App\Http\Controllers\Master\ProductRecipeController;
use App\Http\Controllers\Master\CustomerController;
use App\Http\Controllers\Master\OutletController;
use App\Http\Controllers\Master\PosUserController;
use App\Http\Controllers\Master\PaymentController;
use App\Http\Controllers\Master\VoucherController;
use App\Http\Controllers\Master\LoyaltyRewardController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\InventoryController;
use App\Http\Controllers\Purchase\PurchaseController;
use App\Http\Controllers\Purchase\PurchaseReturnController;
use App\Http\Controllers\Transaction\SalesController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

// Public Invoice View Route (Mendukung URL /pos/invoice/ dan /uploads/invoice/)
$invoiceHandler = function ($filename) {
    $sharedPath = '/var/www/shared/pos/invoice/' . $filename;
    $localPath = public_path('uploads' . DIRECTORY_SEPARATOR . 'invoice' . DIRECTORY_SEPARATOR . $filename);

    $path = file_exists($sharedPath) ? $sharedPath : (file_exists($localPath) ? $localPath : null);

    // Jika file fisik belum ada di storage, coba buatkan secara otomatis (on-demand fallback)
    if (! $path || ! file_exists($path)) {
        if (preg_match('/^invoice_([A-Za-z0-9]+)_(\d+)\.pdf$/', $filename, $matches)) {
            $cleanTrx = $matches[1];
            $salesH = \App\Models\MposSalesH::where('cnotransaction', 'like', "%{$cleanTrx}%")
                ->orWhere('cnotransaction', '#' . $cleanTrx)
                ->first();

            if (! $salesH) {
                $salesH = \App\Models\MposSalesoffH::where('cnotransaction', 'like', "%{$cleanTrx}%")
                    ->orWhere('cnotransaction', '#' . $cleanTrx)
                    ->first();
            }

            if ($salesH && class_exists(\App\Services\InvoicePdfService::class)) {
                $genFile = app(\App\Services\InvoicePdfService::class)->generate($salesH);
                if ($genFile) {
                    if (file_exists($sharedPath)) {
                        $path = $sharedPath;
                    } elseif (file_exists($localPath)) {
                        $path = $localPath;
                    }
                }
            }
        }
    }

    if (! $path || ! file_exists($path)) {
        abort(404, 'Invoice tidak ditemukan.');
    }

    return response()->file($path, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="' . $filename . '"',
    ]);
};

Route::get('/pos/invoice/{filename}', $invoiceHandler)->name('invoice.view');
Route::get('/uploads/invoice/{filename}', $invoiceHandler);

// Authentication Routes
Route::get('/login', [AuthController::class, 'showLogin'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'login'])->name('login.post')->middleware('guest');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Protected Routes
Route::middleware(['auth', 'prevent.cashier.write', 'restrict.report.user'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::match(['get', 'post'], '/switch-outlet', [\App\Http\Controllers\OutletSwitchController::class, 'switch'])->name('switch-outlet');

    // Activity Timeline (log aktivitas) di header
    Route::get('/activity-timeline', [\App\Http\Controllers\ActivityTimelineController::class, 'index'])->name('activity-timeline.index');
    Route::get('/activity-timeline/{id}', [\App\Http\Controllers\ActivityTimelineController::class, 'show'])->whereNumber('id')->name('activity-timeline.show');

    Route::get('/settings/about', [\App\Http\Controllers\Settings\AboutController::class, 'index'])->name('settings.about');
    Route::get('/settings/feature-map', [\App\Http\Controllers\Settings\FeatureMapController::class, 'index'])->name('settings.feature-map');

    // Profile Routes
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Master Data Routes
    Route::resource('categories', CategoryController::class);
    Route::resource('customer-types', CustomerTypeController::class)->except(['create', 'show', 'edit']);
    Route::post('products/import', [ProductController::class, 'import'])->name('products.import');
    Route::get('products/export', [ProductController::class, 'export'])->name('products.export');
    Route::get('products/copy-source', [ProductController::class, 'copySource'])->name('products.copy-source');
    Route::post('products/copy', [ProductController::class, 'copy'])->name('products.copy');
    Route::resource('products', ProductController::class)->except(['show']);
    Route::get('products/{product}/detail', [ProductController::class, 'show'])->name('products.show');
    Route::post('products/{product}/prices', [ProductPriceController::class, 'store'])->name('products.prices.store');
    Route::put('products/{product}/prices/{price}', [ProductPriceController::class, 'update'])->name('products.prices.update');
    Route::delete('products/{product}/prices/{price}', [ProductPriceController::class, 'destroy'])->name('products.prices.destroy');
    Route::post('products/{product}/recipes', [ProductRecipeController::class, 'store'])->name('products.recipes.store');
    Route::post('products/{product}/recipes/import', [ProductRecipeController::class, 'import'])->name('products.recipes.import');
    Route::put('products/{product}/recipes/{recipe}', [ProductRecipeController::class, 'update'])->name('products.recipes.update');
    Route::delete('products/{product}/recipes/{recipe}', [ProductRecipeController::class, 'destroy'])->name('products.recipes.destroy');
    Route::resource('ingredients', IngredientController::class);
    Route::post('combos/copy', [ComboController::class, 'copy'])->name('combos.copy');
    Route::put('combos/{id}/items', [ComboController::class, 'updateItems'])->name('combos.items.update');
    Route::resource('combos', ComboController::class);
    // Inventori Routes
    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/', [InventoryController::class, 'index'])->name('index');
        Route::get('/export-excel', [InventoryController::class, 'index'])->name('export-excel');
        Route::post('/stock-in/import-pdf', [InventoryController::class, 'importStockInPdf'])->name('stock-in.import-pdf');
        Route::post('/stock-in/import-excel', [InventoryController::class, 'importStockInExcel'])->name('stock-in.import-excel');
        Route::post('/stock-in', [InventoryController::class, 'storeStockIn'])->name('stock-in.store');
        Route::post('/stock-in/receive-purchase/{purchaseId}', [InventoryController::class, 'receivePurchase'])->name('stock-in.receive-purchase');
        Route::get('/stock-in/{id}', [InventoryController::class, 'showStockIn'])->name('stock-in.show');
        Route::put('/stock-in/{id}', [InventoryController::class, 'updateStockInHeader'])->name('stock-in.update');
        Route::put('/stock-in/{id}/posted', [InventoryController::class, 'updatePostedStockIn'])->name('stock-in.update-posted');
        Route::post('/stock-in/{id}/post', [InventoryController::class, 'postStockIn'])->name('stock-in.post');
        Route::post('/stock-in/{id}/cancel', [InventoryController::class, 'cancelStockIn'])->name('stock-in.cancel');
        Route::post('/stock-in/{id}/items', [InventoryController::class, 'addStockInItem'])->name('stock-in.items.store');
        Route::put('/stock-in/{id}/items/{itemId}', [InventoryController::class, 'updateStockInItem'])->name('stock-in.items.update');
        Route::delete('/stock-in/{id}/items/{itemId}', [InventoryController::class, 'destroyStockInItem'])->name('stock-in.items.destroy');
        Route::get('/stock-in/{id}/print', [InventoryController::class, 'printStockIn'])->name('stock-in.print');
        Route::post('/stock-out/import-pdf', [InventoryController::class, 'importStockOutPdf'])->name('stock-out.import-pdf');
        Route::post('/stock-out/import-excel', [InventoryController::class, 'importStockOutExcel'])->name('stock-out.import-excel');
        Route::post('/stock-out', [InventoryController::class, 'storeStockOut'])->name('stock-out.store');
        Route::get('/stock-out/{id}', [InventoryController::class, 'showStockOut'])->name('stock-out.show');
        Route::put('/stock-out/{id}', [InventoryController::class, 'updateStockOutHeader'])->name('stock-out.update');
        Route::put('/stock-out/{id}/posted', [InventoryController::class, 'updatePostedStockOut'])->name('stock-out.update-posted');
        Route::post('/stock-out/{id}/post', [InventoryController::class, 'postStockOut'])->name('stock-out.post');
        Route::post('/stock-out/{id}/cancel', [InventoryController::class, 'cancelStockOut'])->name('stock-out.cancel');
        Route::post('/stock-out/{id}/items', [InventoryController::class, 'addStockOutItem'])->name('stock-out.items.store');
        Route::put('/stock-out/{id}/items/{itemId}', [InventoryController::class, 'updateStockOutItem'])->name('stock-out.items.update');
        Route::delete('/stock-out/{id}/items/{itemId}', [InventoryController::class, 'destroyStockOutItem'])->name('stock-out.items.destroy');
        Route::get('/stock-out/{id}/print', [InventoryController::class, 'printStockOut'])->name('stock-out.print');

        // Stok Opname Routes
        Route::post('/stock-opname', [InventoryController::class, 'storeStockOpname'])->name('stock-opname.store');
        Route::get('/stock-opname/{id}', [InventoryController::class, 'showStockOpname'])->name('stock-opname.show');
        Route::put('/stock-opname/{id}', [InventoryController::class, 'updateStockOpname'])->name('stock-opname.update');
        Route::delete('/stock-opname/{id}', [InventoryController::class, 'destroyStockOpname'])->name('stock-opname.destroy');
        Route::post('/stock-opname/{id}/items', [InventoryController::class, 'storeStockOpnameItems'])->name('stock-opname.items.store');
        Route::put('/stock-opname/{id}/items/{itemId}', [InventoryController::class, 'updateStockOpnameItem'])->name('stock-opname.items.update');
        Route::delete('/stock-opname/{id}/items/{itemId}', [InventoryController::class, 'destroyStockOpnameItem'])->name('stock-opname.items.destroy');
        Route::post('/stock-opname/{id}/sync-system-stock', [InventoryController::class, 'syncStockOpnameSystemStock'])->name('stock-opname.sync-system-stock');
        Route::post('/stock-opname/{id}/post', [InventoryController::class, 'postStockOpname'])->name('stock-opname.post');
        Route::post('/stock-opname/{id}/cancel', [InventoryController::class, 'cancelStockOpname'])->name('stock-opname.cancel');
        Route::get('/stock-opname/{id}/print', [InventoryController::class, 'printStockOpname'])->name('stock-opname.print');
        Route::get('/stock-opname/{id}/export-excel', [InventoryController::class, 'exportStockOpnameExcel'])->name('stock-opname.export-excel');

        // Pergerakan Stok Export & Import
        Route::get('/movement/export-excel', [InventoryController::class, 'exportStockMovementExcel'])->name('movement.export-excel');
        Route::post('/movement/import-olsera', [InventoryController::class, 'importOlseraStockMovement'])->name('movement.import-olsera');

        // Produksi Stok Routes
        Route::post('/production', [InventoryController::class, 'storeProduction'])->name('production.store');
        Route::get('/production/{id}', [InventoryController::class, 'showProduction'])->name('production.show');
        Route::put('/production/{id}', [InventoryController::class, 'updateProductionHeader'])->name('production.update');
        Route::post('/production/{id}/post', [InventoryController::class, 'postProduction'])->name('production.post');
        Route::post('/production/{id}/cancel', [InventoryController::class, 'cancelProduction'])->name('production.cancel');
        Route::delete('/production/{id}', [InventoryController::class, 'destroyProduction'])->name('production.destroy');
        Route::post('/production/{id}/products', [InventoryController::class, 'addProductionProduct'])->name('production.products.store');
        Route::put('/production/{id}/products/{productId}', [InventoryController::class, 'updateProductionProduct'])->name('production.products.update');
        Route::delete('/production/{id}/products/{productId}', [InventoryController::class, 'destroyProductionProduct'])->name('production.products.destroy');
        Route::post('/production/{id}/materials', [InventoryController::class, 'addProductionMaterial'])->name('production.materials.store');
        Route::put('/production/{id}/materials/{materialId}', [InventoryController::class, 'updateProductionMaterial'])->name('production.materials.update');
        Route::delete('/production/{id}/materials/{materialId}', [InventoryController::class, 'destroyProductionMaterial'])->name('production.materials.destroy');
        Route::post('/production/{id}/additional-cost', [InventoryController::class, 'updateAdditionalCost'])->name('production.additional-cost');
        Route::post('/production/{id}/sync-stock', [InventoryController::class, 'syncProductionStock'])->name('production.sync-stock');
        Route::get('/production/{id}/print', [InventoryController::class, 'printProduction'])->name('production.print');
    });

    // POS Management Routes
    Route::post('customers/import', [CustomerController::class, 'import'])->name('customers.import');
    Route::get('customers/export', [CustomerController::class, 'export'])->name('customers.export');
    Route::resource('customers', CustomerController::class);
    Route::resource('payments', PaymentController::class);
    Route::post('vouchers/import', [VoucherController::class, 'import'])->name('vouchers.import');
    Route::resource('vouchers', VoucherController::class);
    Route::resource('loyalty-rewards', LoyaltyRewardController::class)->only(['index', 'store', 'update', 'destroy']);

    // Supplier & Purchase / Kontrol Stok
    Route::resource('suppliers', SupplierController::class);
    Route::prefix('purchases')->name('purchases.')->group(function () {
        Route::get('/', [PurchaseController::class, 'index'])->name('index');
        Route::post('/', [PurchaseController::class, 'store'])->name('store');
        Route::post('/import-pdf', [PurchaseController::class, 'importPdf'])->name('import-pdf');

        // Retur Pembelian Routes (wajib sebelum route /{id})
        Route::prefix('returns')->name('returns.')->group(function () {
            Route::get('/purchases-by-supplier', [PurchaseReturnController::class, 'getPurchasesBySupplier'])->name('purchases-by-supplier');
            Route::get('/po-items/{purchaseId}', [PurchaseReturnController::class, 'getPurchaseItems'])->name('po-items');
            Route::post('/', [PurchaseReturnController::class, 'store'])->name('store');
            Route::get('/{id}', [PurchaseReturnController::class, 'show'])->name('show');
            Route::patch('/{id}/note', [PurchaseReturnController::class, 'updateNote'])->name('update-note');
            Route::post('/{id}/items', [PurchaseReturnController::class, 'storeItem'])->name('items.store');
            Route::put('/{id}/items/{detailId}', [PurchaseReturnController::class, 'updateItem'])->name('items.update');
            Route::delete('/{id}/items/{detailId}', [PurchaseReturnController::class, 'destroyItem'])->name('items.destroy');
            Route::post('/{id}/post', [PurchaseReturnController::class, 'post'])->name('post');
            Route::post('/{id}/cancel', [PurchaseReturnController::class, 'cancel'])->name('cancel');
            Route::delete('/{id}', [PurchaseReturnController::class, 'destroy'])->name('destroy');
            Route::post('/{id}/payment', [PurchaseReturnController::class, 'updatePayment'])->name('update-payment');
            Route::get('/{id}/print', [PurchaseReturnController::class, 'print'])->name('print');
        });

        Route::get('/{id}', [PurchaseController::class, 'show'])->name('show');
        Route::put('/{id}/received', [PurchaseController::class, 'updateReceived'])->name('update-received');
        Route::patch('/{id}/shipping', [PurchaseController::class, 'updateShipping'])->name('update-shipping');
        Route::post('/{id}/items', [PurchaseController::class, 'addItem'])->name('add-item');
        Route::delete('/{id}/items/{detailId}', [PurchaseController::class, 'removeItem'])->name('remove-item');
        Route::post('/{id}/receive', [PurchaseController::class, 'receive'])->name('receive');
        Route::post('/{id}/cancel', [PurchaseController::class, 'cancel'])->name('cancel');
        Route::post('/{id}/payment', [PurchaseController::class, 'updatePayment'])->name('update-payment');
        Route::get('/{id}/print', [PurchaseController::class, 'print'])->name('print');
    });

    Route::prefix('sales')->name('sales.')->group(function () {
        Route::get('/', [SalesController::class, 'index'])->name('index');
        Route::get('/{id}', [SalesController::class, 'show'])->name('show');
    });

    // Routes khusus level Owner / Super Admin
    Route::middleware(['owner'])->group(function () {
        Route::resource('outlets', OutletController::class);
        Route::resource('businesses', \App\Http\Controllers\Master\BusinessController::class)
            ->only(['index', 'store', 'update', 'destroy']);
        Route::resource('pos-users', PosUserController::class);
    });

    // Pengaturan Pajak & Biaya + Catatan Resi POS
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('tax', [\App\Http\Controllers\Settings\TaxSettingWebController::class, 'index'])->name('tax');
        Route::put('tax', [\App\Http\Controllers\Settings\TaxSettingWebController::class, 'update'])->name('tax.update');
        Route::get('pos/receipt', [\App\Http\Controllers\Settings\TaxSettingWebController::class, 'receipt'])->name('pos.receipt');
        Route::put('pos/receipt', [\App\Http\Controllers\Settings\TaxSettingWebController::class, 'updateReceipt'])->name('pos.receipt.update');
        Route::get('pos/pass-key', [\App\Http\Controllers\Settings\PosPassKeyController::class, 'index'])->name('pos.pass-key');
        Route::put('pos/pass-key', [\App\Http\Controllers\Settings\PosPassKeyController::class, 'update'])->name('pos.pass-key.update');
        Route::get('pos/report-email', [\App\Http\Controllers\Settings\PosReportEmailController::class, 'index'])->name('pos.report-email');
        Route::put('pos/report-email', [\App\Http\Controllers\Settings\PosReportEmailController::class, 'update'])->name('pos.report-email.update');
        Route::get('pos/resto/layout', [\App\Http\Controllers\Settings\RestoLayoutController::class, 'index'])->name('pos.resto.layout');
        Route::post('pos/resto/layout', [\App\Http\Controllers\Settings\RestoLayoutController::class, 'store'])->name('pos.resto.layout.store');
        Route::put('pos/resto/layout/area', [\App\Http\Controllers\Settings\RestoLayoutController::class, 'updateArea'])->name('pos.resto.layout.update-area');
        Route::delete('pos/resto/layout/area', [\App\Http\Controllers\Settings\RestoLayoutController::class, 'destroyArea'])->name('pos.resto.layout.destroy-area');
        Route::get('pos/food-delivery', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'index'])->name('pos.food-delivery');
        Route::post('pos/food-delivery/import', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'importAll'])->name('pos.food-delivery.import-all');
        Route::get('pos/food-delivery/{platform}', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'show'])->name('pos.food-delivery.show');
        Route::post('pos/food-delivery/{platform}/import', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'import'])->name('pos.food-delivery.import');
        Route::patch('pos/food-delivery/{platform}/toggle', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'toggle'])->name('pos.food-delivery.toggle');
        Route::post('pos/food-delivery/{platform}/preset', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'updatePreset'])->name('pos.food-delivery.preset');
        Route::post('pos/food-delivery/{platform}/add-products', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'addProducts'])->name('pos.food-delivery.add-products');
        Route::patch('pos/food-delivery/{platform}/products/{productId}', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'updateProductPrice'])->name('pos.food-delivery.product.update');
        Route::delete('pos/food-delivery/{platform}/products', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'destroyProducts'])->name('pos.food-delivery.products.destroy');
        Route::put('pos/food-delivery/{platform}/products', [\App\Http\Controllers\Settings\FoodDeliverySettingController::class, 'updateProducts'])->name('pos.food-delivery.products.update');
    });

    // Report Routes
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('customer-product', [\App\Http\Controllers\Report\CustomerProductReportController::class, 'index'])->name('customer-product');
        Route::get('customer-product/products', [\App\Http\Controllers\Report\CustomerProductReportController::class, 'getProductsByCategory'])->name('customer-product.products');
        Route::get('customer-product/export', [\App\Http\Controllers\Report\CustomerProductReportController::class, 'exportExcel'])->name('customer-product.export');
        
        Route::get('sales-overview', [\App\Http\Controllers\Report\SalesOverviewReportController::class, 'index'])->name('sales-overview');
        Route::get('sales-overview/export', [\App\Http\Controllers\Report\SalesOverviewReportController::class, 'exportExcel'])->name('sales-overview.export');

        Route::get('sales-detail', [\App\Http\Controllers\Report\SalesDetailReportController::class, 'index'])->name('sales-detail');
        Route::get('sales-detail/export', [\App\Http\Controllers\Report\SalesDetailReportController::class, 'exportExcel'])->name('sales-detail.export');
        Route::post('sales-detail/import', [\App\Http\Controllers\Report\SalesDetailReportController::class, 'import'])->name('sales-detail.import');

        Route::get('sales-item', [\App\Http\Controllers\Report\SalesItemReportController::class, 'index'])->name('sales-item');
        Route::get('sales-item/export', [\App\Http\Controllers\Report\SalesItemReportController::class, 'exportExcel'])->name('sales-item.export');
        Route::post('sales-item/import', [\App\Http\Controllers\Report\SalesItemReportController::class, 'import'])->name('sales-item.import');

        Route::get('product-qty', [\App\Http\Controllers\Report\ProductQtyReportController::class, 'index'])->name('product-qty');
        Route::get('product-qty/export', [\App\Http\Controllers\Report\ProductQtyReportController::class, 'exportExcel'])->name('product-qty.export');

        Route::get('stock-in', [\App\Http\Controllers\Report\StockInReportController::class, 'index'])->name('stock-in');
        Route::get('stock-in/export', [\App\Http\Controllers\Report\StockInReportController::class, 'exportExcel'])->name('stock-in.export');

        Route::get('purchase-item', [\App\Http\Controllers\Report\PurchaseItemReportController::class, 'index'])->name('purchase-item');
        Route::get('purchase-item/export', [\App\Http\Controllers\Report\PurchaseItemReportController::class, 'exportExcel'])->name('purchase-item.export');
    });
});
