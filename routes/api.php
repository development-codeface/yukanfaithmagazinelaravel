<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ArticleController;
use App\Http\Controllers\Api\MagazineIssueController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\BannerController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\ApparelCategoryController;
use App\Http\Controllers\Api\ApparelProductController;
use App\Http\Controllers\TrialPaymentSheetController;


Route::middleware('api')->group(function () {
    Route::get('/ping', function () {
        return response()->json(['message' => 'API is working!']);
    });

    Route::post('/register', [AuthController::class, 'register'])->name('api.register');
    Route::post('/login', [AuthController::class, 'login'])->name('api.login');
    Route::post('/forgot-password/send-otp', [\App\Http\Controllers\Api\ForgotPasswordController::class, 'sendOtp'])->middleware('throttle:5,1')->name('api.password.send-otp');
    Route::post('/forgot-password/verify-otp', [\App\Http\Controllers\Api\ForgotPasswordController::class, 'verifyOtp'])->middleware('throttle:20,1')->name('api.password.verify-otp');
    Route::post('/forgot-password/reset-password', [\App\Http\Controllers\Api\ForgotPasswordController::class, 'resetPassword'])->middleware('throttle:20,1')->name('api.password.reset');

    Route::middleware('api.token:optional')->prefix('plans')->group(function () {
        Route::get('/', [PlanController::class, 'index'])->name('api.plans.index');
        Route::get('/{plan}', [PlanController::class, 'show'])->name('api.plans.show');
    });

       

    Route::middleware('api.token')->prefix('user')->group(function () {
        Route::get('/library', [\App\Http\Controllers\ReadingHistoryController::class, 'index'])->name('api.user.library');
        Route::post('/articles/{article}/reading-progress', [\App\Http\Controllers\ReadingHistoryController::class, 'updateArticle'])->middleware('throttle:30,1')->name('api.user.article.reading-progress');
        Route::get('/subscription/upgrades', [\App\Http\Controllers\SubscriptionUpgradeController::class, 'options']);
        Route::get('/subscriptions/{subscription}/upgrade', [\App\Http\Controllers\SubscriptionUpgradeController::class, 'show']);
        Route::post('/subscriptions/{subscription}/upgrade/payment-intent', [\App\Http\Controllers\SubscriptionUpgradeController::class, 'start']);
        Route::post('/subscription-upgrades/{upgrade}/confirm', [\App\Http\Controllers\SubscriptionUpgradeController::class, 'confirm']);
        Route::post('/trial/{plan}/checkout', [\App\Http\Controllers\TrialBillingController::class, 'start']);
        Route::post('/trial/confirm', [\App\Http\Controllers\TrialBillingController::class, 'confirm']);
        Route::get('/trial', [\App\Http\Controllers\TrialBillingController::class, 'status']);
        Route::post('/trial/cancel', [\App\Http\Controllers\TrialBillingController::class, 'cancel']);
        Route::get('/payment-history', [\App\Http\Controllers\PaymentHistoryController::class, 'index'])->name('api.user.payment-history');
        Route::get('/magazine-purchases', [\App\Http\Controllers\MagazineController::class, 'purchases']);
        Route::get('/magazines', [\App\Http\Controllers\MagazineController::class, 'owned']);
        Route::get('/magazines/payment/success', [\App\Http\Controllers\MagazineController::class, 'success']);
        Route::get('/magazines/{magazineIssue}/access', [\App\Http\Controllers\MagazineController::class, 'access']);
        Route::post('/magazines/{magazineIssue}/checkout', [UserController::class, 'createMagazinePaymentIntent']);
        Route::post('/magazines/{magazineIssue}/payment-intent', [UserController::class, 'createMagazinePaymentIntent']);
        Route::post('/magazines/confirm-payment', [UserController::class, 'confirmMagazinePayment']);
        Route::get('/magazines/bulk-access', [\App\Http\Controllers\MagazineController::class, 'bulkAccess'] );
        Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
        Route::get('/dashboard', [UserController::class, 'dashboard'])->name('api.user.dashboard');
        Route::get('/subscription/status', [UserController::class, 'subscriptionStatus'])->name('api.user.subscription.status');
        Route::post('/subscribe/{plan}', [\App\Http\Controllers\MagazineRecurringController::class, 'start'])->name('api.user.subscribe');
        Route::post('/subscription/payment-intent/{plan}', [\App\Http\Controllers\MagazineRecurringController::class, 'start'])->name('api.user.subscription.payment-intent');
        Route::post('/subscription/recurring/confirm', [\App\Http\Controllers\MagazineRecurringController::class, 'success'])->name('api.user.subscription.recurring.confirm');
        Route::post('/subscription/recurring/{enrollment}/cancel', [\App\Http\Controllers\MagazineRecurringController::class, 'cancel'])->name('api.user.subscription.recurring.cancel');
        Route::post('/founders-circle/checkout', [\App\Http\Controllers\FoundersCircleController::class, 'start'])->name('api.user.founders.checkout');
        Route::post('/founders-circle/confirm', [\App\Http\Controllers\FoundersCircleController::class, 'success'])->name('api.user.founders.confirm');
        Route::post('/founders-circle/{enrollment}/cancel', [\App\Http\Controllers\FoundersCircleController::class, 'cancel'])->name('api.user.founders.cancel');
        Route::post('/membership/{enrollment}/trial-upgrade/magazine', [\App\Http\Controllers\RecurringTrialUpgradeController::class, 'store']);
        Route::post('/membership/{enrollment}/trial-upgrade/founders', [\App\Http\Controllers\FoundersTrialChangeController::class, 'store']);
        Route::post('/membership/trial-upgrades/confirm', [\App\Http\Controllers\PaidTrialUpgradeController::class, 'success']);
        Route::post('/membership/trial-upgrades/{change}/resume', [\App\Http\Controllers\PaidTrialUpgradeController::class, 'resume']);
        Route::post('/membership/trial-upgrades/{change}/cancel', [\App\Http\Controllers\PaidTrialUpgradeController::class, 'abandon']);
        Route::post('/membership/{enrollment}/prepaid/magazine', [\App\Http\Controllers\PrepaidMagazineChangeController::class, 'start']);
        Route::post('/membership/{enrollment}/prepaid/founders', [\App\Http\Controllers\PrepaidFoundersChangeController::class, 'start']);
        Route::post('/membership/prepaid/magazine/confirm', [\App\Http\Controllers\PrepaidMagazineChangeController::class, 'success']);
        Route::post('/membership/prepaid/founders/confirm', [\App\Http\Controllers\PrepaidFoundersChangeController::class, 'success']);
        Route::post('/membership/prepaid/magazine/{change}/cancel', [\App\Http\Controllers\PrepaidMagazineChangeController::class, 'cancelPending']);
        Route::post('/membership/prepaid/founders/{change}/cancel', [\App\Http\Controllers\PrepaidFoundersChangeController::class, 'cancelPending']);
        Route::post('/membership/{enrollment}/annual-upgrade', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'prepare']);
        Route::get('/membership/annual-upgrade/{upgrade}', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'review']);
        Route::post('/membership/annual-upgrade/{upgrade}/checkout', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'checkout']);
        Route::post('/membership/annual-upgrade/{upgrade}/cancel', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'cancelPending']);
        Route::post('/membership/annual-upgrade/confirm', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'success']);
        Route::post('/subscription/confirm-payment', [UserController::class, 'confirmSubscriptionPayment'])->name('api.user.subscription.confirm-payment');
        Route::post('/payment-methods/setup-intent', [UserController::class, 'createPaymentMethodSetupIntent'])->name('api.user.payment-methods.setup-intent');
        Route::get('/payment-methods', [UserController::class, 'paymentMethods'])->name('api.user.payment-methods.index');
        Route::post('/payment-methods/{paymentMethod}/default', [UserController::class, 'setDefaultPaymentMethod'])->name('api.user.payment-methods.default');
        Route::delete('/payment-methods/{paymentMethod}', [UserController::class, 'deletePaymentMethod'])->name('api.user.payment-methods.destroy');
        Route::post('/articles/{article}/purchase', [UserController::class, 'purchaseArticle'])->name('api.user.articles.purchase');
        Route::get('/articles/{article}', [UserController::class, 'article'])->name('api.user.articles.show');
        Route::get('/articles/{article}/buy-options', [ArticleController::class, 'buyOptions'])->name('api.user.articles.buy-options');
        Route::get('/magazines/{magazine_issue}/reader', [UserController::class, 'magazineReader'])->name('api.user.magazines.reader');
       Route::post(
            '/trial/{planId}/payment-sheet',
            [TrialPaymentSheetController::class, 'create']
        );

        Route::post(
            '/trial/confirm-payment',
            [TrialPaymentSheetController::class, 'confirm']
        );
        });

    // Banner API Routes
    Route::get('/ad-banners', [\App\Http\Controllers\Api\AdBannerController::class, 'index'])->name('api.ad-banners.index');
    Route::prefix('banners')->group(function () {
        Route::get('/', [BannerController::class, 'index'])->name('api.banners.index');
        Route::get('/active', [BannerController::class, 'active'])->name('api.banners.active');
        Route::get('/{banner}', [BannerController::class, 'show'])->name('api.banners.show');
    });

    // Category API Routes
    Route::prefix('categories')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])->name('api.categories.index');
        Route::get('/all', [CategoryController::class, 'all'])->name('api.categories.all');
        Route::get('/{category}', [CategoryController::class, 'show'])->name('api.categories.show');
        });

    // Apparel Store API Routes
    Route::prefix('apparel')->group(function () {
        Route::get('/banners', [\App\Http\Controllers\Api\ApparelBannerController::class, 'index'])->name('api.apparel.banners.index');
        Route::get('/categories', [ApparelCategoryController::class, 'index'])->name('api.apparel.categories.index');
        Route::get('/products', [ApparelProductController::class, 'index'])->name('api.apparel.products.index');
        Route::get('/products/search', [ApparelProductController::class, 'index']);
        Route::get('/products/{product:id}/size-guide', [ApparelProductController::class, 'sizeGuide'])->whereNumber('product')->name('api.apparel.products.size-guide');
        Route::get('/products/{product}', [ApparelProductController::class, 'show'])->middleware('api.token:optional');
        Route::get('/categories/{category}/products', [ApparelProductController::class, 'byCategory']);
        Route::post('/payments/webhook', [\App\Http\Controllers\Api\ApparelOrderController::class, 'webhook']);
        Route::middleware('api.token')->group(function () {
            Route::match(['get', 'delete'], '/cart', [\App\Http\Controllers\Api\ApparelCartController::class, 'handle']);
            Route::post('/cart/items', [\App\Http\Controllers\Api\ApparelCartController::class, 'handle']);
            Route::match(['patch', 'delete'], '/cart/items/{item}', [\App\Http\Controllers\Api\ApparelCartController::class, 'handle']);
            Route::get('/orders', [\App\Http\Controllers\Api\ApparelOrderController::class, 'index']);
            Route::post('/orders', [\App\Http\Controllers\Api\ApparelOrderController::class, 'store']);
            Route::get('/orders/{order}', [\App\Http\Controllers\Api\ApparelOrderController::class, 'show']);
            Route::post('/orders/{order}/cancel', [\App\Http\Controllers\Api\ApparelOrderController::class, 'cancel']);
            Route::post('/orders/{order}/payment-intent', [\App\Http\Controllers\Api\ApparelOrderController::class, 'paymentIntent']);
            Route::post('/orders/{order}/confirm-payment', [\App\Http\Controllers\Api\ApparelOrderController::class, 'confirmPayment']);
        });
    });

    // Event API Routes - Public endpoints
    Route::prefix('events')->group(function () {
        Route::get('/', [EventController::class, 'index'])->name('api.events.index');
        Route::get('/search', [EventController::class, 'search'])->name('api.events.search');
        Route::get('/upcoming', [EventController::class, 'upcoming'])->name('api.events.upcoming');
        Route::get('/stats', [EventController::class, 'stats'])->name('api.events.stats');
        Route::get('/{event}', [EventController::class, 'show'])->name('api.events.show');
    });

    // Article API Routes
    Route::middleware('api.token:optional')->prefix('articles')->group(function () {
        Route::get('/', [ArticleController::class, 'index'])->name('api.articles.index');
        Route::get('/latest', [ArticleController::class, 'latest'])->name('api.articles.latest');
        Route::get('/featured', [ArticleController::class, 'featured'])->name('api.articles.featured');
        Route::get('/free', [ArticleController::class, 'free'])->name('api.articles.free');
        Route::get('/paid', [ArticleController::class, 'paid'])->name('api.articles.paid');
        Route::get('/search', [ArticleController::class, 'search'])->name('api.articles.search');
        Route::get('/category/{categoryId}', [ArticleController::class, 'byCategory'])->name('api.articles.byCategory');
        Route::get('/pastMagazines', [ArticleController::class, 'past_magazines'])->name('api.articles.pastMagazines');
        Route::get('/stats', [ArticleController::class, 'stats'])->name('api.articles.stats');
        Route::get('/{article}/magazine', [ArticleController::class, 'magazine'])->name('api.articles.magazine');
        Route::get('/{article}', [ArticleController::class, 'show'])->name('api.articles.show');
    });

    // Magazine Issues API Routes
    Route::prefix('magazines')->group(function () {
        Route::get('/', [MagazineIssueController::class, 'index'])->name('api.magazines.index');
        Route::get('/homepage', [MagazineIssueController::class, 'homepage'])->middleware('api.token:optional')->name('api.magazines.homepage');
        Route::get('/latest', [MagazineIssueController::class, 'latest'])->name('api.magazines.latest');
        Route::get('/search', [MagazineIssueController::class, 'search'])->name('api.magazines.search');
        Route::get('/stats', [MagazineIssueController::class, 'stats'])->name('api.magazines.stats');
        Route::get('/{magazine_issue}', [MagazineIssueController::class, 'show'])->name('api.magazines.show');
    });

     
});
