<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

// Admin Controllers
use App\Http\Controllers\Admin\PermissionsController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\MagazineIssueController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\UserDashboardController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\ApparelCategoryController;
use App\Http\Controllers\Admin\ApparelProductController;
use App\Http\Controllers\Auth\LoginController;

Route::redirect('/', '/home');

Route::get('/admin/login', [LoginController::class, 'showAdminLoginForm'])
    ->middleware('guest')
    ->name('admin.login');


// Admin Routes
Route::group([
    'prefix' => 'admin',
    'as' => 'admin.',
    'middleware' => ['auth', 'auth.gates']  // Add 'web' and your custom middleware alias here
], function () {
    Route::redirect('/', '/admin/report')->name('home');

    Route::get('clear-view-cache', function () {
        abort_unless(auth()->user()->is_admin, 403);
        $status = \Illuminate\Support\Facades\Artisan::call('optimize:clear');
        abort_if($status !== 0, 500, 'Unable to clear Laravel caches.');
        return response('Laravel application, configuration, route, and view caches cleared successfully.');
    })->name('view-cache.clear');

    // Permissions
    Route::delete('permissions/destroy', [PermissionsController::class, 'massDestroy'])->name('permissions.massDestroy');
    Route::resource('permissions', PermissionsController::class);

    //Dashboard
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

        //Category
    Route::resource('categories', CategoryController::class);
     Route::post(
        'articles/upload-image',
        [ArticleController::class, 'uploadImage']
    )->name('article.image.upload');

    Route::resource('articles', ArticleController::class);
    Route::delete('gallery/{id}', [ArticleController::class, 'deleteGallery'])
    ->name('gallery.delete');

    Route::resource(  'magazine-issues', MagazineIssueController::class);
    Route::resource('ad-banners', \App\Http\Controllers\Admin\AdBannerController::class)->except('show');
   
    // Roles
    Route::delete('roles/destroy', [RolesController::class, 'massDestroy'])->name('roles.massDestroy');
    Route::resource('roles', RolesController::class);

    // Users
    Route::delete('users/destroy', [UsersController::class, 'massDestroy'])->name('users.massDestroy');
    Route::resource('users', UsersController::class);
    // Block a user
    Route::put('users/{user}/block', [UsersController::class, 'block'])->name('users.block');

    // Unblock a user
    Route::put('users/{user}/unblock', [UsersController::class, 'unblock'])->name('users.unblock');

     Route::resource('plans', PlanController::class);
     Route::get('founders-circle', [\App\Http\Controllers\Admin\FoundersCircleSettingController::class, 'edit'])->name('founders-circle.edit');
     Route::put('founders-circle', [\App\Http\Controllers\Admin\FoundersCircleSettingController::class, 'update'])->name('founders-circle.update');
     Route::get('plans/status/{id}', 
        [\App\Http\Controllers\Admin\PlanController::class, 'changeStatus']
    )->name('plans.status');

    Route::get('subscriptions',
    [\App\Http\Controllers\Admin\SubscriptionController::class, 'index']
    )->name('subscriptions.index');
    Route::patch('subscriptions/{subscription}/acknowledge-print', [\App\Http\Controllers\Admin\SubscriptionController::class, 'acknowledgePrint'])->name('subscriptions.acknowledge-print');
    Route::get('magazine-purchases', [\App\Http\Controllers\Admin\MagazinePurchaseController::class, 'index'])->name('magazine-purchases.index');
    Route::patch('magazine-purchases/{purchase}/acknowledge', [\App\Http\Controllers\Admin\MagazinePurchaseController::class, 'acknowledge'])->name('magazine-purchases.acknowledge');

    Route::resource('events', EventController::class);

    // Apparel Store
    Route::get('apparel-orders', [\App\Http\Controllers\Admin\ApparelOrderController::class, 'index'])->name('apparel-orders.index');
    Route::get('apparel-orders/{order}', [\App\Http\Controllers\Admin\ApparelOrderController::class, 'show'])->name('apparel-orders.show');
    Route::patch('apparel-orders/{order}', [\App\Http\Controllers\Admin\ApparelOrderController::class, 'update'])->name('apparel-orders.update');
    Route::resource('apparel-categories', ApparelCategoryController::class)->except(['show']);
    Route::resource('apparel-banners', \App\Http\Controllers\Admin\ApparelBannerController::class)->except('show');
    Route::resource('apparel-products', ApparelProductController::class)->except(['show']);

    // Banners
    Route::get('banners', [BannerController::class, 'index'])->name('banners.index');
    Route::get('banners/create', [BannerController::class, 'create'])->name('banners.create');
    Route::post('banners/store', [BannerController::class, 'store'])->name('banners.store');
    Route::post('banners/status-change/{id}', [BannerController::class, 'statusChange'])->name('banners.status.change');
    Route::get('banners/edit/{id}', [BannerController::class, 'edit'])->name('banners.edit');
    Route::post('banners/update/{id}', [BannerController::class, 'update'])->name('banners.update');
    Route::delete('banners/destroy/{id}', [BannerController::class, 'destroy'])->name('banners.destroy');

});

