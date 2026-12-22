<?php

use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\api\ContactController;
use App\Http\Controllers\Api\Invoice\InvoiceController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\Product\ProductController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware((['auth:sanctum', 'user.expired']));

Route::get('/get-appname', function () {
    return response()->json(['name' => config('app.name', 'app.env')]);
});

Route::controller(UserController::class)->group(function () {
    Route::post('/signup', 'signup');
    Route::post('/signin', 'singin')->middleware('throttle:signin');
    Route::post('/subscriptions', 'planSelection');
    Route::get('/company-details', 'fetchComapnyDetails');
    Route::post('/company-details', 'companyDetails');
    Route::patch('/company-details/tax-percentage', 'updateTaxPercentage')->middleware('auth:sanctum');
    Route::get('/dashboard-details', 'dashboardDetails');
    Route::get('/admin-dashboard-details', 'adminDashboardDetails')->middleware(['auth:sanctum', 'user.expired']);
    Route::post('/sub-vendors', 'addSubVendor')->middleware(['auth:sanctum', 'user.expired']);
    Route::patch('/sub-vendors/{id}', 'activateSubVendor')->middleware(['auth:sanctum', 'user.expired']);

});

Route::controller(ContactController::class)->group(function () {
    Route::get('/contacts', 'index');
    Route::post('/contact-us', 'store');
    Route::put('/contacts/{contact}', 'update')->middleware(['auth:sanctum', 'user.expired']);
});


Route::controller(LocationController::class)->group(function () {
    Route::get('/countries', 'getCountries');
    Route::post('/states', 'getStates');
    Route::post('/cities', 'getCities');
});

Route::get('/plans', PlanController::class);

Route::controller(InvoiceController::class)->group(function () {
    Route::post('/basic-invoice', 'storeBasic');
    Route::get('/invoice/{encryptedId}', 'showBasicInvoice');
    Route::get('/invoices', 'fetchAllInvoice');

    Route::post('/pro-invoice', 'storePro');
    Route::get('/pro-invoices', 'fetchAllProInvoice');
    Route::get('/pro-invoice/{encryptedId}', 'showProInvoice');
    Route::post('/pro-monthly-report', 'showProMonthlyReport');

})->middleware(['auth:sanctum', 'user.expired']);

Route::controller(CategoryController::class)->group(function () {
    Route::get('/categories', 'index');
    Route::post('/categories', 'store');
})->middleware(['auth:sanctum', 'user.expired']);

Route::controller(ProductController::class)->group(function () {
    Route::get('/products', 'index');
    Route::post('/products', 'storeProduct');
    Route::post('/update-stock', 'updateStock');
    Route::get('/products/{uuid}', 'showProductDetails');
})->middleware(['auth:sanctum', 'user.expired']);

Route::controller(TicketController::class)->group(function () {
    Route::get('/tickets', 'index');
    Route::post('/tickets', 'store');
    Route::put('/tickets/{ticket}', 'update');
})->middleware(['auth:sanctum', 'user.expired']);

