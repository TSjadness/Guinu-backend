<?php

use App\Http\Controllers\Account\AccountEmailController;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\DataDeletionController;
use App\Http\Controllers\Account\ExportController;
use App\Http\Controllers\Account\FavoritesController;
use App\Http\Controllers\Account\OrdersController;
use App\Http\Controllers\Account\PasswordController;
use App\Http\Controllers\Account\PreferencesController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\ReturnsController;
use App\Http\Controllers\Account\ReviewsController;
use App\Http\Controllers\Account\SavedCartController;
use App\Http\Controllers\Admin\AdminMeController;
use App\Http\Controllers\Admin\AdminReturnController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\CampaignController as AdminCampaignController;
use App\Http\Controllers\Admin\CatalogOptionsController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerAdminController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeliveryController;
use App\Http\Controllers\Admin\EmailAdminController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\GiftRuleController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\NavCountsController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\PolicyController;
use App\Http\Controllers\Admin\PrivacyAdminController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\RecurringCustomerController;
use App\Http\Controllers\Admin\ReviewAdminController;
use App\Http\Controllers\Admin\ShipmentController;
use App\Http\Controllers\Admin\ShippingSettingsController;
use App\Http\Controllers\Admin\SizeTableController;
use App\Http\Controllers\Admin\StoreDestinationController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UploadController;
use App\Http\Controllers\Auth\AdminForgotPasswordController;
use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\AdminResetPasswordController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Cart\CartPreviewController;
use App\Http\Controllers\Catalog\CatalogSnapshotController;
use App\Http\Controllers\Catalog\CategoriesListController;
use App\Http\Controllers\Catalog\CategoryProductsController;
use App\Http\Controllers\Catalog\CollectionProductsController;
use App\Http\Controllers\Catalog\CollectionsListController;
use App\Http\Controllers\Catalog\CouponLookupController;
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
use App\Http\Controllers\Payment\MercadoPagoWebhookController;
use App\Http\Controllers\Shipping\QuoteController;
use App\Http\Controllers\Shipping\ShippingWebhookController;
use App\Http\Controllers\ZipCode\ZipCodeController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => ['status' => 'ok']);

// ---- Catalog — public ----
Route::middleware('throttle:120,1')->group(function (): void {
    Route::get('/home', HomeController::class);
    Route::get('/navigation', NavigationController::class);

    // Snapshot completo do catálogo (consumido pelo frontend no provedor "api").
    Route::get('/catalog/snapshot', CatalogSnapshotController::class);

    Route::get('/products/suggest', ProductSuggestController::class);
    Route::get('/products/{slug}', ProductShowController::class)->where('slug', '[a-z0-9-]+');
    Route::get('/products', ProductListController::class);

    Route::get('/categories/{slug}/products', CategoryProductsController::class)->where('slug', '[a-z0-9-]+');
    Route::get('/collections/{slug}/products', CollectionProductsController::class)->where('slug', '[a-z0-9-]+');
    Route::get('/categories', CategoriesListController::class);
    Route::get('/collections', CollectionsListController::class);

    Route::get('/pages/{slug}', PageController::class)->where('slug', '[a-z0-9-]+');
});

Route::post('/products/{slug}/fit', FitController::class)
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:30,1');

// ---- Campaigns & Marketing — public ----
Route::get('/campaigns/live', [CampaignController::class, 'live'])->middleware('throttle:60,1');
Route::post('/campaigns/{id}/events', [CampaignController::class, 'trackEvent'])->middleware('throttle:60,1');
Route::post('/newsletter', NewsletterController::class)->middleware('throttle:5,1');
Route::post('/contact', ContactController::class)->middleware('throttle:3,1');

// ---- Shipping & ZIP — public ----
Route::post('/shipping/quote', QuoteController::class)->middleware('throttle:30,1');
Route::get('/zip-codes/{cep}', ZipCodeController::class)->middleware('throttle:60,1');

