<?php

use App\Http\Controllers\Admin\AromaController;
use App\Http\Controllers\Admin\BalanceController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\CancellationRequestController;
use App\Http\Controllers\Admin\CashClosingController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\ExpenseTypeController;
use App\Http\Controllers\Admin\FragranceInventoryController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PosController;
use App\Http\Controllers\Admin\PosDashboardController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SaleController;
use App\Http\Controllers\Admin\StockTransferController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Sin página pública: la raíz manda al panel (o al login si no hay sesión).
|--------------------------------------------------------------------------
*/

Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('home');

Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        /*
        | Panel
        */
        Route::get('dashboard', [PosDashboardController::class, 'index'])
            ->name('dashboard')
            ->middleware('permission:dashboard.view');

        /*
        | Punto de venta
        */
        Route::get('pos', [PosController::class, 'index'])
            ->name('pos.index')
            ->middleware('permission:sales.create');

        Route::post('pos', [PosController::class, 'store'])
            ->name('pos.store')
            ->middleware('permission:sales.create');

        /*
        | Ventas
        */
        Route::get('sales', [SaleController::class, 'index'])
            ->name('sales.index')
            ->middleware('permission:sales.view');

        Route::get('sales/{sale}', [SaleController::class, 'show'])
            ->name('sales.show')
            ->middleware('permission:sales.view');

        Route::get('sales/{sale}/ticket', [SaleController::class, 'ticket'])
            ->name('sales.ticket')
            ->middleware('permission:sales.view');

        Route::get('sales/{sale}/pdf', [SaleController::class, 'pdf'])
            ->name('sales.pdf')
            ->middleware('permission:sales.view');

        Route::post('sales/{sale}/cancellation', [SaleController::class, 'requestCancellation'])
            ->name('sales.cancellation')
            ->middleware('permission:sales.cancel-request');

        /*
        | Notificaciones
        */
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])
            ->name('notifications.read-all')
            ->middleware('permission:dashboard.view');

        Route::post('notifications/{id}/read', [NotificationController::class, 'read'])
            ->name('notifications.read')
            ->middleware('permission:dashboard.view');

        /*
        | Cancelaciones (solicitudes y aprobación)
        */
        Route::get('cancellations', [CancellationRequestController::class, 'index'])
            ->name('cancellations.index')
            ->middleware('permission:cancellations.view');

        Route::post('cancellations/{cancellation}/approve', [CancellationRequestController::class, 'approve'])
            ->name('cancellations.approve')
            ->middleware('permission:cancellations.approve');

        Route::post('cancellations/{cancellation}/reject', [CancellationRequestController::class, 'reject'])
            ->name('cancellations.reject')
            ->middleware('permission:cancellations.approve');

        /*
        | Cierres diarios
        */
        Route::get('closings', [CashClosingController::class, 'index'])
            ->name('closings.index')
            ->middleware('permission:closings.view');

        Route::get('closings/create', [CashClosingController::class, 'create'])
            ->name('closings.create')
            ->middleware('permission:closings.create');

        Route::post('closings', [CashClosingController::class, 'store'])
            ->name('closings.store')
            ->middleware('permission:closings.create');

        Route::get('closings/{closing}', [CashClosingController::class, 'show'])
            ->name('closings.show')
            ->middleware('permission:closings.view');

        Route::get('closings/{closing}/pdf', [CashClosingController::class, 'pdf'])
            ->name('closings.pdf')
            ->middleware('permission:closings.view');

        Route::delete('closings/{closing}', [CashClosingController::class, 'destroy'])
            ->name('closings.destroy')
            ->middleware('permission:closings.reopen');

        /*
        | Gastos y balance
        */
        Route::resource('expenses', ExpenseController::class)
            ->except(['show'])
            ->middlewareFor('index', 'permission:expenses.view')
            ->middlewareFor(['create', 'store'], 'permission:expenses.create')
            ->middlewareFor(['edit', 'update'], 'permission:expenses.edit')
            ->middlewareFor('destroy', 'permission:expenses.delete');

        Route::post('expenses/{expense}/cancellation', [ExpenseController::class, 'requestCancellation'])
            ->name('expenses.cancellation')
            ->middleware('permission:expenses.cancel-request');

        Route::resource('expense-types', ExpenseTypeController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->middleware('permission:expense-types.manage');

        Route::get('balance', [BalanceController::class, 'index'])
            ->name('balance.index')
            ->middleware('permission:expenses.view');

        Route::get('balance/ticket', [BalanceController::class, 'ticket'])
            ->name('balance.ticket')
            ->middleware('permission:expenses.view');

        Route::get('balance/pdf', [BalanceController::class, 'pdf'])
            ->name('balance.pdf')
            ->middleware('permission:expenses.view');

        /*
        | Inventario
        */
        Route::get('inventory', [InventoryController::class, 'index'])
            ->name('inventory.index')
            ->middleware('permission:inventory.view');

        Route::get('inventory/movements', [InventoryController::class, 'movements'])
            ->name('inventory.movements')
            ->middleware('permission:inventory.movements');

        Route::get('inventory/entry', [InventoryController::class, 'create'])
            ->name('inventory.entry')
            ->middleware('permission:inventory.entry');

        Route::post('inventory/entry', [InventoryController::class, 'store'])
            ->name('inventory.store')
            ->middleware('permission:inventory.entry');

        /*
        | Inventario de fragancias (frascos y gramos)
        */
        Route::get('inventario-fragancias', [FragranceInventoryController::class, 'index'])
            ->name('fragrance-stock.index')
            ->middleware('permission:inventory.view');

        Route::put('inventario-fragancias/orden', [FragranceInventoryController::class, 'updateOrder'])
            ->name('fragrance-stock.order')
            ->middleware('permission:fragancias.edit');

        Route::get('inventario-fragancias/movimientos', [FragranceInventoryController::class, 'movements'])
            ->name('fragrance-stock.movements')
            ->middleware('permission:inventory.movements');

        /*
        | Traspasos entre sucursales
        */
        Route::get('transfers', [StockTransferController::class, 'index'])
            ->name('transfers.index')
            ->middleware('permission:transfers.view');

        Route::get('transfers/create', [StockTransferController::class, 'create'])
            ->name('transfers.create')
            ->middleware('permission:transfers.create');

        Route::post('transfers', [StockTransferController::class, 'store'])
            ->name('transfers.store')
            ->middleware('permission:transfers.create');

        Route::get('transfers/{transfer}', [StockTransferController::class, 'show'])
            ->name('transfers.show')
            ->middleware('permission:transfers.view');

        Route::post('transfers/{transfer}/approve', [StockTransferController::class, 'approve'])
            ->name('transfers.approve')
            ->middleware('permission:transfers.approve');

        Route::post('transfers/{transfer}/reject', [StockTransferController::class, 'reject'])
            ->name('transfers.reject')
            ->middleware('permission:transfers.approve');

        Route::post('transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])
            ->name('transfers.cancel')
            ->middleware('permission:transfers.create');

        /*
        | Reportes
        */
        Route::get('reports/export', [ReportController::class, 'export'])
            ->name('reports.export')
            ->middleware('permission:reports.view');

        Route::get('reports/pdf', [ReportController::class, 'pdf'])
            ->name('reports.pdf')
            ->middleware('permission:reports.view');

        /*
        | Catálogos
        */
        Route::patch('products/{product}/refillable', [ProductController::class, 'toggleRefillable'])
            ->name('products.refillable')
            ->middleware('permission:products.edit');

        Route::resource('products', ProductController::class)
            ->middlewareFor(['index', 'show'], 'permission:products.view')
            ->middlewareFor(['create', 'store'], 'permission:products.create')
            ->middlewareFor(['edit', 'update'], 'permission:products.edit')
            ->middlewareFor('destroy', 'permission:products.delete');

        Route::resource('fragancias', AromaController::class)
            ->names('aromas')
            ->parameters(['fragancias' => 'aroma'])
            ->except(['index', 'show'])
            ->middlewareFor(['create', 'store'], 'permission:fragancias.create')
            ->middlewareFor(['edit', 'update'], 'permission:fragancias.edit')
            ->middlewareFor('destroy', 'permission:fragancias.delete');

        Route::resource('branches', BranchController::class)
            ->except(['destroy'])
            ->middlewareFor(['index', 'show'], 'permission:branches.view')
            ->middlewareFor(['create', 'store'], 'permission:branches.create')
            ->middlewareFor(['edit', 'update'], 'permission:branches.edit');

        Route::resource('payment-methods', PaymentMethodController::class)
            ->except(['show'])
            ->middlewareFor('index', 'permission:payment-methods.view')
            ->middlewareFor(['create', 'store'], 'permission:payment-methods.create')
            ->middlewareFor(['edit', 'update'], 'permission:payment-methods.edit')
            ->middlewareFor('destroy', 'permission:payment-methods.delete');

        /*
        | Seguridad
        */
        Route::resource('users', UserController::class)
            ->middlewareFor(['index', 'show'], 'permission:users.view')
            ->middlewareFor(['create', 'store'], 'permission:users.create')
            ->middlewareFor(['edit', 'update'], 'permission:users.edit')
            ->middlewareFor('destroy', 'permission:users.delete');

        Route::resource('roles', RoleController::class)
            ->middlewareFor(['index', 'show'], 'permission:roles.view')
            ->middlewareFor(['create', 'store'], 'permission:roles.create')
            ->middlewareFor(['edit', 'update'], 'permission:roles.edit')
            ->middlewareFor('destroy', 'permission:roles.delete');

        Route::resource('permissions', PermissionController::class)
            ->middlewareFor(['index', 'show'], 'permission:permissions.view')
            ->middlewareFor(['create', 'store'], 'permission:permissions.create')
            ->middlewareFor(['edit', 'update'], 'permission:permissions.edit')
            ->middlewareFor('destroy', 'permission:permissions.delete');
    });

require __DIR__.'/settings.php';
