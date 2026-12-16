<?php

use App\Http\Controllers\Admin\WalletController;
use App\Http\Controllers\Admin\WithdrawalController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Backend\AffiliateController;
use App\Http\Controllers\Backend\BrandController;
use App\Http\Controllers\Backend\CategoryController;
use App\Http\Controllers\Backend\ConditionController;
use App\Http\Controllers\Backend\ContactController;
use App\Http\Controllers\Backend\DashboardController;
use App\Http\Controllers\Backend\JoinUsApplicationController;
use App\Http\Controllers\Backend\LanguageController;
use App\Http\Controllers\Backend\NewsletterSubscriberController;
use App\Http\Controllers\Backend\PlatformSettingController;
use App\Http\Controllers\Backend\ProductController;
use App\Http\Controllers\Backend\RoleController;
use App\Http\Controllers\Backend\TraderVerificationController;
use App\Http\Controllers\Backend\SellerReportController;
use App\Http\Controllers\Backend\SizeController;
use App\Http\Controllers\Backend\SponsorRequestController;
use App\Http\Controllers\Backend\SupportCaseController;
use App\Http\Controllers\Backend\TransactionController;
use App\Http\Controllers\Backend\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('admin.dashboard.index');
});
Route::get('/admin', function () {
    return redirect()->route('admin.dashboard.index');
});

Route::controller(AuthController::class)->group(function () {
    Route::get('/login', 'login')->name('auth.login');
    Route::post('/login', 'loginSubmit')->name('auth.login.submit');
    // Route::get('/register', 'register')->name('auth.register');
    // Route::post('/register', 'registerSubmit')->name('auth.register.submit');
    Route::post('/logout', 'logout')->name('auth.logout');
});

Route::controller(ProfileController::class)->group(function () {
    Route::get('/profile', 'index')->name('profile.index');
    Route::post('/profile/update', 'update')->name('profile.update');
});

Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
    Route::prefix('dashboard')->name('dashboard.')->controller(DashboardController::class)->group(function () {
        Route::get('/', 'index')->name('index');
    });
    Route::prefix('platform-settings')->name('platform-settings.')->controller(PlatformSettingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/update', 'update')->name('update');
    });
    Route::prefix('roles')->name('roles.')->controller(RoleController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('brands')->name('brands.')->controller(BrandController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('conditions')->name('conditions.')->controller(ConditionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('categories')->name('categories.')->controller(CategoryController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::put('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('sizes')->name('sizes.')->controller(SizeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('products')->name('products.')->controller(ProductController::class)->group(function () {
        Route::get('/', 'allIndex')->name('index');
        Route::get('/merchandise', 'merchandiseIndex')->name('merchandise.index');
        Route::get('/hajra', 'hajraIndex')->name('hajra.index');
        Route::get('/list', 'list')->name('list');
        Route::get('/create/{catalogType}', 'create')->name('create')->where('catalogType', 'merchandise|hajra');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::put('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        Route::post('/approve/{id}', 'approve')->name('approve');
        Route::post('/reject/{id}', 'reject')->name('reject');
        Route::post('/return/{id}', 'returnForCorrection')->name('return');
        Route::post('/approval-status/{id}', 'updateApprovalStatus')->name('approval-status');
    });
    Route::prefix('users')->name('users.')->controller(UserController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::put('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('languages')->name('languages.')->controller(LanguageController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::put('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('sponsor-requests')->name('sponsor-requests.')->controller(SponsorRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::post('/approve/{id}', 'approve')->name('approve');
        Route::post('/reject/{id}', 'reject')->name('reject');
        Route::post('/return/{id}', 'returnForCorrection')->name('return');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('transactions')->name('transactions.')->controller(TransactionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::get('/complete/{id}', 'complete')->name('complete');
        Route::post('/refund/{id}', 'refund')->name('refund');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('merchandise-transactions')->name('merchandise-transactions.')->controller(TransactionController::class)->group(function () {
        Route::get('/', 'merchandiseIndex')->name('index');
        Route::get('/list', 'merchandiseList')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::get('/complete/{id}', 'complete')->name('complete');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('hajra-transactions')->name('hajra-transactions.')->controller(TransactionController::class)->group(function () {
        Route::get('/', 'hajraIndex')->name('index');
        Route::get('/list', 'hajraList')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::get('/complete/{id}', 'complete')->name('complete');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('join-us-applications')->name('join-us-applications.')->controller(JoinUsApplicationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::post('/approve/{id}', 'approve')->name('approve');
        Route::post('/reject/{id}', 'reject')->name('reject');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('contacts')->name('contacts.')->controller(ContactController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('trader-verifications')->name('trader-verifications.')->controller(TraderVerificationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::post('/{id}/approve', 'approve')->name('approve');
        Route::post('/{id}/reject', 'reject')->name('reject');
        Route::get('/documents/{id}', 'document')->name('document');
    });
    Route::prefix('seller-reports')->name('seller-reports.')->controller(SellerReportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::post('/{id}/status', 'updateStatus')->name('update-status');
    });
    Route::prefix('support-cases')->name('support-cases.')->controller(SupportCaseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/acknowledge', 'acknowledge')->name('acknowledge');
        Route::post('/{id}/assign', 'assign')->name('assign');
        Route::post('/{id}/messages', 'addMessage')->name('messages');
        Route::post('/{id}/decide', 'decide')->name('decide');
    });
    Route::prefix('newsletter-subscribers')->name('newsletter-subscribers.')->controller(NewsletterSubscriberController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export-csv', 'exportCsv')->name('export-csv');
        Route::get('/list', 'list')->name('list');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('affiliates')->name('affiliates.')->controller(AffiliateController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/show/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{id}/status', 'updateStatus')->whereNumber('id')->name('status');
        Route::post('/{id}/founding', 'toggleFounding')->whereNumber('id')->name('founding');
        Route::post('/{id}/adjust', 'adjust')->whereNumber('id')->name('adjust');
        Route::get('/commissions', 'commissions')->name('commissions');
        Route::post('/commissions/{id}', 'updateCommission')->whereNumber('id')->name('commissions.update');
        Route::get('/payouts', 'payouts')->name('payouts');
        Route::post('/payouts/{id}', 'updatePayout')->whereNumber('id')->name('payouts.update');
        Route::get('/rates', 'rates')->name('rates');
        Route::post('/settings', 'updateSettings')->name('settings');
        Route::post('/rates/{id}', 'updateProductRate')->whereNumber('id')->name('rates.update');
        Route::get('/reports', 'reports')->name('reports');
    });
    Route::prefix('wallets')->name('wallets.')->controller(WalletController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::get('/{id}/transactions', 'transactions')->name('transactions');
    });
    Route::prefix('withdrawals')->name('withdrawals.')->controller(WithdrawalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->name('list');
        Route::get('/show/{id}', 'show')->name('show');
        Route::post('/{id}/approve', 'approve')->name('approve');
        Route::post('/{id}/reject', 'reject')->name('reject');
        Route::get('/statistics', 'statistics')->name('statistics');
    });
});