// Webhooks das transportadoras (autenticados por assinatura HMAC no corpo, não por token).
// Rota genérica por transportadora + alias legado da SuperFrete.
Route::post('/webhooks/shipping/{carrier}', ShippingWebhookController::class)->middleware('throttle:120,1');
Route::post('/webhooks/superfrete', ShippingWebhookController::class)->middleware('throttle:120,1');

// Webhook de pagamento do Mercado Pago (fechado por assinatura HMAC no header).
Route::match(['get', 'post'], '/webhooks/mercadopago', MercadoPagoWebhookController::class)->middleware('throttle:120,1');

// Consulta pública de cupom por código (sacola aplica o desconto localmente).
Route::get('/coupons/{code}', CouponLookupController::class)->middleware('throttle:60,1');

// Auth — public
Route::prefix('auth')->group(function (): void {
    Route::post('/register', RegisterController::class)->middleware('throttle:10,1');
    Route::post('/login', LoginController::class)->middleware('throttle:10,1');
    Route::post('/forgot-password', ForgotPasswordController::class)->middleware('throttle:5,1');
    Route::post('/reset-password', ResetPasswordController::class)->middleware('throttle:5,1');
});

Route::prefix('admin/auth')->group(function (): void {
    Route::post('/login', AdminLoginController::class)->middleware('throttle:10,1');
    Route::post('/forgot-password', AdminForgotPasswordController::class)->middleware('throttle:5,1');
    Route::post('/reset-password', AdminResetPasswordController::class)->middleware('throttle:5,1');
});

// Cart & Orders — public (guest checkout allowed)
Route::post('/cart/preview', CartPreviewController::class)->middleware('throttle:30,1');
Route::post('/orders', PlaceOrderController::class)->middleware('throttle:10,1');
Route::get('/orders/{id}/receipt', OrderReceiptController::class)->middleware('throttle:30,1');
Route::post('/orders/{id}/cancel', OrderCancelController::class)->middleware('throttle:10,1');
Route::post('/orders/{id}/payment-simulation', PaymentSimulationController::class);

// Checkout — public
// Throttle agressivo: endpoint confirma se um e-mail tem conta (oráculo de
// enumeração por design). Mantido para UX do checkout, limitado para dificultar varredura.
Route::get('/checkout/email-has-account', EmailHasAccountController::class)->middleware('throttle:10,1');

// Auth — authenticated (throttle por usuário/IP além da autenticação)
Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function (): void {
    Route::post('/auth/logout', LogoutController::class);
    Route::get('/auth/me', MeController::class);

    // Account
    Route::prefix('account')->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::patch('/profile', [ProfileController::class, 'update']);

        Route::put('/password', PasswordController::class);
        Route::patch('/preferences', PreferencesController::class);

        Route::get('/export', ExportController::class)->middleware('throttle:10,1');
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

        // Orders
        Route::get('/orders', [OrdersController::class, 'index']);
        Route::get('/orders/{id}', [OrdersController::class, 'show']);

        // Returns
        Route::get('/returns', [ReturnsController::class, 'index']);
        Route::post('/returns', [ReturnsController::class, 'store']);
        Route::post('/returns/{id}/messages', [ReturnsController::class, 'addMessage']);

        // Reviews
        Route::get('/reviews', [ReviewsController::class, 'index']);
        Route::post('/reviews', [ReviewsController::class, 'store']);
    });

    // Checkout
    Route::get('/checkout/profile', CheckoutProfileController::class);
});

