<?php

use App\Http\Controllers\Api\AffiliateController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CauseController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\ImageEnhanceController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\CustomerDashboardController;
use App\Http\Controllers\Api\EVRiController;
use App\Http\Controllers\Api\JoinUsController;
use App\Http\Controllers\Api\NewsletterController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductPriceOfferController;
use App\Http\Controllers\Api\ProductReviewController;
use App\Http\Controllers\Api\PublicSellerController;
use App\Http\Controllers\Api\SellerDashboardController;
use App\Http\Controllers\Api\SellerNotificationController;
use App\Http\Controllers\Api\SellerReportController;
use App\Http\Controllers\Api\SponsorRequestController;
use App\Http\Controllers\Api\SupportCaseController;
use App\Http\Controllers\Api\TraderVerificationController;
use App\Http\Controllers\Api\WalletController;
use App\Http\Controllers\Api\WishlistController;
use App\Http\Controllers\Api\WithdrawalController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::controller(AuthController::class)->group(function () {
        Route::post('/signup', 'signup')->name('api.v1.signup');
        Route::post('/verify-otp', 'verifyOtp')->name('api.v1.verify-otp');
        Route::post('/resend-otp', 'resendOtp')->name('api.v1.resend-otp');
        Route::post('/forgot-password', 'forgotPassword')->middleware('throttle:10,1')->name('api.v1.forgot-password');
        Route::post('/forgot-password/verify-otp', 'forgotPasswordVerifyOtp')->middleware('throttle:15,1')->name('api.v1.forgot-password.verify-otp');
        Route::post('/forgot-password/reset', 'forgotPasswordReset')->middleware('throttle:10,1')->name('api.v1.forgot-password.reset');
        Route::post('/login', 'login')->name('api.v1.login');
        Route::post('/auth/social', 'socialLogin')->middleware('throttle:20,1')->name('api.v1.auth.social');
        Route::post('/logout', 'logout')->name('api.v1.logout')->middleware('auth:api');
        Route::get('/my-user-info', 'myUserInfo')->name('api.v1.my-user-info')->middleware('jwt.auth');
        Route::post('/my-notification-settings', 'updateNotificationSettings')->name('api.v1.my-notification-settings')->middleware('jwt.auth');
        Route::post('/update-profile', 'updateProfile')->name('api.v1.update-profile')->middleware('jwt.auth');
        Route::post('/change-password', 'changePassword')->name('api.v1.change-password')->middleware('jwt.auth');
    });

    Route::prefix('affiliates')->name('api.v1.affiliates.')->controller(AffiliateController::class)->group(function () {
        Route::get('/programme', 'programme')->name('programme');
        Route::post('/click', 'click')->middleware('throttle:30,1')->name('click');
        Route::get('/codes/{code}', 'checkCode')->middleware('throttle:20,1')->name('codes.check');

        Route::middleware('jwt.auth')->group(function () {
            Route::get('/me', 'me')->name('me');
            Route::post('/apply', 'apply')->middleware('throttle:10,1')->name('apply');
            Route::post('/verify-email', 'verifyEmail')->middleware('throttle:10,1')->name('verify-email');
            Route::post('/resend-code', 'resendCode')->middleware('throttle:3,1')->name('resend-code');
            Route::put('/me', 'update')->name('update');
            Route::get('/dashboard', 'dashboard')->name('dashboard');
            Route::get('/commissions', 'commissions')->name('commissions');
            Route::get('/products', 'products')->name('products');
            Route::get('/payouts', 'payouts')->name('payouts');
            Route::post('/payouts', 'requestPayout')->middleware('throttle:10,1')->name('payouts.request');
            Route::post('/payouts/{id}/cancel', 'cancelPayout')->whereNumber('id')->name('payouts.cancel');
            Route::get('/statement', 'statement')->name('statement');
        });
    });

    Route::post('/images/clean-background', [ImageEnhanceController::class, 'cleanBackground'])
        ->middleware(['jwt.auth', 'can.trade', 'throttle:30,1'])
        ->name('api.v1.images.clean-background');

    Route::post('/products/{id}/try-on', [ImageEnhanceController::class, 'tryOn'])
        ->middleware(['jwt.auth', 'throttle:6,1'])
        ->whereNumber('id')
        ->name('api.v1.products.try-on');

    Route::prefix('products')->controller(ProductController::class)->group(function () {
        Route::get('/', 'index')->name('api.v1.products.index');
        Route::get('/similar/{id}', 'similar')->name('api.v1.products.similar');
        Route::get('/categories', 'categories')->name('api.v1.products.categories');
        Route::get('/sizes', 'sizes')->name('api.v1.products.sizes');
        Route::get('/my-most-wishlisted', 'myMostWishlisted')->name('api.v1.products.my-most-wishlisted')->middleware('jwt.auth');
        Route::get('/details/{id}', 'show')->name('api.v1.products.show');
        Route::post('/store', 'store')->name('api.v1.products.store')->middleware(['jwt.auth', 'can.trade']);
        Route::put('/{id}', 'update')->name('api.v1.products.update')->middleware(['jwt.auth', 'can.trade']);
        Route::post('/{id}', 'update')->name('api.v1.products.update.post')->middleware(['jwt.auth', 'can.trade']); // POST for FormData (PHP doesn't parse PUT body)
        Route::patch('/{id}/listing-status', 'updateListingStatus')->name('api.v1.products.listing-status')->middleware(['jwt.auth', 'can.trade']);
        Route::delete('/{id}', 'destroy')->name('api.v1.products.destroy')->middleware(['jwt.auth', 'can.trade']);
    });

    Route::get('/products/details/{id}/reviews', [ProductReviewController::class, 'index'])->name('api.v1.products.reviews.index');
    Route::get('/products/details/{id}/reviews/me', [ProductReviewController::class, 'myReview'])->name('api.v1.products.reviews.me')->middleware('jwt.auth');
    Route::put('/products/details/{id}/reviews/me', [ProductReviewController::class, 'updateMyReview'])->name('api.v1.products.reviews.update-me')->middleware('jwt.auth');
    Route::post('/products/details/{id}/reviews', [ProductReviewController::class, 'store'])->name('api.v1.products.reviews.store')->middleware('jwt.auth');

    Route::get('/seller/reviews', [ProductReviewController::class, 'sellerIndex'])->name('api.v1.seller.reviews.index')->middleware('jwt.auth');

    Route::get('/customer/dashboard/stats', [CustomerDashboardController::class, 'stats'])
        ->middleware('jwt.auth')
        ->name('api.v1.customer.dashboard.stats');

    Route::get('/seller/dashboard/stats', [SellerDashboardController::class, 'stats'])
        ->middleware('jwt.auth')
        ->name('api.v1.seller.dashboard.stats');

    Route::get('/sellers/{id}/profile', [PublicSellerController::class, 'show'])->name('api.v1.sellers.profile.show');
    Route::get('/sellers/{sellerId}/reviews', [ProductReviewController::class, 'publicSellerReviews'])->name('api.v1.sellers.reviews.index');

    Route::post('/seller-reports', [SellerReportController::class, 'store'])
        ->middleware(['jwt.auth', 'throttle:20,1'])
        ->name('api.v1.seller-reports.store');

    Route::prefix('wishlist')->controller(WishlistController::class)->middleware('jwt.auth')->group(function () {
        Route::get('/', 'index')->name('api.v1.wishlist.index');
        Route::post('/', 'store')->name('api.v1.wishlist.store');
        Route::get('/check', 'check')->name('api.v1.wishlist.check');
        Route::delete('/{id}', 'destroy')->name('api.v1.wishlist.destroy');
        Route::delete('/product/{productId}', 'destroyByProduct')->name('api.v1.wishlist.destroy-by-product');
    });

    Route::prefix('cart')->controller(CartController::class)->middleware('jwt.auth')->group(function () {
        Route::get('/', 'index')->name('api.v1.cart.index');
        Route::post('/', 'store')->name('api.v1.cart.store')->middleware('can.trade');
        Route::delete('/', 'clear')->name('api.v1.cart.clear');
        Route::put('/{id}', 'update')->name('api.v1.cart.update')->middleware('can.trade');
        Route::delete('/{id}', 'destroy')->name('api.v1.cart.destroy');
    });

    Route::prefix('product-price-offers')->controller(ProductPriceOfferController::class)->middleware('jwt.auth')->group(function () {
        Route::post('/', 'store')->name('api.v1.product-price-offers.store')->middleware('can.trade');
        Route::get('/mine', 'myOffers')->name('api.v1.product-price-offers.mine');
        Route::get('/seller', 'sellerIndex')->name('api.v1.product-price-offers.seller-index');
        Route::post('/{id}/approve', 'approve')->name('api.v1.product-price-offers.approve')->middleware('can.trade');
        Route::post('/{id}/decline', 'decline')->name('api.v1.product-price-offers.decline')->middleware('can.trade');
    });

    Route::prefix('sponsor-requests')->controller(SponsorRequestController::class)->group(function () {
        Route::get('/', 'index')->name('api.v1.sponsor-requests.index');
        Route::get('/{id}/public', 'publicShow')->name('api.v1.sponsor-requests.public-show');
        Route::get('/seller', 'sellerIndex')->name('api.v1.sponsor-requests.seller-index')->middleware('jwt.auth');
        Route::get('/my-requests', 'myRequests')->name('api.v1.sponsor-requests.my-requests')->middleware('jwt.auth');
        Route::post('/', 'store')->name('api.v1.sponsor-requests.store')->middleware('jwt.auth');
        Route::get('/{id}', 'show')->name('api.v1.sponsor-requests.show')->middleware('jwt.auth');
    });

    Route::prefix('orders')->controller(OrderController::class)->middleware('jwt.auth')->group(function () {
        Route::post('/create-payment-intent', 'createPaymentIntent')->name('api.v1.orders.create-payment-intent')->middleware('can.trade');
        Route::post('/checkout', 'checkout')->name('api.v1.orders.checkout')->middleware('can.trade');
        Route::post('/sponsor-checkout', 'sponsorCheckout')->name('api.v1.orders.sponsor-checkout')->middleware('can.trade');
        Route::post('/confirm-payment', 'confirmPayment')->name('api.v1.orders.confirm-payment')->middleware('can.trade');
        Route::post('/paypal/create-order', 'createPayPalOrder')->name('api.v1.orders.paypal.create-order')->middleware('can.trade');
        Route::post('/paypal/capture-order', 'capturePayPalOrder')->name('api.v1.orders.paypal.capture-order')->middleware('can.trade');
        Route::get('/seller', 'sellerIndex')->name('api.v1.orders.seller-index');
        Route::put('/seller/{id}/status', 'sellerUpdateStatus')->name('api.v1.orders.seller-update-status')->middleware('can.trade');
        Route::get('/sponsored', 'sponsoredIndex')->name('api.v1.orders.sponsored-index');
        Route::post('/{id}/cancel', 'cancel')->name('api.v1.orders.cancel');
        Route::post('/{id}/refund', 'refund')->name('api.v1.orders.refund');
        Route::get('/', 'index')->name('api.v1.orders.index');
        Route::get('/{id}', 'show')->name('api.v1.orders.show');
    });

    // Trader accounts fill in their verification here; buying and selling stays blocked until it is approved.
    Route::prefix('trader/verification')->controller(TraderVerificationController::class)->middleware(['jwt.auth', 'trader'])->group(function () {
        Route::get('/', 'show');
        Route::put('/', 'update');
        Route::post('/submit', 'submit')->middleware('throttle:10,1');
        Route::post('/documents', 'uploadDocument')->middleware('throttle:30,1');
        Route::delete('/documents/{id}', 'deleteDocument')->whereNumber('id');
    });

    Route::prefix('seller/notifications')->controller(SellerNotificationController::class)->middleware('jwt.auth')->group(function () {
        Route::get('/unread-count', 'unreadCount')->name('api.v1.seller.notifications.unread-count');
        Route::post('/mark-read', 'markRead')->name('api.v1.seller.notifications.mark-read');
        Route::get('/', 'index')->name('api.v1.seller.notifications.index');
    });

    // Stripe webhook (no auth required)
    Route::post('/stripe/webhook', [OrderController::class, 'handleWebhook'])->name('api.v1.stripe.webhook');

    // Join Us Applications (no auth required)
    Route::post('/join-us', [JoinUsController::class, 'store'])->name('api.v1.join-us.store');

    Route::get('/causes', [CauseController::class, 'index'])->name('api.v1.causes.index');

    Route::prefix('support-cases')->controller(SupportCaseController::class)->middleware('jwt.auth')->group(function () {
        Route::get('/', 'index')->name('api.v1.support-cases.index');
        Route::post('/', 'store')->name('api.v1.support-cases.store');
        Route::get('/{id}', 'show')->name('api.v1.support-cases.show');
        Route::post('/{id}/messages', 'addMessage')->name('api.v1.support-cases.messages');
    });

    // Contact Form (no auth required)
    Route::post('/contact', [ContactController::class, 'store'])->name('api.v1.contact.store');

    Route::post('/newsletter/subscribe', [NewsletterController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('api.v1.newsletter.subscribe');

    // EVRi Integration
    Route::get('/evri/authenticate', [EVRiController::class, 'authenticate'])->name('api.v1.evri.authenticate');
    Route::post('/evri/validate-address', [EVRiController::class, 'validateAddress'])->name('api.v1.evri.validate-address');
    Route::get('/evri/rates', [EVRiController::class, 'getRates'])->name('api.v1.evri.rates');
    Route::post('/evri/webhook', [EVRiController::class, 'webhook'])->name('api.v1.evri.webhook');

    // EVRi Admin Routes (protected)
    Route::middleware('jwt.auth')->group(function () {
        Route::post('/evri/checkout-rates', [EVRiController::class, 'checkoutRates'])->name('api.v1.evri.checkout-rates');
        Route::post('/evri/transactions/{transaction}/create-label', [EVRiController::class, 'createLabel'])->name('api.v1.evri.create-label');
        Route::get('/evri/shipments/{shipment}/tracking', [EVRiController::class, 'getTrackingInfo'])->name('api.v1.evri.tracking');
        Route::put('/evri/shipments/{shipment}', [EVRiController::class, 'updateShipment'])->name('api.v1.evri.update-shipment');
        Route::post('/evri/shipments/{shipment}/cancel', [EVRiController::class, 'cancelLabel'])->name('api.v1.evri.cancel');
        Route::post('/evri/tracking/update', [EVRiController::class, 'updateTracking'])->name('api.v1.evri.update-tracking');

        // Wallet Routes
        Route::prefix('wallet')->controller(WalletController::class)->group(function () {
            Route::get('/', 'index')->name('api.v1.wallet.index');
            Route::get('/balance', 'index')->name('api.v1.wallet.balance'); // Alias for frontend compatibility
            Route::get('/transactions', 'transactions')->name('api.v1.wallet.transactions');
            Route::get('/payment-methods', 'paymentMethods')->name('api.v1.wallet.payment-methods');
            Route::post('/payment-methods', 'storePaymentMethod')->name('api.v1.wallet.payment-methods.store');
            Route::put('/payment-methods/{id}', 'updatePaymentMethod')->name('api.v1.wallet.payment-methods.update');
            Route::delete('/payment-methods/{id}', 'deletePaymentMethod')->name('api.v1.wallet.payment-methods.delete');
            Route::post('/payment-methods/{id}/set-default', 'setDefaultPaymentMethod')->name('api.v1.wallet.payment-methods.set-default');
        });

        // Withdrawal Routes
        Route::prefix('withdrawals')->controller(WithdrawalController::class)->group(function () {
            Route::get('/', 'index')->name('api.v1.withdrawals.index');
            Route::post('/', 'store')->name('api.v1.withdrawals.store')->middleware('can.trade');
            Route::get('/limits', 'withdrawalLimits')->name('api.v1.withdrawals.limits');
            Route::get('/{id}', 'show')->name('api.v1.withdrawals.show');
            Route::put('/{id}/cancel', 'cancel')->name('api.v1.withdrawals.cancel');
        });
    });

    Route::prefix('conversations')->controller(ConversationController::class)->middleware('jwt.auth')->group(function () {
        Route::get('/', 'index')->name('api.v1.conversations.index');
        Route::post('/', 'store')->name('api.v1.conversations.store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('api.v1.conversations.show');
        Route::get('/{id}/messages', 'messages')->whereNumber('id')->name('api.v1.conversations.messages');
        Route::post('/{id}/messages', 'storeMessage')->whereNumber('id')->name('api.v1.conversations.messages.store');
        Route::post('/{id}/upload', 'upload')->whereNumber('id')->name('api.v1.conversations.upload');
        Route::post('/{id}/read', 'markRead')->whereNumber('id')->name('api.v1.conversations.read');
    });
});