// Profile / Change Password Routes
Route::group([
    'prefix' => 'profile',
    'as' => 'profile.',
    'middleware' => ['web', 'auth', 'auth.gates']  // Same here for profile routes
], function () {
    if (file_exists(app_path('Http/Controllers/Auth/ChangePasswordController.php'))) {
        Route::get('password', [ChangePasswordController::class, 'edit'])->name('password.edit');
        Route::post('password', [ChangePasswordController::class, 'update'])->name('password.update');
    }
});

Auth::routes();

//Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])
    ->name('dashboard');
// Home
Route::get('/', [FrontendController::class, 'home'])->name('home');
Route::get('/search/articles', [FrontendController::class, 'searchArticles'])->name('frontend.article-search');

Route::middleware('auth')->prefix('user')->name('user.')->group(function () {
    Route::get('/profile', [\App\Http\Controllers\UserProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [\App\Http\Controllers\UserProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [\App\Http\Controllers\UserProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::get('/subscriptions/{subscription}/upgrade', [\App\Http\Controllers\SubscriptionUpgradeController::class, 'show'])->name('upgrades.show');
    Route::post('/subscriptions/{subscription}/upgrade/checkout', [\App\Http\Controllers\SubscriptionUpgradeController::class, 'start'])->name('upgrades.checkout');
    Route::get('/subscription-upgrades/{upgrade}/success', [\App\Http\Controllers\SubscriptionUpgradeController::class, 'confirm'])->name('upgrades.success');
    Route::get('/packages/{plan}/select', function (\App\Models\Plan $plan, \Illuminate\Http\Request $request) {
        $type = in_array($request->query('type'), ['digital', 'both'], true) ? $request->query('type') : 'digital';
        return redirect()->to(route('user.subscriptions', ['type' => $type]).'#package-'.$plan->id.'-'.$type);
    })->name('package.select');
    Route::post('/trial/{plan}/checkout', [\App\Http\Controllers\TrialBillingController::class, 'start'])->name('trial.checkout');
    Route::get('/trial/success', [\App\Http\Controllers\TrialBillingController::class, 'confirm'])->name('trial.success');
    Route::post('/trial/cancel', [\App\Http\Controllers\TrialBillingController::class, 'cancel'])->name('trial.cancel');
    Route::post('/founders-circle/checkout', [\App\Http\Controllers\FoundersCircleController::class, 'start'])->name('founders.checkout');
    Route::post('/founders-circle/{enrollment}/trial-change', [\App\Http\Controllers\FoundersTrialChangeController::class, 'store'])->name('founders.trial-change');
    Route::get('/founders-circle/success', [\App\Http\Controllers\FoundersCircleController::class, 'success'])->name('founders.success');
    Route::post('/founders-circle/{enrollment}/prepaid', [\App\Http\Controllers\PrepaidFoundersChangeController::class, 'start'])->name('founders.prepaid.start');
    Route::get('/founders-circle/prepaid/success', [\App\Http\Controllers\PrepaidFoundersChangeController::class, 'success'])->name('founders.prepaid.success');
    Route::post('/founders-circle/prepaid/{change}/cancel', [\App\Http\Controllers\PrepaidFoundersChangeController::class, 'cancelPending'])->name('founders.prepaid.cancel');
    Route::post('/magazine-subscription/{enrollment}/prepaid', [\App\Http\Controllers\PrepaidMagazineChangeController::class, 'start'])->name('magazine.prepaid.start');
    Route::get('/magazine-subscription/prepaid/success', [\App\Http\Controllers\PrepaidMagazineChangeController::class, 'success'])->name('magazine.prepaid.success');
    Route::post('/magazine-subscription/prepaid/{change}/cancel', [\App\Http\Controllers\PrepaidMagazineChangeController::class, 'cancelPending'])->name('magazine.prepaid.cancel');
    Route::post('/magazine-subscription/{enrollment}/annual-upgrade', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'prepare'])->name('magazine.annual-upgrade.prepare');
    Route::post('/magazine-subscription/annual-upgrade/{upgrade}/checkout', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'checkout'])->name('magazine.annual-upgrade.checkout');
    Route::get('/magazine-subscription/annual-upgrade/{upgrade}/review', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'review'])->name('magazine.annual-upgrade.review');
    Route::post('/magazine-subscription/annual-upgrade/{upgrade}/cancel', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'cancelPending'])->name('magazine.annual-upgrade.cancel');
    Route::get('/magazine-subscription/annual-upgrade/success', [\App\Http\Controllers\AnnualMagazineUpgradeController::class, 'success'])->name('magazine.annual-upgrade.success');
    Route::post('/founders-circle/{enrollment}/cancel', [\App\Http\Controllers\FoundersCircleController::class, 'cancel'])->name('founders.cancel');
    Route::post('/membership/founders-upgrade', [\App\Http\Controllers\ScheduledFoundersUpgradeController::class, 'store'])->name('membership.founders-upgrade');
    Route::post('/membership/founders-upgrade/{change}/cancel', [\App\Http\Controllers\ScheduledFoundersUpgradeController::class, 'cancel'])->name('membership.founders-upgrade.cancel');
    Route::get('/payment-history', [\App\Http\Controllers\PaymentHistoryController::class, 'index'])->name('payment-history');
    Route::get('/payment-history/{type}/{id}/receipt', [\App\Http\Controllers\PaymentHistoryController::class, 'receipt'])->whereNumber('id')->name('payment-history.receipt');
    Route::get('/dashboard', [UserDashboardController::class, 'index'])->name('dashboard');
    Route::post('/subscribe/{plan}', [\App\Http\Controllers\MagazineRecurringController::class, 'start'])->name('subscribe');
    Route::get('/subscribe/stripe/success', [\App\Http\Controllers\MagazineRecurringController::class, 'success'])->name('subscribe.success');
    Route::get('/subscribe/stripe/cancel', [UserDashboardController::class, 'stripeCancel'])->name('subscribe.cancel');
    Route::post('/magazine-subscription/{enrollment}/cancel', [\App\Http\Controllers\MagazineRecurringController::class, 'cancel'])->name('magazine-subscription.cancel');
    Route::post('/magazine-subscription/{enrollment}/trial-upgrade', [\App\Http\Controllers\RecurringTrialUpgradeController::class, 'store'])->name('recurring-upgrade.trial');
    Route::post('/trial-upgrades/{change}/resume', [\App\Http\Controllers\PaidTrialUpgradeController::class, 'resume'])->name('paid-trial.resume');
    Route::post('/trial-upgrades/{change}/abandon', [\App\Http\Controllers\PaidTrialUpgradeController::class, 'abandon'])->name('paid-trial.abandon');
    Route::get('/trial-upgrades/checkout/success', [\App\Http\Controllers\PaidTrialUpgradeController::class, 'success'])->name('paid-trial.success');
    Route::get('/trial-upgrades/checkout/cancel', [\App\Http\Controllers\PaidTrialUpgradeController::class, 'canceled'])->name('paid-trial.cancel');
    Route::post('/article/{article}/purchase', [UserDashboardController::class, 'purchaseArticle'])->name('article.purchase');
    Route::get('/article/{article}', [UserDashboardController::class, 'article'])->name('article');
    Route::post('/article/{article}/reading-progress', [\App\Http\Controllers\ReadingHistoryController::class, 'updateArticle'])->middleware('throttle:30,1')->name('article.reading-progress');
    Route::get('/magazine/{magazineIssue}/reader', [UserDashboardController::class, 'magazineReader'])->name('magazine.reader');
});

