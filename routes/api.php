<?php

use App\Http\Controllers\Account\AccountEmailController;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\DataDeletionController;
use App\Http\Controllers\Account\ExportController;
use App\Http\Controllers\Account\FavoritesController;
use App\Http\Controllers\Account\PasswordController;
use App\Http\Controllers\Account\PreferencesController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SavedCartController;
use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Cart\CartPreviewController;
use App\Http\Controllers\Catalog\CategoriesListController;
use App\Http\Controllers\Catalog\CategoryProductsController;
use App\Http\Controllers\Catalog\CollectionProductsController;
use App\Http\Controllers\Catalog\CollectionsListController;
use App\Http\Controllers\Catalog\FitController;
use App\Http\Controllers\Catalog\HomeController;
use App\Http\Controllers\Catalog\NavigationController;
use App\Http\Controllers\Catalog\PageController;
use App\Http\Controllers\Catalog\ProductListController;
use App\Http\Controllers\Catalog\ProductShowController;
use App\Http\Controllers\Catalog\ProductSuggestController;
use App\Http\Controllers\Checkout\CheckoutProfileController;
use App\Http\Controllers\Checkout\EmailHasAccountController;
use App\Http\Controllers\Marketing\CampaignController;
use App\Http\Controllers\Marketing\ContactController;
use App\Http\Controllers\Marketing\NewsletterController;
use App\Http\Controllers\Order\OrderCancelController;
use App\Http\Controllers\Order\OrderReceiptController;
use App\Http\Controllers\Order\PaymentSimulationController;
use App\Http\Controllers\Order\PlaceOrderController;
use App\Http\Controllers\Shipping\QuoteController;
use App\Http\Controllers\ZipCode\ZipCodeController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => ['status' => 'ok']);

// ---- Catalog — public ----
Route::get('/home', HomeController::class);
Route::get('/navigation', NavigationController::class);

Route::get('/products/suggest', ProductSuggestController::class);
Route::get('/products/{slug}', ProductShowController::class)->where('slug', '[a-z0-9-]+');
Route::get('/products', ProductListController::class);

Route::get('/categories/{slug}/products', CategoryProductsController::class)->where('slug', '[a-z0-9-]+');
Route::get('/collections/{slug}/products', CollectionProductsController::class)->where('slug', '[a-z0-9-]+');
Route::get('/categories', CategoriesListController::class);
Route::get('/collections', CollectionsListController::class);

Route::get('/pages/{slug}', PageController::class)->where('slug', '[a-z0-9-]+');

Route::post('/products/{slug}/fit', FitController::class)->where('slug', '[a-z0-9-]+');

// ---- Campaigns & Marketing — public ----
Route::get('/campaigns/live', [CampaignController::class, 'live']);
Route::post('/campaigns/{id}/events', [CampaignController::class, 'trackEvent']);
Route::post('/newsletter', NewsletterController::class);
Route::post('/contact', ContactController::class);

// ---- Shipping & ZIP — public ----
Route::post('/shipping/quote', QuoteController::class);
Route::get('/zip-codes/{cep}', ZipCodeController::class);

// Auth — public
Route::prefix('auth')->group(function (): void {
    Route::post('/register', RegisterController::class)->middleware('throttle:10,1');
    Route::post('/login', LoginController::class)->middleware('throttle:10,1');
    Route::post('/forgot-password', ForgotPasswordController::class)->middleware('throttle:5,1');
    Route::post('/reset-password', ResetPasswordController::class)->middleware('throttle:5,1');
});

Route::prefix('admin/auth')->group(function (): void {
    Route::post('/login', AdminLoginController::class)->middleware('throttle:10,1');
});

// Cart & Orders — public (guest checkout allowed)
Route::post('/cart/preview', CartPreviewController::class);
Route::post('/orders', PlaceOrderController::class)->middleware('throttle:10,1');
Route::get('/orders/{id}/receipt', OrderReceiptController::class);
Route::post('/orders/{id}/cancel', OrderCancelController::class);
Route::post('/orders/{id}/payment-simulation', PaymentSimulationController::class);

// Checkout — public
Route::get('/checkout/email-has-account', EmailHasAccountController::class);

// Auth — authenticated
Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/auth/logout', LogoutController::class);
    Route::get('/auth/me', MeController::class);

    // Account
    Route::prefix('account')->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::patch('/profile', [ProfileController::class, 'update']);

        Route::put('/password', PasswordController::class);
        Route::patch('/preferences', PreferencesController::class);

        Route::get('/export', ExportController::class);
        Route::post('/data-deletion', [DataDeletionController::class, 'store']);
        Route::delete('/data-deletion', [DataDeletionController::class, 'destroy']);

        // Addresses
        Route::get('/addresses', [AddressController::class, 'index']);
        Route::post('/addresses', [AddressController::class, 'store']);
        Route::put('/addresses/{id}', [AddressController::class, 'update']);
        Route::put('/addresses/{id}/default', [AddressController::class, 'setDefault']);
        Route::delete('/addresses/{id}', [AddressController::class, 'destroy']);

        // Favorites
        Route::get('/favorites', [FavoritesController::class, 'show']);
        Route::put('/favorites', [FavoritesController::class, 'update']);
        Route::post('/favorites/merge', [FavoritesController::class, 'merge']);

        // Saved cart
        Route::get('/cart', [SavedCartController::class, 'show']);
        Route::put('/cart', [SavedCartController::class, 'update']);
        Route::post('/cart/merge', [SavedCartController::class, 'merge']);

        // Emails (preview only)
        Route::get('/emails', [AccountEmailController::class, 'index']);
        Route::patch('/emails/{id}/read', [AccountEmailController::class, 'markRead']);
    });

    // Checkout
    Route::get('/checkout/profile', CheckoutProfileController::class);
});