// Admin panel — requires auth + admin/staff role
Route::middleware(['auth:sanctum', 'admin.role', 'throttle:240,1'])->prefix('admin')->group(function (): void {
    // Nav counts (no specific permission)
    Route::get('/nav-counts', NavCountsController::class);

    // Dashboard
    Route::get('/dashboard', DashboardController::class);

    // Orders
    Route::get('/orders', [AdminOrderController::class, 'index']);
    Route::get('/orders/{id}', [AdminOrderController::class, 'show']);
    Route::post('/orders/{id}/notes', [AdminOrderController::class, 'addNote']);
    Route::post('/orders/{id}/status', [AdminOrderController::class, 'changeStatus']);
    Route::post('/orders/{id}/confirm-payment', [AdminOrderController::class, 'confirmPayment']);
    Route::get('/orders/{id}/invoice-draft', [InvoiceController::class, 'draft']);
    Route::post('/orders/{id}/invoice', [InvoiceController::class, 'issue']);

    // Deliveries & Shipments
    Route::get('/deliveries', [DeliveryController::class, 'index']);
    Route::post('/deliveries/ship', [DeliveryController::class, 'ship']);
    Route::post('/deliveries/ship-bulk', [DeliveryController::class, 'shipBulk']);
    Route::post('/deliveries/labels', [DeliveryController::class, 'labelsBulk']);
    Route::post('/shipments/{id}/advance', [ShipmentController::class, 'advance']);
    Route::post('/shipments/{id}/label', [ShipmentController::class, 'label']);
    Route::patch('/shipments/{id}', [ShipmentController::class, 'update']);

    // Returns
    Route::get('/returns', [AdminReturnController::class, 'index']);
    Route::get('/returns/{id}', [AdminReturnController::class, 'show']);
    Route::post('/returns/{id}/approve', [AdminReturnController::class, 'approve']);
    Route::post('/returns/{id}/reject', [AdminReturnController::class, 'reject']);
    Route::post('/returns/{id}/receive', [AdminReturnController::class, 'receive']);
    Route::post('/returns/{id}/complete', [AdminReturnController::class, 'complete']);
    Route::post('/returns/{id}/messages', [AdminReturnController::class, 'sendMessage']);
    Route::post('/returns/{id}/replacement', [AdminReturnController::class, 'createReplacement']);

    // Invoices
    Route::get('/invoices', [InvoiceController::class, 'index']);
    Route::get('/invoices/{id}', [InvoiceController::class, 'show']);
    Route::patch('/invoices/{id}', [InvoiceController::class, 'updateNotes']);
    Route::post('/invoices/{id}/cancel', [InvoiceController::class, 'cancel']);

    // Inventory
    Route::get('/inventory', [InventoryController::class, 'index']);
    Route::post('/inventory', [InventoryController::class, 'store']);
    Route::get('/inventory/{variantId}/movements', [InventoryController::class, 'movements']);
    Route::post('/inventory/adjust', [InventoryController::class, 'adjust']);
    Route::patch('/inventory/{variantId}', [InventoryController::class, 'update']);
    Route::delete('/inventory/{variantId}', [InventoryController::class, 'destroy']);

    // Finance
    Route::get('/finance', [FinanceController::class, 'index']);
    Route::get('/finance/export', [FinanceController::class, 'export']);
    Route::get('/expenses', [ExpenseController::class, 'index']);
    Route::post('/expenses', [ExpenseController::class, 'store']);
    Route::put('/expenses/{id}', [ExpenseController::class, 'update']);
    Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

    // --- Phase 7: Catalog & Content ---

    // Products
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/catalog/options', CatalogOptionsController::class);
    Route::get('/products/{id}', [ProductController::class, 'show']);
    Route::put('/products/{id}', [ProductController::class, 'update']);
    Route::patch('/products/{id}/status', [ProductController::class, 'setStatus']);
    Route::post('/products/{id}/duplicate', [ProductController::class, 'duplicate']);
    Route::delete('/products/{id}', [ProductController::class, 'destroy']);

    // Categories
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::get('/categories/{id}', [CategoryController::class, 'show']);
    Route::put('/categories/{id}', [CategoryController::class, 'update']);
    Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);
    Route::put('/categories/{id}/subcategories', [CategoryController::class, 'applySubcategories']);

    // Collections
    Route::get('/collections', [CollectionController::class, 'index']);
    Route::post('/collections', [CollectionController::class, 'store']);
    Route::get('/collections/product-options', [CollectionController::class, 'productOptions']);
    Route::get('/collections/{id}', [CollectionController::class, 'show']);
    Route::put('/collections/{id}', [CollectionController::class, 'update']);
    Route::delete('/collections/{id}', [CollectionController::class, 'destroy']);

    // Size Tables
    Route::get('/size-tables', [SizeTableController::class, 'index']);
    Route::post('/size-tables', [SizeTableController::class, 'store']);
    Route::get('/size-tables/{id}', [SizeTableController::class, 'show']);
    Route::put('/size-tables/{id}', [SizeTableController::class, 'update']);
    Route::patch('/size-tables/{id}/status', [SizeTableController::class, 'setStatus']);
    Route::post('/size-tables/{id}/duplicate', [SizeTableController::class, 'duplicate']);
    Route::delete('/size-tables/{id}', [SizeTableController::class, 'destroy']);

    // Coupons
    Route::get('/coupons/scope-options', [CouponController::class, 'scopeOptions']);
    Route::get('/coupons', [CouponController::class, 'index']);
    Route::post('/coupons', [CouponController::class, 'store']);
    Route::get('/coupons/{id}', [CouponController::class, 'show']);
    Route::put('/coupons/{id}', [CouponController::class, 'update']);
    Route::patch('/coupons/{id}/status', [CouponController::class, 'setStatus']);
    Route::delete('/coupons/{id}', [CouponController::class, 'destroy']);

    // Banners
    Route::get('/banners', [BannerController::class, 'index']);
    Route::post('/banners', [BannerController::class, 'store']);
    Route::get('/banners/{id}', [BannerController::class, 'show']);
    Route::put('/banners/{id}', [BannerController::class, 'update']);
    Route::patch('/banners/{id}/status', [BannerController::class, 'setStatus']);
    Route::post('/banners/{id}/move', [BannerController::class, 'move']);
    Route::delete('/banners/{id}', [BannerController::class, 'destroy']);

    // Campaigns
    Route::get('/campaigns/link-targets', [AdminCampaignController::class, 'linkTargets']);
    Route::get('/campaigns', [AdminCampaignController::class, 'index']);
    Route::post('/campaigns', [AdminCampaignController::class, 'store']);
    Route::get('/campaigns/{id}', [AdminCampaignController::class, 'show']);
    Route::put('/campaigns/{id}', [AdminCampaignController::class, 'update']);
    Route::patch('/campaigns/{id}/status', [AdminCampaignController::class, 'setStatus']);
    Route::post('/campaigns/{id}/duplicate', [AdminCampaignController::class, 'duplicate']);
    Route::delete('/campaigns/{id}', [AdminCampaignController::class, 'destroy']);

    // Content & Policies
    Route::get('/content', [ContentController::class, 'index']);
    Route::put('/content/pages/{slug}', [ContentController::class, 'updatePage'])->where('slug', '[a-z0-9-]+');
    Route::put('/content/announcements', [ContentController::class, 'updateAnnouncements']);
    Route::put('/content/benefits', [ContentController::class, 'updateBenefits']);
    Route::put('/content/home-sections', [ContentController::class, 'updateHomeSections']);
    Route::put('/content/brand-blocks', [ContentController::class, 'updateBrandBlocks']);

    Route::get('/policies', [PolicyController::class, 'index']);
    Route::get('/policies/{key}', [PolicyController::class, 'show'])->where('key', '[a-z0-9-]+');
    Route::put('/policies/{key}/draft', [PolicyController::class, 'saveDraft'])->where('key', '[a-z0-9-]+');
    Route::post('/policies/{key}/publish', [PolicyController::class, 'publish'])->where('key', '[a-z0-9-]+');
    Route::post('/policies/{key}/unpublish', [PolicyController::class, 'unpublish'])->where('key', '[a-z0-9-]+');
    Route::delete('/policies/{key}', [PolicyController::class, 'destroy'])->where('key', '[a-z0-9-]+');

    // Reviews moderation
    Route::get('/reviews', [ReviewAdminController::class, 'index']);
    Route::patch('/reviews/{id}/status', [ReviewAdminController::class, 'setStatus']);
    Route::post('/reviews/{id}/reply', [ReviewAdminController::class, 'reply']);

    // Uploads & Media
    Route::post('/uploads', UploadController::class);
    Route::get('/media', MediaController::class);

    // Store destinations (for banner link selector)
    Route::get('/store-destinations', StoreDestinationController::class);

    // --- Phase 8: Customers & Communication ---

    // Customers
    Route::get('/customers', [CustomerAdminController::class, 'index']);
    Route::get('/customers/{id}', [CustomerAdminController::class, 'show']);
    Route::patch('/customers/{id}/notes', [CustomerAdminController::class, 'saveNotes']);
    Route::patch('/customers/{id}/status', [CustomerAdminController::class, 'setStatus']);

    // Recurring customers
    Route::get('/recurring-customers', [RecurringCustomerController::class, 'index']);
    Route::get('/recurring-customers/{id}', [RecurringCustomerController::class, 'show']);
    Route::put('/recurring-customers/settings', [RecurringCustomerController::class, 'updateSettings']);

    // Gift rules
    Route::get('/gift-rules', [GiftRuleController::class, 'index']);
    Route::post('/gift-rules', [GiftRuleController::class, 'store']);
    Route::get('/gift-rules/{id}', [GiftRuleController::class, 'show']);
    Route::put('/gift-rules/{id}', [GiftRuleController::class, 'update']);
    Route::patch('/gift-rules/{id}/status', [GiftRuleController::class, 'setStatus']);
    Route::delete('/gift-rules/{id}', [GiftRuleController::class, 'destroy']);
    Route::post('/gift-rules/{id}/dispatch', [GiftRuleController::class, 'dispatch']);

    // Emails (inbox)
    Route::get('/emails', [EmailAdminController::class, 'index']);
    Route::get('/emails/{id}', [EmailAdminController::class, 'show']);

    // Email templates
    Route::get('/email-templates', [EmailAdminController::class, 'getTemplates']);
    Route::put('/email-templates/config', [EmailAdminController::class, 'saveTemplateConfig']);
    Route::put('/email-templates/kinds/{kind}', [EmailAdminController::class, 'saveKindTexts'])->where('kind', '[a-z_]+');
    Route::post('/email-templates/test', [EmailAdminController::class, 'sendTest']);

    // Privacy (LGPD)
    Route::get('/privacy-requests', [PrivacyAdminController::class, 'index']);
    Route::post('/privacy-requests/{customerId}/anonymize', [PrivacyAdminController::class, 'anonymize']);
    Route::post('/privacy-requests/{customerId}/decline', [PrivacyAdminController::class, 'decline']);

    // Team management
    Route::get('/team', [TeamController::class, 'index']);
    Route::post('/team', [TeamController::class, 'store']);
    Route::get('/team/{id}', [TeamController::class, 'show']);
    Route::put('/team/{id}', [TeamController::class, 'update']);
    Route::patch('/team/{id}/status', [TeamController::class, 'setStatus']);
    Route::post('/team/{id}/reset-link', [TeamController::class, 'sendResetLink']);

    // Audit log
    Route::get('/audit', [AuditController::class, 'index']);

    // Store settings
    Route::get('/settings/store', [StoreSettingsController::class, 'show']);
    Route::put('/settings/store', [StoreSettingsController::class, 'update']);

    // Payment settings (gateway Mercado Pago + meios/parcelamento)
    Route::get('/settings/payment', [PaymentSettingsController::class, 'show']);
    Route::put('/settings/payment', [PaymentSettingsController::class, 'update']);
    Route::post('/settings/payment/test', [PaymentSettingsController::class, 'test']);

    // Shipping settings (transportadora ativa + credenciais)
    Route::get('/settings/shipping', [ShippingSettingsController::class, 'show']);
    Route::put('/settings/shipping', [ShippingSettingsController::class, 'update']);
    Route::post('/settings/shipping/test', [ShippingSettingsController::class, 'test']);

    // Admin me (profile / preferences / password)
    Route::put('/me/profile', [AdminMeController::class, 'updateProfile']);
    Route::put('/me/preferences', [AdminMeController::class, 'updatePreferences']);
    Route::put('/me/password', [AdminMeController::class, 'updatePassword']);
});