Route::post('/trial/{plan}/register', function (\Illuminate\Http\Request $request, \App\Models\Plan $plan) {
    $request->validate(['accept_trial_billing' => 'required|accepted']);
    $annual = \App\Models\Plan::find($plan->trial_conversion_plan_id);
    abort_unless($plan->isTrial() && $plan->status && $annual && $annual->status && (float) $annual->digital_price > 0, 422);
    $request->session()->put('trial_billing_consent', [
        'trial_plan_id' => $plan->id, 'annual_plan_id' => $annual->id,
        'amount' => (string) $annual->digital_price, 'currency' => strtolower(config('services.stripe.currency', 'usd')),
        'trial_days' => $plan->trialDays(), 'accepted_at' => now()->toIso8601String(),
    ]);
    $request->session()->put('url.intended', route('user.subscriptions').'#package-'.$plan->id);
    return redirect()->route('register');
})->middleware('guest')->name('trial.register');
Route::get('/user/subscriptions', [UserDashboardController::class, 'subscriptions'])->name('user.subscriptions');
Route::post('/stripe/subscriptions/webhook', [\App\Http\Controllers\TrialBillingController::class, 'webhook'])->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);

// Category by slug or ID
Route::prefix('apparel')->name('apparel.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ApparelStoreController::class, 'index'])->name('index');
    Route::get('/category/{category}', [\App\Http\Controllers\ApparelStoreController::class, 'index'])->name('category');
    Route::get('/product/{product}', [\App\Http\Controllers\ApparelStoreController::class, 'show'])->name('product');
    Route::post('/product/{product}/cart', [\App\Http\Controllers\ApparelStoreController::class, 'addToCart'])->name('cart.add');
    Route::get('/cart', [\App\Http\Controllers\ApparelStoreController::class, 'cart'])->name('cart');
    Route::delete('/cart', [\App\Http\Controllers\ApparelStoreController::class, 'clearCart'])->name('cart.clear');
    Route::patch('/cart/{key}', [\App\Http\Controllers\ApparelStoreController::class, 'updateCart'])->name('cart.update');
    Route::get('/checkout', [\App\Http\Controllers\ApparelOrderController::class, 'checkout'])->name('checkout');
    Route::post('/checkout/account', [\App\Http\Controllers\ApparelOrderController::class, 'account'])->middleware('throttle:6,1')->name('checkout.account');
    Route::middleware('auth')->group(function () {
        Route::post('/checkout', [\App\Http\Controllers\ApparelOrderController::class, 'store'])->name('checkout.store');
        Route::get('/orders', [\App\Http\Controllers\ApparelOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [\App\Http\Controllers\ApparelOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/checkout', [\App\Http\Controllers\ApparelOrderController::class, 'checkoutPayment'])->name('orders.checkout');
        Route::get('/orders/{order}/checkout-return', [\App\Http\Controllers\ApparelOrderController::class, 'checkoutReturn'])->name('orders.checkout-return');
        Route::post('/orders/{order}/payment-intent', [\App\Http\Controllers\ApparelOrderController::class, 'paymentIntent'])->name('orders.payment-intent');
        Route::post('/orders/{order}/confirm-payment', [\App\Http\Controllers\ApparelOrderController::class, 'confirmPayment'])->name('orders.confirm-payment');
        Route::get('/orders/{order}/payment-return', [\App\Http\Controllers\ApparelOrderController::class, 'paymentReturn'])->name('orders.payment-return');
        Route::post('/orders/{order}/cancel', [\App\Http\Controllers\ApparelOrderController::class, 'cancel'])->name('orders.cancel');
    });
    Route::delete('/cart/{key}', [\App\Http\Controllers\ApparelStoreController::class, 'removeFromCart'])->name('cart.remove');
});

Route::get('/category/{category}', [FrontendController::class, 'category'])
    ->name('frontend.category');

// Article by slug or ID
Route::get('/article/{article}', [FrontendController::class, 'article'])
    ->name('frontend.article');

// Event by ID
Route::get('/event/{id}', [FrontendController::class, 'event'])
    ->name('frontend.event');

Route::get('/magazine/{magazineIssue}', [\App\Http\Controllers\MagazineController::class, 'show'])->name('frontend.magazine');
Route::middleware('auth')->group(function () {
    Route::get('/user/magazines/payment/success', [\App\Http\Controllers\MagazineController::class, 'success'])->name('user.magazine.success');
    Route::get('/user/magazine/{magazineIssue}/buy', [\App\Http\Controllers\MagazineController::class, 'buy'])->name('user.magazine.buy');
    Route::post('/user/magazine/{magazineIssue}/checkout', [\App\Http\Controllers\MagazineController::class, 'checkout'])->name('user.magazine.checkout');
});

Route::get('/user/article/{article}/buy-magazine', [\App\Http\Controllers\MagazineController::class, 'buyArticle'])->name('user.article.magazine.buy');

Route::post('/stripe/magazines/webhook', [\App\Http\Controllers\MagazineController::class, 'webhook'])->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])->name('magazine.webhook');
