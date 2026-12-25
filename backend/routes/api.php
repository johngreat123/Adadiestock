<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\GoodsReceiptController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductImportController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\SetupController;
use App\Http\Controllers\Api\V1\StockAdjustmentController;
use App\Http\Controllers\Api\V1\SystemController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
| All routes are served under /api/v1 (see bootstrap/app.php).
*/

Route::get('health', HealthController::class)->middleware('throttle:30,1')->name('health');

// One-time setup (SETUP_TOKEN; closed once an account exists).
Route::get('setup', [SetupController::class, 'status'])->middleware('throttle:30,1')->name('setup.status');
Route::post('setup', [SetupController::class, 'run'])->middleware('throttle:signup')->name('setup.run');

// The update pop-up: make sure the new version's tables and columns exist
// before the phone reloads. Says what was applied.
Route::post('update/database', function () {
    $r = \App\Http\Middleware\EnsureDatabaseUpToDate::update(force: true);

    return \App\Support\ApiResponse::ok(['ok' => $r['ok'], 'applied' => count($r['ran']), 'waiting' => count($r['pending']), 'error' => $r['ok'] ? null : ($r['error'] ?? null)]);
})->middleware('throttle:6,1')->name('update.database');
// The version on the server and whether phones update by themselves.
Route::get('release', function () {
    $r = \App\Support\Release::current();
    $s = \App\Support\Release::settings();

    return \App\Support\ApiResponse::ok(['version' => $r['version'] ?? null, 'built' => $r['built'] ?? null, 'auto_update' => $s['auto_update'], 'notes' => $s['notes']]);
})->middleware('throttle:30,1')->name('release');
// Someone opened a share link (counted; the code inside is encrypted).
Route::post('invite/open', [\App\Http\Controllers\Api\V1\InviteController::class, 'opened'])->middleware('throttle:20,1')->name('invite.open');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
// Forgot password: a code by email, then a new password.
Route::post('auth/forgot', [\App\Http\Controllers\Api\V1\PasswordResetController::class, 'forgot'])->middleware('throttle:forgot')->name('auth.forgot');
Route::post('auth/reset', [\App\Http\Controllers\Api\V1\PasswordResetController::class, 'reset'])->middleware('throttle:reset')->name('auth.reset');

