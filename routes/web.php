<?php

declare(strict_types=1);

use App\Application\Invoice\Commands\CreateInvoice;
use App\Application\Invoice\Commands\LinkInvoiceContact;
use App\Application\Invoice\Commands\SetInvoiceTemplate;
use App\Application\Invoice\Commands\UpdateInvoice;
use App\Application\Product\Commands\CreateProduct;
use App\Application\Product\Commands\UpdateProduct;
use App\Application\Subscription\Commands\CancelSubscription;
use App\Application\Subscription\Commands\Subscribe;
use App\Application\User\Commands\ChangePassword;
use App\Application\User\Commands\UpdateProfile;
use App\Domain\Invoice\Enums\InvoiceStatus;
use App\Http\Controllers\Frontend\Auth\LoginController;
use App\Http\Controllers\Frontend\Auth\RegisterController;
use App\Http\Controllers\Frontend\BusinessController;
use App\Http\Controllers\Frontend\ContactController;
use App\Http\Controllers\Frontend\CorrectiveDocumentController;
use App\Http\Controllers\Frontend\DashboardController;
use App\Http\Controllers\Frontend\InvoiceContactController;
use App\Http\Controllers\Frontend\InvoiceController;
use App\Http\Controllers\Frontend\PageController;
use App\Http\Controllers\Frontend\ProductController;
use App\Http\Controllers\Frontend\ProfileController;
use App\Http\Controllers\Frontend\ReceivedDocumentAttachmentController;
use App\Http\Controllers\Frontend\ReceivedDocumentCategoryController;
use App\Http\Controllers\Frontend\ReceivedDocumentController;
use App\Http\Controllers\Frontend\SubscriptionController;
use App\Http\Controllers\Frontend\SubscriptionPaymentController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Root redirect to default locale
$route = Route::get(
    '/',
    function () {
        $defaultLocale = config('app.locale', 'cs');

        return redirect("/{$defaultLocale}");
    },
);
$route->name('root');

