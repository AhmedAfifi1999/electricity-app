<?php

use App\Http\Controllers\BillingPeriodController;
use App\Http\Controllers\GhattasOperationController;
use App\Http\Controllers\Web\BillingPeriodController as WebBillingPeriodController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\GhattasOperationController as WebGhattasOperationController;
use App\Http\Controllers\Web\SubscriberController as WebSubscriberController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| واجهات الاستخدام (UI) - صفحات Blade يستخدمها المسؤول مباشرة من المتصفح
|--------------------------------------------------------------------------
*/

// الصفحة الرئيسية: لوحة كل الفواتير
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

// المشتركون: مكان إضافة المستخدمين
Route::get('/subscribers', [WebSubscriberController::class, 'index'])->name('subscribers.index');
Route::post('/subscribers', [WebSubscriberController::class, 'store'])->name('subscribers.store');
Route::post('/subscribers/{subscriber}/toggle-active', [WebSubscriberController::class, 'toggleActive'])->name('subscribers.toggle-active');

// الغاطس: مكان إضافة قراءات الغاطس (عام، مستقل عن أي فاتورة معينة)
Route::get('/ghattas', [WebGhattasOperationController::class, 'index'])->name('ghattas.index');
Route::post('/ghattas', [WebGhattasOperationController::class, 'store'])->name('ghattas.store');
Route::get('/ghattas/bulk', [WebGhattasOperationController::class, 'bulkForm'])->name('ghattas.bulk');
Route::post('/ghattas/bulk', [WebGhattasOperationController::class, 'bulkStore'])->name('ghattas.bulk-store');

// الفواتير: يجب تسجيل /billing-periods/create قبل /billing-periods/{period}
// حتى لا يفسّر Laravel كلمة "create" على أنها رقم فترة
Route::get('/billing-periods/create', [WebBillingPeriodController::class, 'create'])->name('billing-periods.create');
Route::post('/billing-periods', [WebBillingPeriodController::class, 'store'])->name('billing-periods.store');
Route::get('/billing-periods/{period}', [WebBillingPeriodController::class, 'show'])->name('billing-periods.show');
Route::get('/billing-periods/{period}/share', [WebBillingPeriodController::class, 'share'])->name('billing-periods.share');
Route::post('/billing-periods/{period}/home-readings', [WebBillingPeriodController::class, 'storeHomeReading'])->name('billing-periods.home-readings.store');
Route::post('/billing-periods/{period}/link-ghattas', [WebBillingPeriodController::class, 'linkGhattas'])->name('billing-periods.link-ghattas');
Route::post('/billing-periods/{period}/settings', [WebBillingPeriodController::class, 'updateSettings'])->name('billing-periods.settings');
Route::post('/billing-periods/{period}/run-calculate', [WebBillingPeriodController::class, 'runCalculate'])->name('billing-periods.run-calculate');
Route::post('/billing-periods/{period}/record-payment', [WebBillingPeriodController::class, 'recordPayment'])->name('billing-periods.record-payment');
Route::post('/billing-periods/{period}/pay-all', [WebBillingPeriodController::class, 'payAll'])->name('billing-periods.pay-all');
Route::delete('/billing-periods/{period}', [WebBillingPeriodController::class, 'destroy'])->name('billing-periods.destroy');

/*
|--------------------------------------------------------------------------
| API (JSON) - نفس المسارات السابقة، لأي استهلاك برمجي خارجي (Postman، تطبيق آخر...)
|--------------------------------------------------------------------------
*/

Route::prefix('api')->group(function () {
    Route::get('/billing-periods/{period}/preview', [BillingPeriodController::class, 'preview']);
    Route::get('/billing-periods/{period}/calculate', [BillingPeriodController::class, 'calculate']);
    Route::patch('/billing-periods/{period}/loss-split', [BillingPeriodController::class, 'updateLossSplit']);
    Route::patch('/billing-periods/{period}/distribution-mode', [BillingPeriodController::class, 'updateDistributionMode']);
    Route::put('/billing-periods/{period}/distribution-ratios', [BillingPeriodController::class, 'setDistributionRatios']);
    Route::patch('/billing-periods/{period}/price', [BillingPeriodController::class, 'updatePrice']);
    Route::post('/billing-periods/{period}/payments', [BillingPeriodController::class, 'recordPayment']);
    Route::get('/subscribers/{subscriber}/statement', [BillingPeriodController::class, 'subscriberStatement']);

    Route::get('/ghattas-operations', [GhattasOperationController::class, 'index']);
    Route::post('/ghattas-operations', [GhattasOperationController::class, 'store']);
});