Route::middleware(['auth:sanctum', 'app.token', 'shop.open', 'password.changed', 'throttle:api'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');

    // Notifications: the bell list, mark read, and the live stream.
    Route::get('notifications', [\App\Http\Controllers\Api\V1\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [\App\Http\Controllers\Api\V1\NotificationController::class, 'read'])->name('notifications.read');
    Route::post('notifications/clear', [\App\Http\Controllers\Api\V1\NotificationController::class, 'clear'])->middleware('throttle:30,1')->name('notifications.clear');
    Route::get('notifications/stream', [\App\Http\Controllers\Api\V1\NotificationController::class, 'stream'])->name('notifications.stream');
    // My share link (encrypted) and its counts.
    Route::get('invite', [\App\Http\Controllers\Api\V1\InviteController::class, 'show'])->name('invite.show');
    Route::post('invite/shared', [\App\Http\Controllers\Api\V1\InviteController::class, 'shared'])->middleware('throttle:30,1')->name('invite.shared');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::post('auth/change-password', [AuthController::class, 'changePassword'])->name('auth.change-password');

    // Account support (developer only: the owner's account).
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
    Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::post('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');

    // Developer support: nightly-job results, backups, go-live checklist.
    Route::get('system/status', [SystemController::class, 'status'])->name('system.status');
    Route::post('system/audit-check', [SystemController::class, 'auditCheck'])->middleware('throttle:10,1')->name('system.audit-check');
    Route::get('system/access', [SystemController::class, 'access'])->name('system.access');
    Route::get('system/layout', [SystemController::class, 'layout'])->name('system.layout');
    Route::put('system/layout', [SystemController::class, 'updateLayout'])->middleware('throttle:20,1')->name('system.layout.update');
    Route::put('system/access', [SystemController::class, 'updateAccess'])->middleware('throttle:20,1')->name('system.access.update');
    Route::post('system/migrate', [SystemController::class, 'migrate'])->middleware('throttle:5,1')->name('system.migrate');
    Route::post('system/unblock', [SystemController::class, 'unblock'])->name('system.unblock');
    Route::post('system/backups', [SystemController::class, 'backup'])->middleware('throttle:5,1')->name('system.backups.store');

    // Email: personal choices and sending reports by email.
    Route::get('me/email-prefs', [\App\Http\Controllers\Api\V1\MailController::class, 'prefs'])->name('me.email-prefs');
    Route::put('me/email-prefs', [\App\Http\Controllers\Api\V1\MailController::class, 'updatePrefs'])->name('me.email-prefs.update');
    Route::post('mail/export', [\App\Http\Controllers\Api\V1\MailController::class, 'export'])->middleware('throttle:10,10')->name('mail.export');
    // Developer tools: shop overview, email settings, news, backup download, danger zone.
    Route::get('system/shop', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'shop'])->name('system.shop');
    Route::get('system/mail', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'mail'])->name('system.mail');
    Route::put('system/mail', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'updateMail'])->middleware('throttle:20,1')->name('system.mail.update');
    Route::post('system/mail/test', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'testMail'])->middleware('throttle:5,1')->name('system.mail.test');
    Route::post('system/news', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'news'])->middleware('throttle:5,10')->name('system.news');
    Route::get('system/backups/{name}', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'downloadBackup'])->middleware('throttle:10,1')->name('system.backups.download');
    Route::get('system/release', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'release'])->name('system.release');
    Route::put('system/release', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'updateRelease'])->middleware('throttle:20,1')->name('system.release.update');
    Route::post('system/release/push', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'pushUpdate'])->middleware('throttle:6,10')->name('system.release.push');
    Route::post('system/release/refresh', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'refreshEveryone'])->middleware('throttle:10,10')->name('system.release.refresh');
    Route::post('system/danger', [\App\Http\Controllers\Api\V1\DeveloperController::class, 'danger'])->middleware('throttle:5,10')->name('system.danger');

    // Categories.
    Route::put('categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
    Route::apiResource('categories', CategoryController::class)->whereNumber('category');

    // Settings (owner).
    Route::get('settings', [SettingController::class, 'show'])->name('settings.show');
    Route::patch('settings', [SettingController::class, 'update'])->name('settings.update');

    // Products.
    Route::get('products/lookup', [ProductController::class, 'lookup'])->name('products.lookup');
    Route::get('products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
    Route::post('products/import/preview', [ProductImportController::class, 'preview'])->middleware('throttle:20,1')->name('products.import.preview');
    Route::post('products/import/confirm', [ProductImportController::class, 'confirm'])->name('products.import.confirm');
    Route::apiResource('products', ProductController::class)->whereNumber('product');
    Route::post('products/{product}/archive', [ProductController::class, 'archive'])->whereNumber('product')->name('products.archive');
    Route::post('products/{product}/restore', [ProductController::class, 'restore'])->whereNumber('product')->name('products.restore');
    Route::get('products/{product}/price-history', [ProductController::class, 'priceHistory'])->whereNumber('product')->name('products.price-history');
    Route::post('products/{product}/images', [ProductController::class, 'addImage'])->whereNumber('product')->middleware('throttle:30,1')->name('products.images.store');
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Stock added (counted in).
    Route::get('goods-receipts', [GoodsReceiptController::class, 'index'])->name('goods-receipts.index');
    Route::post('goods-receipts', [GoodsReceiptController::class, 'store'])->name('goods-receipts.store');
    Route::get('goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'show'])->whereNumber('goodsReceipt')->name('goods-receipts.show');

    // Sales.
    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::post('sales', [SaleController::class, 'store'])->middleware('throttle:60,1')->name('sales.store');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->whereNumber('sale')->name('sales.show');
    Route::post('sales/{sale}/returns', [SaleController::class, 'return'])->whereNumber('sale')->name('sales.returns.store');

    // Leases: goods taken now, paid in parts.
    // Devices: each phone registers itself; the developer sees them and messages one person or device.
    Route::post('devices/register', [\App\Http\Controllers\Api\V1\DeviceController::class, 'register'])->middleware('throttle:20,1')->name('devices.register');
    Route::get('system/devices', [\App\Http\Controllers\Api\V1\DeviceController::class, 'index'])->name('system.devices');
    Route::delete('system/devices/{device}', [\App\Http\Controllers\Api\V1\DeviceController::class, 'destroy'])->whereNumber('device')->name('system.devices.destroy');
    Route::post('system/messages', [\App\Http\Controllers\Api\V1\DeviceController::class, 'message'])->middleware('throttle:20,1')->name('system.messages');
    // Customers: from the name/phone on sales and credit sales.
    Route::get('customers', [\App\Http\Controllers\Api\V1\CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/history', [\App\Http\Controllers\Api\V1\CustomerController::class, 'show'])->name('customers.show');
    Route::get('leases', [\App\Http\Controllers\Api\V1\LeaseController::class, 'index'])->name('leases.index');
    Route::post('leases', [\App\Http\Controllers\Api\V1\LeaseController::class, 'store'])->middleware('throttle:60,1')->name('leases.store');
    Route::get('leases/{lease}', [\App\Http\Controllers\Api\V1\LeaseController::class, 'show'])->whereNumber('lease')->name('leases.show');
    Route::post('leases/{lease}/payments', [\App\Http\Controllers\Api\V1\LeaseController::class, 'pay'])->whereNumber('lease')->middleware('throttle:60,1')->name('leases.payments.store');
    Route::put('leases/{lease}/schedule', [\App\Http\Controllers\Api\V1\LeaseController::class, 'schedule'])->whereNumber('lease')->name('leases.schedule');
    // Stock adjustments and counts.
    Route::get('stock-adjustments', [StockAdjustmentController::class, 'index'])->name('stock-adjustments.index');
    Route::post('stock-adjustments', [StockAdjustmentController::class, 'store'])->name('stock-adjustments.store');
    Route::post('stock-counts', [StockAdjustmentController::class, 'stockCount'])->name('stock-counts.store');

    // Reports (owner).
    Route::get('reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
    Route::get('reports/stock', [ReportController::class, 'stock'])->name('reports.stock');
    Route::get('reports/sales/pdf', [ReportController::class, 'salesPdf'])->middleware('throttle:20,1')->name('reports.sales.pdf');
    Route::get('reports/stock/pdf', [ReportController::class, 'stockPdf'])->middleware('throttle:20,1')->name('reports.stock.pdf');

    // Audit trail (read-only).
    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

    Route::delete('products/{product}/images/{image}', [ProductController::class, 'removeImage'])->whereNumber(['product', 'image'])->name('products.images.destroy');
});

// The developer's desktop tools, when installed (not part of the public code).
if (is_file(__DIR__.'/console-api.php')) {
    require __DIR__.'/console-api.php';
}