// The web group comes from bootstrap/app.php; locale and session refresh run after the session has started
$registrar = Route::middleware([
    'set.locale',
    'refresh.frontend.session',
]);
$registrar->group(
    function (): void {

        // Routes with optional locale parameter
        Route::localized(
            function (): void {
                $registrar = Route::middleware('auth');
                $registrar->group(
                    function (): void {
                        // Dashboard
                        $route = Route::get('/dashboard', [DashboardController::class, 'index']);
                        $route->name('frontend.dashboard');

                        // Invoices
                        $route = Route::get('/invoice', [InvoiceController::class, 'index']);
                        $route->name('frontend.invoices');
                        $route = Route::get('/invoice/create', [InvoiceController::class, 'create']);
                        $route->name('frontend.invoice.create');
                        $route = Route::post('/invoice', [InvoiceController::class, 'store']);
                        $route->name('frontend.invoice.store');
                        // `allowed` names the use case the action runs through the gate: change them together
                        $route->middleware('allowed:' . CreateInvoice::class);
                        $route->middleware('throttle:create');
                        $route = Route::get('/invoice/{id}', [InvoiceController::class, 'show']);
                        $route->name('frontend.invoice.show');
                        $route = Route::get('/invoice/{id}/edit', [InvoiceController::class, 'edit']);
                        $route->name('frontend.invoice.edit');
                        $route = Route::put('/invoice/{id}', [InvoiceController::class, 'update']);
                        $route->name('frontend.invoice.update');
                        $route->middleware('allowed:' . UpdateInvoice::class);
                        $route = Route::get('/invoice/{id}/download', [InvoiceController::class, 'download']);
                        $route->name('frontend.invoice.download');
                        $route = Route::post('/invoices/{invoice}/copy', [InvoiceController::class, 'copy']);
                        $route->whereNumber('invoice');
                        $route->name('frontend.invoices.copy');
                        $route->middleware('throttle:create');
                        $route = Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy']);
                        $route->whereNumber('invoice');
                        $route->name('frontend.invoices.destroy');
                        $route = Route::put('/invoices/{invoice}/status/{status}', [InvoiceController::class, 'setStatus']);
                        $route->whereNumber('invoice');
                        $route->whereIn(
                            'status',
                            array_column(InvoiceStatus::cases(), 'value'),
                        );
                        $route->name('frontend.invoices.set-status');
                        $route = Route::put('/invoice/{id}/set-template/{template}', [InvoiceController::class, 'setTemplate']);
                        $route->name('frontend.invoice.set-template');
                        $route->middleware('allowed:' . SetInvoiceTemplate::class);
                        $route = Route::post('/invoices/{invoice}/save-to-contacts', [InvoiceContactController::class, 'saveToContacts']);
                        $route->whereNumber('invoice');
                        $route->name('frontend.invoices.save-to-contacts');
                        $route->middleware('throttle:create');
                        $route = Route::post('/invoices/{invoice}/link-contact', [InvoiceContactController::class, 'linkContact']);
                        $route->whereNumber('invoice');
                        $route->name('frontend.invoices.link-contact');
                        $route->middleware('allowed:' . LinkInvoiceContact::class);

                        // Corrective documents; the form and the issue dialog are Livewire components
                        $route = Route::get('/invoices/{invoice}/corrective-documents/create', [CorrectiveDocumentController::class, 'create']);
                        $route->whereNumber('invoice');
                        $route->name('frontend.corrective-documents.create');
                        $route = Route::get('/corrective-documents/{document}', [CorrectiveDocumentController::class, 'show']);
                        $route->whereNumber('document');
                        $route->name('frontend.corrective-documents.show');
                        $route = Route::get('/corrective-documents/{document}/edit', [CorrectiveDocumentController::class, 'edit']);
                        $route->whereNumber('document');
                        $route->name('frontend.corrective-documents.edit');
                        $route = Route::get('/corrective-documents/{document}/download', [CorrectiveDocumentController::class, 'download']);
                        $route->whereNumber('document');
                        $route->name('frontend.corrective-documents.download');
                        $route = Route::delete('/corrective-documents/{document}', [CorrectiveDocumentController::class, 'destroy']);
                        $route->whereNumber('document');
                        $route->name('frontend.corrective-documents.destroy');

                        // Received documents
                        $resource = Route::resource('received-documents', ReceivedDocumentController::class);
                        $resource->only([
                            'index',
                            'create',
                            'show',
                            'edit',
                        ]);
                        $resource->parameters(['received-documents' => 'document']);
                        $resource->names('frontend.received-documents');
                        $resource->whereNumber('document');
                        $resource->register();

                        $route = Route::get(
                            '/received-documents/{document}/attachments/{attachment}',
                            [ReceivedDocumentAttachmentController::class, 'download'],
                        );
                        $route->whereNumber('document');
                        $route->where('attachment', '[0-9a-f-]{36}\\.(pdf|jpg|png)');
                        $route->name('frontend.received-documents.attachments.download');

                        // Businesses and contacts
                        $resource = Route::resource('businesses', BusinessController::class);
                        $resource->only([
                            'index',
                            'create',
                            'show',
                            'edit',
                        ]);
                        $resource->names('frontend.businesses');
                        $resource->whereNumber('business');
                        $resource->register();
                        $resource = Route::resource('contacts', ContactController::class);
                        $resource->only([
                            'index',
                            'create',
                            'show',
                            'edit',
                        ]);
                        $resource->names('frontend.contacts');
                        $resource->whereNumber('contact');
                        $resource->register();

                        $resource = Route::resource('received-document-categories', ReceivedDocumentCategoryController::class);
                        $resource->only(['index']);
                        $resource->names('frontend.received-document-categories');
                        $resource->register();

                        // Profile
                        $route = Route::get('/profile', [ProfileController::class, 'edit']);
                        $route->name('frontend.profile.edit');
                        $route = Route::put('/profile', [ProfileController::class, 'update']);
                        $route->name('frontend.profile.update');
                        // `allowed` names the use case the action runs through the gate: change them together
                        $route->middleware('allowed:' . UpdateProfile::class);
                        $route = Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
                        $route->name('frontend.profile.update.password');
                        $route->middleware('allowed:' . ChangePassword::class);

                        // Products
                        $route = Route::get('/product', [ProductController::class, 'index']);
                        $route->name('frontend.products');
                        // `allowed` names the use case the action runs through the gate: change them together
                        $route = Route::get('/product/create', [ProductController::class, 'create']);
                        $route->name('frontend.product.create');
                        $route->middleware('allowed:' . CreateProduct::class);
                        $route = Route::post('/product', [ProductController::class, 'store']);
                        $route->name('frontend.product.store');
                        $route->middleware('allowed:' . CreateProduct::class);
                        $route->middleware('throttle:create');
                        $route = Route::get('/product/{id}', [ProductController::class, 'show']);
                        $route->name('frontend.product.show');
                        $route = Route::get('/product/{id}/edit', [ProductController::class, 'edit']);
                        $route->name('frontend.product.edit');
                        $route = Route::put('/product/{id}', [ProductController::class, 'update']);
                        $route->name('frontend.product.update');
                        $route->middleware('allowed:' . UpdateProduct::class);

                        // Subscriptions
                        $route = Route::get('/subscriptions', [SubscriptionController::class, 'index']);
                        $route->name('subscriptions.index');
                        $route = Route::get('/subscription-plans/{plan}', [SubscriptionController::class, 'show']);
                        $route->name('subscriptions.show');
                        $route = Route::post('/subscribe/{plan}', [SubscriptionController::class, 'subscribe']);
                        $route->name('subscriptions.subscribe');
                        $route->whereNumber('plan');
                        // `allowed` names the use case the action runs through the gate: change them together
                        $route->middleware('allowed:' . Subscribe::class);
                        $route = Route::delete('/subscription/{subscription}/cancel', [SubscriptionController::class, 'cancel']);
                        $route->name('subscriptions.cancel');
                        $route->whereNumber('subscription');
                        // `allowed` names the use case the action runs through the gate: change them together
                        $route->middleware('allowed:' . CancelSubscription::class);
                        $route = Route::get('/my-subscription', [SubscriptionController::class, 'mySubscription']);
                        $route->name('subscriptions.my-subscription');
                    },
                );

                // Frontend authentication routes, for guests only
                $registrar = Route::middleware('guest');
                $registrar->group(
                    function (): void {
                        // Registration
                        $route = Route::get('/register', [RegisterController::class, 'create']);
                        $route->name('frontend.register');

                        // Login
                        $route = Route::get('/login', [LoginController::class, 'showLoginForm']);
                        $route->name('frontend.login');
                        Route::post('/login', [LoginController::class, 'login']);
                    },
                );

                // Public routes (for guests)
                $route = Route::get('/', [PageController::class, 'homepage']);
                $route->name('home');

                // Guest invoice creation - moved from homepage
                $route = Route::get('/create-invoice', [InvoiceController::class, 'createForGuest']);
                $route->name('frontend.invoice.create.guest');

                $route = Route::post('/guest-invoices', [InvoiceController::class, 'storeGuest']);
                $route->name('frontend.invoice.store.guest');
                $route->middleware('throttle:guest_invoice');
                $route->withoutMiddleware(['auth']);

                // Download invoice with token (for guests)
                $route = Route::get('/invoices/download/{token}', [InvoiceController::class, 'downloadWithToken']);
                $route->name('frontend.invoice.download.token');
                $route->withoutMiddleware(['auth']);

                // Delete invoice with token (for guests)
                $route = Route::delete('/guest-invoices/{token}', [InvoiceController::class, 'destroyGuest']);
                $route->where('token', '[A-Za-z0-9]{64}');
                $route->name('frontend.guest-invoices.destroy');
                $route->withoutMiddleware(['auth']);

                // Page routes
                $route = Route::get('/pages', [PageController::class, 'index']);
                $route->name('frontend.pages.index');
                $route = Route::get('/pages/search', [PageController::class, 'search']);
                $route->name('frontend.pages.search');
                $route = Route::get('/pages/sitemap', [PageController::class, 'sitemap']);
                $route->name('frontend.pages.sitemap');
                $route = Route::get('/pages/category/{slug}', [PageController::class, 'categoryBySlug']);
                $route->name('frontend.pages.category.slug');
                $route = Route::get('/pages/category/id/{categoryId}', [PageController::class, 'category']);
                $route->name('frontend.pages.category');
                $route->where('categoryId', '[0-9]+');
                $route = Route::get('/pages/{slug}', [PageController::class, 'show']);
                $route->name('frontend.pages.show');

                // Logout route
                $route = Route::post('/logout', [LoginController::class, 'logout']);
                $route->name('frontend.logout');
            },
        );
    },
);

// Auth routes outside locale group for Laravel auth middleware compatibility
$registrar = Route::middleware('guest');
$registrar->group(
    function (): void {
        $route = Route::get('/login', [LoginController::class, 'showLoginForm']);
        $route->name('login');
    },
);

// Subscription payment callback routes (outside locale and auth middleware). GoPay calls both with GET and the payment id; the
// handler asks the gateway for the state, so a repeated or forged call changes nothing the gateway did not confirm
$route = Route::get('/subscriptions/payments/return', [SubscriptionPaymentController::class, 'return']);
$route->name('subscriptions.payments.return');
$route = Route::get('/subscriptions/payments/notify', [SubscriptionPaymentController::class, 'notify']);
$route->name('subscriptions.payments.notify');
