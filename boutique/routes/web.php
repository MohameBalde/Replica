<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ManualOrderController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CheckoutSettingsController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeliverySettingsController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductImportController;
use App\Http\Controllers\Admin\ProductWriterController;
use App\Http\Controllers\Admin\ShareController;
use App\Http\Controllers\Admin\PromoCodeController;
use App\Http\Controllers\Admin\PushSubscriptionController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StockController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\StoreSetupController;
use App\Http\Controllers\Auth\JoinStoreController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\CourierController;
use App\Http\Controllers\Shop\InvoiceController;
use App\Http\Controllers\Shop\ReviewController;
use App\Http\Controllers\Shop\StorefrontController;
use App\Http\Controllers\Team\StoreController as TeamStoreController;
use Illuminate\Support\Facades\Route;

// Page d'accueil publique de Wanllan ; un commerçant connecté va droit à son Accueil.
Route::get('/', fn () => auth()->check() ? redirect()->route('admin.home') : view('landing'))->name('home');
Route::view('/confidentialite', 'legal.privacy')->name('legal.privacy');
Route::view('/conditions', 'legal.terms')->name('legal.terms');

// S10 : compte commerçant
Route::middleware('guest')->group(function () {
    Route::get('/inscription', [RegisterController::class, 'create'])->name('register');
    Route::post('/inscription', [RegisterController::class, 'store'])->middleware('throttle:auth');
    Route::get('/connexion', [LoginController::class, 'create'])->name('login');
    Route::post('/connexion', [LoginController::class, 'store'])->middleware('throttle:auth');
    Route::get('/mot-de-passe-oublie', [PasswordResetController::class, 'forgot'])->name('password.forgot');
    Route::post('/mot-de-passe-oublie', [PasswordResetController::class, 'requestLink'])->middleware('throttle:auth');
});
Route::post('/deconnexion', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
// Lien envoyé par l'équipe sur WhatsApp : ouvert aussi quand on est connecté (ex. un membre de l'équipe qui teste).
Route::get('/nouveau-mot-de-passe/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
Route::post('/nouveau-mot-de-passe/{token}', [PasswordResetController::class, 'update'])->middleware('throttle:auth')->name('password.update');

// Invitation d'un employé, envoyée par son patron sur WhatsApp.
Route::get('/rejoindre/{token}', [JoinStoreController::class, 'show'])->name('staff.join');
Route::post('/rejoindre/{token}', [JoinStoreController::class, 'store'])->middleware('throttle:auth')->name('staff.accept');

// Espace commerçant
Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    // S11 : création de la boutique
    Route::get('/boutique/creer', [StoreSetupController::class, 'create'])->name('store.create');
    Route::post('/boutique/creer', [StoreSetupController::class, 'store'])->name('store.store');
    Route::delete('/compte', [AccountController::class, 'destroy'])->name('account.destroy');

    Route::middleware('store')->group(function () {
        // Accueil : à faire maintenant, ventes, ce qui se vend.
        Route::get('/', [DashboardController::class, 'show'])->name('home');

        // Alerte « nouvelle commande » sur les appareils du commerçant.
        Route::post('/alertes', [PushSubscriptionController::class, 'store'])->middleware('throttle:push')->name('push.store');
        Route::delete('/alertes', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:push')->name('push.destroy');
        Route::post('/alertes/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:push')->name('push.test');

        // S12, S13 : commandes
        Route::get('/commandes', [OrderController::class, 'index'])->name('orders.index');
        Route::post('/commandes/actions', [OrderController::class, 'bulk'])->name('orders.bulk');
        Route::get('/commandes/nouvelle', [ManualOrderController::class, 'create'])->name('orders.create');
        Route::get('/commandes/export', [OrderController::class, 'export'])->name('orders.export');
        Route::post('/commandes', [ManualOrderController::class, 'store'])->name('orders.store');
        Route::get('/commandes/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::get('/commandes/{order}/facture', [OrderController::class, 'print'])->whereNumber('order')->name('orders.print');
        Route::patch('/commandes/{order}/statuts', [OrderController::class, 'updateStatuses'])->whereNumber('order')->name('orders.statuses');
        Route::patch('/commandes/{order}/rendez-vous', [OrderController::class, 'schedule'])->whereNumber('order')->name('orders.schedule');
        Route::post('/commandes/{order}/relancer', [OrderController::class, 'remind'])->whereNumber('order')->name('orders.remind');
        Route::post('/commandes/{order}/livreur', [OrderController::class, 'sendToCourier'])->whereNumber('order')->name('orders.courier');
        Route::post('/commandes/{order}/annuler', [OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');
        Route::get('/commandes/{order}/preuves/{proof}', [OrderController::class, 'proof'])->whereNumber(['order', 'proof'])->name('orders.proof');

        // S17 : clients
        Route::get('/clients', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/clients/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
        Route::post('/clients/{customer}/paiement-livraison', [CustomerController::class, 'toggleCashOnDelivery'])->whereNumber('customer')->name('customers.cod');

        // Avis des clients
        Route::get('/avis', [AdminReviewController::class, 'index'])->name('reviews.index');
        Route::put('/avis/{review}/reponse', [AdminReviewController::class, 'reply'])->whereNumber('review')->name('reviews.reply');
        Route::post('/avis/{review}/commentaire', [AdminReviewController::class, 'toggleComment'])->whereNumber('review')->name('reviews.comment');

        // S14, S15 : produits
        Route::get('/produits', [ProductController::class, 'index'])->name('products.index');
        Route::get('/produits/creer', [ProductController::class, 'create'])->name('products.create');
        Route::post('/produits', [ProductController::class, 'store'])->name('products.store');
        Route::get('/produits/importer', [ProductImportController::class, 'create'])->name('products.import');
        Route::post('/produits/importer', [ProductImportController::class, 'store'])->middleware('throttle:20,1')->name('products.import.read');
        Route::get('/produits/importer/{token}', [ProductImportController::class, 'preview'])->where('token', '[A-Za-z0-9]{24}')->name('products.import.preview');
        Route::post('/produits/importer/{token}', [ProductImportController::class, 'apply'])->where('token', '[A-Za-z0-9]{24}')->name('products.import.apply');
        Route::get('/produits/modele', [ProductImportController::class, 'template'])->name('products.template');
        Route::get('/produits/export', [ProductImportController::class, 'export'])->name('products.export');
        Route::get('/produits/{product}', [ProductController::class, 'edit'])->whereNumber('product')->name('products.edit');
        Route::post('/produits/ia', ProductWriterController::class)->middleware('throttle:ai')->name('products.ai');
        Route::put('/produits/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('products.update');

        Route::get('/produits/{product}/stock', [StockController::class, 'edit'])->whereNumber('product')->name('products.stock');
        Route::put('/produits/{product}/stock', [StockController::class, 'update'])->whereNumber('product')->name('products.stock.update');

        // Employés (formule Pro). Ce qu'un employé peut ouvrir : StoreMember::ROUTES, tout le reste lui est fermé.
        Route::get('/employes', [StaffController::class, 'index'])->name('staff.index');
        Route::post('/employes', [StaffController::class, 'store'])->name('staff.store');
        Route::post('/employes/{member}/lien', [StaffController::class, 'link'])->whereNumber('member')->name('staff.link');
        Route::put('/employes/{member}', [StaffController::class, 'update'])->whereNumber('member')->name('staff.update');
        Route::delete('/employes/{member}', [StaffController::class, 'destroy'])->whereNumber('member')->name('staff.destroy');
        Route::get('/moi', [StaffController::class, 'me'])->name('me');
        Route::post('/moi/partir', [StaffController::class, 'leave'])->name('me.leave');

        // S20 : boutique (infos, ouvert / fermé)
        Route::get('/reglages', [StoreSettingsController::class, 'edit'])->name('settings.store');
        Route::put('/reglages', [StoreSettingsController::class, 'update'])->name('settings.store.update');
        Route::post('/reglages/ouverture', [StoreSettingsController::class, 'toggle'])->name('settings.store.toggle');
        Route::get('/reglages/commande', [CheckoutSettingsController::class, 'edit'])->name('checkout.edit');
        Route::put('/reglages/commande', [CheckoutSettingsController::class, 'update'])->name('checkout.update');

        // S18 : modes de livraison (frais, minimum, paiement à la livraison par mode)
        Route::get('/livraison', [DeliverySettingsController::class, 'index'])->name('delivery.index');
        Route::post('/livraison', [DeliverySettingsController::class, 'store'])->name('delivery.store');
        Route::put('/livraison/creneaux', [DeliverySettingsController::class, 'updateSlots'])->name('delivery.slots');
        Route::put('/livraison/{method}', [DeliverySettingsController::class, 'update'])->whereNumber('method')->name('delivery.update');

        // Codes promo (formules Commerçant et Pro)
        Route::get('/promos', [PromoCodeController::class, 'index'])->name('promos.index');
        Route::post('/promos', [PromoCodeController::class, 'store'])->name('promos.store');
        Route::post('/promos/{promo}/activer', [PromoCodeController::class, 'toggle'])->whereNumber('promo')->name('promos.toggle');
        Route::delete('/promos/{promo}', [PromoCodeController::class, 'destroy'])->whereNumber('promo')->name('promos.destroy');

        // S23 : mon abonnement (prépayé, sans prélèvement)
        Route::get('/abonnement', [SubscriptionController::class, 'show'])->name('subscription');

        // S22 : partager ma boutique
        Route::get('/partager', [ShareController::class, 'show'])->name('share');
        Route::put('/partager/message', [ShareController::class, 'updateWelcome'])->name('share.welcome');
        Route::get('/partager/qr.svg', [ShareController::class, 'qr'])->name('share.qr');
        Route::get('/partager/image/{product?}', [ShareController::class, 'statusImage'])->whereNumber('product')->name('share.image');

        // S16 : catégories
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
        Route::post('/categories/{category}/deplacer', [CategoryController::class, 'move'])->whereNumber('category')->name('categories.move');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

        // S19 : paiements (dont le paiement à la livraison activable)
        Route::get('/paiement', [PaymentSettingsController::class, 'edit'])->name('payments.edit');
        Route::put('/paiement/livraison', [PaymentSettingsController::class, 'updateCashOnDelivery'])->name('payments.cod');
        Route::put('/paiement/{type}', [PaymentSettingsController::class, 'updateMobileMoney'])
            ->whereIn('type', ['orange_money', 'mtn_momo'])->name('payments.mobile');
    });
});

// Espace « Gestion » de l'équipe Wanllan : abonnements, suspensions, relances.
// Accès donné par `artisan wanllan:equipe <numéro>` ; pour les autres, 404.
Route::middleware(['auth', 'team'])->prefix('gestion')->name('team.')->group(function () {
    Route::get('/', [TeamStoreController::class, 'index'])->name('dashboard');
    Route::get('/boutiques/{store:id}', [TeamStoreController::class, 'show'])->whereNumber('store')->name('stores.show');
    Route::post('/boutiques/{store:id}/paiements', [TeamStoreController::class, 'recordPayment'])->whereNumber('store')->name('stores.payments');
    Route::delete('/boutiques/{store:id}/paiements/dernier', [TeamStoreController::class, 'cancelPayment'])->whereNumber('store')->name('stores.payments.cancel');
    Route::post('/boutiques/{store:id}/suspendre', [TeamStoreController::class, 'suspend'])->whereNumber('store')->name('stores.suspend');
    Route::post('/boutiques/{store:id}/reactiver', [TeamStoreController::class, 'reactivate'])->whereNumber('store')->name('stores.reactivate');
    Route::post('/boutiques/{store:id}/mot-de-passe', [TeamStoreController::class, 'passwordLink'])->whereNumber('store')->name('stores.password');
});

// S06, S07 : facture publique (lien non devinable) et envoi WhatsApp
Route::get('/c/{order}', [InvoiceController::class, 'show'])->name('invoice.show');
Route::get('/c/{order}/whatsapp', [InvoiceController::class, 'whatsapp'])->name('invoice.whatsapp');
Route::post('/c/{order}/preuve', [InvoiceController::class, 'storeProof'])->middleware('throttle:proof')->name('invoice.proof');

Route::post('/c/{order}/avis', [ReviewController::class, 'store'])->middleware('throttle:review')->name('invoice.review');

// Fiche course du livreur : lien privé, sans compte, valable quelques jours.
Route::controller(CourierController::class)->prefix('course/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->name('courier.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/livre', 'delivered')->middleware('throttle:courier')->name('delivered');
    Route::post('/probleme', 'issue')->middleware('throttle:courier')->name('issue');
});

// Boutique publique : en dernier, car /{store} attrape tout le reste.
Route::prefix('{store}')->name('shop.')->middleware('store.available')->group(function () {
    Route::get('/', [StorefrontController::class, 'show'])->name('show');
    Route::get('/p/{product:slug}', [StorefrontController::class, 'product'])->scopeBindings()->name('product');
    Route::get('/panier', [CartController::class, 'show'])->name('cart');
    Route::post('/panier', [CartController::class, 'add'])->middleware('throttle:cart')->name('cart.add');
    Route::patch('/panier', [CartController::class, 'update'])->name('cart.update');
    Route::post('/promo', [CartController::class, 'promo'])->middleware('throttle:promo')->name('promo');
    Route::get('/avis', [ReviewController::class, 'index'])->name('reviews');
    Route::get('/commande', [CheckoutController::class, 'show'])->name('checkout');
    Route::post('/commande', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
});
