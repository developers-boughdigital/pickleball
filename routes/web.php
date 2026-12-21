<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\ArticleImageController;
use App\Http\Controllers\Admin\ArticleImportController;
use App\Http\Controllers\Admin\ArticleTaxonomyController;
use App\Http\Controllers\Admin\ClaimController as AdminClaimController;
use App\Http\Controllers\Admin\ClubController;
use App\Http\Controllers\Admin\ClubSessionController;
use App\Http\Controllers\Admin\CoachController;
use App\Http\Controllers\Admin\ContactController as AdminContactController;
use App\Http\Controllers\Admin\ContactFormController;
use App\Http\Controllers\Admin\DatabaseController;
use App\Http\Controllers\Admin\EditorialCalendarController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\GearBrandController;
use App\Http\Controllers\Admin\GearInboxController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\ListingReportController as AdminListingReportController;
use App\Http\Controllers\Admin\LocationController as AdminLocationController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\PaddleController as AdminPaddleController;
use App\Http\Controllers\Admin\PaddleGuideController;
use App\Http\Controllers\Admin\PageBuilderController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SeoController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VenueController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BuiltPageController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ClaimController;
use App\Http\Controllers\CoachBookingController;
use App\Http\Controllers\CoachDashboardController;
use App\Http\Controllers\CoachSignupController;
use App\Http\Controllers\ComingSoonController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExploreController;
use App\Http\Controllers\ForClubsController;
use App\Http\Controllers\GearController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LearnController;
use App\Http\Controllers\ListingPhotoController;
use App\Http\Controllers\ListingReportController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\ManageListingController;
use App\Http\Controllers\PaddleController;
use App\Http\Controllers\SessionBookingController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\UniversityController;
use App\Http\Controllers\VideoController;
use App\Models\Role;
use App\Support\Articles\Studio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// "Coming soon" pages, already at their final URLs: route('soon', 'rules') is /rules.
Route::get('{page}', ComingSoonController::class)->whereIn('page', array_keys(ComingSoonController::PAGES))->name('soon');

// Club sessions by day or month, for Australia, a state or a city: /calendar/vic/melbourne.
Route::get('calendar/{state?}/{city?}', CalendarController::class)->name('calendar')
    ->where(['state' => '[A-Za-z]{2,3}', 'city' => '[a-z0-9-]+']);

// Booking a place at one date of a club session: /sessions/{id}/2026-12-15. Players book here, never on another site.
Route::controller(SessionBookingController::class)->prefix('sessions/{session}/{date}')->where(['date' => '\d{4}-\d{2}-\d{2}'])->name('sessions.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::middleware('auth')->group(function () {
        Route::get('sign-in', 'signIn')->name('sign-in');
        Route::post('booking', 'book')->middleware('throttle:20,10')->name('book');
        Route::delete('booking', 'cancel')->middleware('throttle:20,10')->name('cancel');
    });
});

// Booking a lesson in a coach's calendar, on their profile (/explore/coaches/{coach}).
Route::controller(CoachBookingController::class)->middleware('auth')->group(function () {
    Route::get('explore/coaches/{coach}/book', 'signIn')->name('coaches.book.sign-in');
    Route::post('explore/coaches/{coach}/book', 'book')->middleware('throttle:20,10')->name('coaches.book');
    Route::delete('lessons/{booking}', 'cancel')->middleware('throttle:20,10')->name('lessons.cancel');
});

// Contact us, and every form from Contact > Forms, wherever its shortcode puts it.
Route::get('contact', [ContactController::class, 'show'])->name('contact');
Route::post('contact', [ContactController::class, 'sendMain'])->middleware('throttle:5,60')->name('contact.send');
Route::post('forms/{form:key}', [ContactController::class, 'send'])->middleware('throttle:5,60')->name('forms.send');

// Gear: the Paddle Finder, paddle reviews, brands and shops, and "best paddles" guides.
Route::prefix('gear')->name('gear')->group(function () {
    Route::get('/', [GearController::class, 'index']);
    Route::get('paddle-finder/count', [GearController::class, 'count'])->name('.count');
    Route::get('paddle-finder/results', [GearController::class, 'results'])->name('.results');
    Route::get('compare', [GearController::class, 'compare'])->name('.compare');
    Route::get('how-we-score', [GearController::class, 'scoring'])->name('.scoring');
    Route::get('paddles', [PaddleController::class, 'index'])->name('.paddles');
    Route::get('paddles/{paddle}', [PaddleController::class, 'show'])->name('.paddle');
    Route::get('brands', [PaddleController::class, 'brands'])->name('.brands');
    Route::get('best', [PaddleController::class, 'guides'])->name('.guides');
    Route::get('best/{guide}', [PaddleController::class, 'guide'])->name('.guide');
    Route::middleware(['auth', 'throttle:10,60'])->group(function () {
        Route::post('paddles/{paddle}/questions', [PaddleController::class, 'ask'])->name('.paddle.ask');
        Route::post('paddles/{paddle}/reviews', [PaddleController::class, 'review'])->name('.paddle.review');
    });
});

// Location pages: /play/{state}/{city}/{council}/{suburb}/, each level a real page.
Route::controller(LocationController::class)->prefix('play')->name('play')->group(function () {
    Route::get('/', 'hub');
    Route::get('find', 'find')->name('.find');
    Route::get('{state}/{city?}/{council?}/{suburb?}', 'show')->name('.area')->where('state', '[A-Za-z]{2,3}');
});

Route::get('sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('sitemaps/{type}.xml', [SitemapController::class, 'show'])->name('sitemap.type');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');

// "Report a mistake" from the footer and the Contact page: a wrong detail on a venue, or a court we're missing.
Route::get('report', [ListingReportController::class, 'create'])->name('reports.create');
Route::post('reports', [ListingReportController::class, 'store'])->middleware('throttle:5,60')->name('reports.store');

// The Learn hub and everything in it sit under one address, set in System Settings > Article studio
// ("Public article pages"). Route names don't change, so links follow a change of address.
Route::group([], function () {
    $section = Studio::section();
    $folder = Studio::folder();
    // Category slugs can't clash with the article folder, author pages, the hub's own pages, or an old folder name.
    $notCategory = collect([$folder, Studio::AUTHORS, ...Studio::PAGES, ...array_column(Studio::history(), 'folder')])
        ->unique()->map(fn ($word) => preg_quote($word))->implode('$|');

    // The hub: the way in to the guides and the videos. A search here looks through both.
    Route::get($section, [LearnController::class, 'index'])->name('learn');
    Route::get("{$section}/faqs", [LearnController::class, 'faqs'])->name('learn.faqs');
    Route::controller(VideoController::class)->prefix("{$section}/videos")->name('videos')->group(function () {
        Route::get('/', 'index');
        Route::get('{slug}', 'show')->where('slug', '[a-z0-9-]+')->name('.show');
    });

    Route::controller(UniversityController::class)->group(function () use ($section, $folder, $notCategory) {
        // An article folder this section used before forwards to the current one.
        foreach (Studio::history() as ['section' => $oldSection, 'folder' => $oldFolder]) {
            if ($oldSection === $section && $oldFolder !== $folder) {
                Route::get("{$section}/{$oldFolder}/{slug}", fn (string $slug) => redirect()->route('university.article', $slug, 301))->where('slug', '[a-z0-9-]+');
            }
        }

        Route::get("{$section}/{$folder}", 'index')->name('university');
        Route::get("{$section}/{$folder}/{slug}", 'article')->where('slug', '[a-z0-9-]+')->name('university.article');
        Route::get("{$section}/{category}/{child?}", 'category')
            ->where(['category' => "(?!{$notCategory}$)[a-z0-9-]+", 'child' => '[a-z0-9-]+'])->name('university.category');

        // The hub's old addresses (/learn, where it started, and any section used since) forward for good.
        foreach (Studio::oldSections() as $oldSection) {
            Route::get("{$oldSection}/{rest?}", 'moved')->where('rest', '.*')->defaults('old', $oldSection);
        }
    });
});

Route::controller(ExploreController::class)->prefix('explore')->name('explore')->group(function () {
    Route::get('/', 'index');
    Route::get('clubs', 'clubs')->name('.clubs');
    Route::get('clubs/{club}', 'club')->name('.club');
    Route::get('venues', 'venues')->name('.venues');
    Route::get('venues/{venue}', 'venue')->name('.venue');
    Route::get('coaches', 'coaches')->name('.coaches');
    Route::get('coaches/{coach}', 'coach')->name('.coach');
});

// For clubs: how a club or venue claims its page and what they can change once it's theirs.
Route::get('for-clubs', ForClubsController::class)->name('clubs.home');

// For coaches: what listing involves, then register (one form makes the account and the profile)
// or log in, both ending on the coach dashboard. no_store, as for register and log in.
Route::get('for-coaches', [CoachSignupController::class, 'home'])->name('coaches.home');
Route::get('coaches/login', [CoachSignupController::class, 'login'])->middleware(['guest', 'cache.headers:no_store;private'])->name('coaches.login');
Route::controller(CoachSignupController::class)->prefix('coaches/join')->name('coaches.join')->middleware('cache.headers:no_store;private')->group(function () {
    Route::get('/', 'create');
    Route::post('/', 'store')->middleware('throttle:5,60')->name('.store');
    Route::get('sign-in', 'signIn')->middleware('auth')->name('.sign-in');
});

// no_store keeps browsers from restoring these forms from history with an old CSRF token.
Route::middleware(['guest', 'cache.headers:no_store;private'])->group(function () {
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store']);

    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);

    Route::get('auth/google', [GoogleController::class, 'redirect'])->name('auth.google');
    Route::get('auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('account', [AccountController::class, 'show'])->name('account');

    // A coach's own dashboard.
    Route::controller(CoachDashboardController::class)->prefix('coach')->name('coach.')->group(function () {
        Route::get('/', 'show')->name('dashboard');
        Route::put('/', 'update')->name('update');
        Route::post('photo', 'photo')->middleware('throttle:20,10')->name('photo');
        Route::delete('photo', 'removePhoto')->name('photo.destroy');
        Route::post('listing', 'listing')->name('listing');
        Route::put('availability', 'availability')->name('availability');
    });
    Route::get('claim/{kind}/{slug}', [ClaimController::class, 'create'])->whereIn('kind', ['club', 'venue'])->name('claims.create');
    Route::post('claim/{kind}/{slug}', [ClaimController::class, 'store'])->whereIn('kind', ['club', 'venue'])->middleware('throttle:10,60')->name('claims.store');
    Route::delete('claims/{claim}', [ClaimController::class, 'destroy'])->name('claims.destroy');
    Route::get('manage/{kind}/{slug}', [ManageListingController::class, 'edit'])->whereIn('kind', ['club', 'venue'])->name('manage.edit');
    Route::put('manage/{kind}/{slug}', [ManageListingController::class, 'update'])->whereIn('kind', ['club', 'venue'])->name('manage.update');
    // The listing's picture, cropped in the browser. Owners and staff both use these.
    Route::post('manage/{kind}/{slug}/photo', [ListingPhotoController::class, 'ownerUpdate'])->whereIn('kind', ['club', 'venue'])->middleware('throttle:20,10')->name('manage.photo');
    Route::delete('manage/{kind}/{slug}/photo', [ListingPhotoController::class, 'ownerDestroy'])->whereIn('kind', ['club', 'venue'])->name('manage.photo.destroy');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class);
        // A venue's, club's or coach's picture (ListingPhotoController checks the edit permission for the kind).
        Route::post('photos/{kind}/{slug}', [ListingPhotoController::class, 'adminUpdate'])->whereIn('kind', ['venue', 'club', 'coach'])->middleware('throttle:30,10')->name('photos.update');
        Route::delete('photos/{kind}/{slug}', [ListingPhotoController::class, 'adminDestroy'])->whereIn('kind', ['venue', 'club', 'coach'])->name('photos.destroy');
        Route::resource('roles', RoleController::class)->except('show');
        Route::resource('permissions', PermissionController::class)->except('show');
        Route::get('activity-log', ActivityLogController::class)->name('activity');

        // Before the resources, so "export" isn't read as a slug.
        Route::get('venues/export', [VenueController::class, 'export'])->name('venues.export');
        Route::post('venues/status', [VenueController::class, 'status'])->name('venues.status');
        Route::post('clubs/status', [ClubController::class, 'status'])->name('clubs.status');
        Route::resource('venues', VenueController::class);
        Route::get('clubs/export', [ClubController::class, 'export'])->name('clubs.export');
        Route::resource('clubs', ClubController::class);
        Route::resource('clubs.sessions', ClubSessionController::class)->only(['store', 'update', 'destroy'])->middleware('permission:clubs.update');

        // Every club's sessions, their imports, and who has booked. Fixed paths come before {session}.
        Route::controller(SessionController::class)->prefix('sessions')->name('sessions.')->group(function () {
            Route::get('/', 'index')->middleware('permission:sessions.view')->name('index');
            Route::get('export', 'export')->middleware('permission:sessions.export')->name('export');
            Route::get('template', 'template')->middleware('permission:sessions.import')->name('template');
            Route::post('import', 'import')->middleware('permission:sessions.import')->name('import');
            Route::post('bulk', 'bulk')->middleware('permission:sessions.update')->name('bulk');
            Route::get('create', 'create')->middleware('permission:sessions.create')->name('create');
            Route::post('/', 'store')->middleware('permission:sessions.create')->name('store');
            Route::get('{session}', 'show')->middleware('permission:sessions.view')->name('show');
            Route::get('{session}/edit', 'edit')->middleware('permission:sessions.update')->name('edit');
            Route::put('{session}', 'update')->middleware('permission:sessions.update')->name('update');
            Route::patch('{session}/toggle', 'toggle')->middleware('permission:sessions.update')->name('toggle');
            Route::delete('{session}/bookings/{booking}', 'cancelBooking')->middleware('permission:sessions.update')->name('bookings.cancel');
            Route::delete('{session}', 'destroy')->middleware('permission:sessions.delete')->name('destroy');
        });

        // Coaches. Fixed paths come before {coach}; permissions are in the controller.
        Route::controller(CoachController::class)->prefix('coaches')->name('coaches.')->group(function () {
            Route::get('export', 'export')->name('export');
            Route::get('template', 'template')->name('template');
            Route::post('import', 'import')->name('import');
            Route::post('status', 'bulkStatus')->name('bulk-status');
            Route::post('{coach}/status', 'status')->name('status');
            Route::post('{coach}/merge/{into}', 'merge')->name('merge');
            Route::put('{coach}/availability', 'availability')->name('availability');
            Route::delete('{coach}/bookings/{booking}', 'cancelBooking')->name('bookings.cancel');
        });
        Route::resource('coaches', CoachController::class);

        Route::get('locations', [AdminLocationController::class, 'index'])->middleware('permission:venues.view')->name('locations');
        Route::post('locations/fill', [AdminLocationController::class, 'fill'])->middleware('permission:venues.update')->name('locations.fill');
        Route::get('reports', [AdminListingReportController::class, 'index'])->middleware('permission:venues.view')->name('reports.index');
        Route::patch('reports/{report}', [AdminListingReportController::class, 'update'])->middleware('permission:venues.update')->name('reports.update');

        Route::get('claims', [AdminClaimController::class, 'index'])->middleware('permission:claims.view')->name('claims.index');
        Route::post('claims/{claim}/approve', [AdminClaimController::class, 'approve'])->middleware('permission:claims.decide')->name('claims.approve');
        Route::post('claims/{claim}/reject', [AdminClaimController::class, 'reject'])->middleware('permission:claims.decide')->name('claims.reject');

        Route::controller(ImportController::class)->group(function () {
            Route::get('import', 'index')->name('import');
            Route::post('import', 'store')->name('import.store');
            Route::get('import/template/{type}', 'template')->name('import.template');
            Route::get('import/club-venue/export', 'export')->name('import.club-venue-export');
        });

        Route::get('seo', [SeoController::class, 'index'])->middleware('permission:settings.view')->name('seo');
        Route::post('seo', [SeoController::class, 'store'])->middleware('permission:settings.update')->name('seo.store');
        Route::put('seo/{pageMeta}', [SeoController::class, 'update'])->middleware('permission:settings.update')->name('seo.update');
        Route::delete('seo/{pageMeta}', [SeoController::class, 'destroy'])->middleware('permission:settings.update')->name('seo.destroy');

        // The page builder. Its paths come before {page} so "images" isn't taken for a page.
        Route::controller(PageBuilderController::class)->prefix('pages')->name('pages')->group(function () {
            Route::post('images', 'uploadImage')->middleware('permission:pages.update')->name('.images');
            Route::get('preview', 'preview')->middleware('permission:pages.view')->name('.preview');
            Route::post('/', 'store')->middleware('permission:pages.update')->name('.store');
            Route::get('{page}/build', 'edit')->middleware('permission:pages.view')->name('.build');
            Route::put('{page}/build', 'save')->middleware('permission:pages.update')->name('.save');
            Route::delete('{page}/build', 'reset')->middleware('permission:pages.update')->name('.reset');
            Route::put('{page}/details', 'update')->middleware('permission:pages.update')->name('.details');
            Route::delete('{page}', 'destroy')->middleware('permission:pages.update')->name('.destroy');
        });

        Route::controller(PageController::class)->prefix('pages')->name('pages')->group(function () {
            Route::get('/', 'index')->middleware('permission:pages.view');
            Route::get('{page}', 'edit')->middleware('permission:pages.view')->name('.edit');
            Route::put('{page}', 'update')->middleware('permission:pages.update')->name('.update');
        });

        Route::controller(MenuController::class)->prefix('menus')->name('menus')->group(function () {
            Route::get('/', 'index')->middleware('permission:menus.view');
            Route::middleware('permission:menus.update')->group(function () {
                Route::post('/', 'store')->name('.store');
                Route::post('reset/{menu}', 'reset')->name('.reset');
                Route::put('{item}', 'update')->name('.update');
                Route::post('{item}/move', 'move')->name('.move');
                Route::delete('{item}', 'destroy')->name('.destroy');
            });
        });

        Route::controller(FaqController::class)->prefix('faqs')->name('faqs')->group(function () {
            Route::get('/', 'index')->middleware('permission:faqs.view');
            Route::post('/', 'store')->middleware('permission:faqs.create')->name('.store');
            Route::put('{faq}', 'update')->middleware('permission:faqs.update')->name('.update');
            Route::post('{faq}/move', 'move')->middleware('permission:faqs.update')->name('.move');
            Route::delete('{faq}', 'destroy')->middleware('permission:faqs.delete')->name('.destroy');
        });

        // Gear: permissions are set in each controller's middleware().
        Route::prefix('gear')->name('gear.')->group(function () {
            Route::controller(AdminPaddleController::class)->prefix('paddles')->name('paddles')->group(function () {
                Route::get('/', 'index');
                Route::get('create', 'create')->name('.create');
                Route::post('/', 'store')->name('.store');
                Route::get('{paddle}/edit', 'edit')->name('.edit');
                Route::put('{paddle}', 'update')->name('.update');
                Route::delete('{paddle}', 'destroy')->name('.destroy');
                Route::post('{paddle}/prices', 'storePrice')->name('.prices.store');
                Route::put('{paddle}/prices/{price}', 'updatePrice')->name('.prices.update');
                Route::delete('{paddle}/prices/{price}', 'destroyPrice')->name('.prices.destroy');
            });

            Route::controller(PaddleGuideController::class)->prefix('guides')->name('guides')->group(function () {
                Route::get('/', 'index');
                Route::get('create', 'create')->name('.create');
                Route::post('/', 'store')->name('.store');
                Route::get('{guide}/edit', 'edit')->name('.edit');
                Route::put('{guide}', 'update')->name('.update');
                Route::delete('{guide}', 'destroy')->name('.destroy');
                Route::post('{guide}/items', 'storeItem')->name('.items.store');
                Route::put('{guide}/items/{item}', 'updateItem')->name('.items.update');
                Route::post('{guide}/items/{item}/move', 'moveItem')->name('.items.move');
                Route::delete('{guide}/items/{item}', 'destroyItem')->name('.items.destroy');
            });

            Route::controller(GearBrandController::class)->group(function () {
                Route::get('brands', 'index')->name('brands');
                Route::post('brands', 'storeBrand')->name('brands.store');
                Route::put('brands/{brand}', 'updateBrand')->name('brands.update');
                Route::delete('brands/{brand}', 'destroyBrand')->name('brands.destroy');
                Route::post('shops', 'storeShop')->name('shops.store');
                Route::put('shops/{shop}', 'updateShop')->name('shops.update');
                Route::delete('shops/{shop}', 'destroyShop')->name('shops.destroy');
            });

            Route::controller(GearInboxController::class)->group(function () {
                Route::get('inbox', 'index')->name('inbox');
                Route::put('questions/{question}', 'answer')->name('questions.answer');
                Route::delete('questions/{question}', 'destroyQuestion')->name('questions.destroy');
                Route::put('reviews/{review}', 'review')->name('reviews.update');
                Route::delete('reviews/{review}', 'destroyReview')->name('reviews.destroy');
            });
        });

        // Contact: messages from every form, and the email provider the site sends with.
        Route::controller(AdminContactController::class)->prefix('contact')->name('contact')->group(function () {
            Route::get('/', 'index')->middleware('permission:contact.view');
            Route::get('messages/{message}', 'show')->middleware('permission:contact.view')->name('.show');
            Route::post('messages/{message}/unread', 'unread')->middleware('permission:contact.view')->name('.unread');
            Route::post('messages/{message}/resend', 'resend')->middleware('permission:contact.update')->name('.resend');
            Route::delete('messages/{message}', 'destroy')->middleware('permission:contact.delete')->name('.destroy');
            Route::get('email', 'email')->middleware('permission:contact.view')->name('.email');
            // The mail server is a site-wide setting, so it needs settings rights.
            Route::put('mail', 'mail')->middleware('permission:settings.update')->name('.mail');
            Route::post('mail/test', 'testMail')->middleware(['permission:settings.update', 'throttle:10,1'])->name('.mail.test');
        });
        // Contact > Forms: each form's fields, emails and shortcode.
        Route::controller(ContactFormController::class)->prefix('contact')->name('contact')->group(function () {
            // The old one-form page.
            Route::redirect('form', '/admin/contact/forms')->name('.form');
            Route::get('forms', 'index')->middleware('permission:contact.view')->name('.forms');
            Route::get('forms/{form}', 'edit')->middleware('permission:contact.view')->name('.forms.edit');
            Route::middleware('permission:contact.update')->group(function () {
                Route::post('forms', 'store')->name('.forms.store');
                Route::put('forms/{form}', 'update')->name('.forms.update');
                Route::put('forms/{form}/emails', 'emails')->name('.forms.emails');
                Route::post('forms/{form}/fields', 'storeField')->name('.fields.store');
                Route::put('fields/{field}', 'updateField')->name('.fields.update');
                Route::post('fields/{field}/move', 'moveField')->name('.fields.move');
            });
            Route::delete('forms/{form}', 'destroy')->middleware('permission:contact.delete')->name('.forms.destroy');
            Route::delete('fields/{field}', 'destroyField')->middleware('permission:contact.delete')->name('.fields.destroy');
        });
        // Contact > Email templates: email designs made with drag and drop.
        Route::controller(EmailTemplateController::class)->prefix('contact/templates')->name('contact.templates')->group(function () {
            Route::get('/', 'index')->middleware('permission:contact.view');
            Route::get('{template}/build', 'build')->middleware('permission:contact.view')->name('.build');
            Route::get('{template}/preview', 'preview')->middleware('permission:contact.view')->name('.preview');
            Route::middleware('permission:contact.update')->group(function () {
                Route::post('/', 'store')->name('.store');
                Route::post('images', 'uploadImage')->name('.images');
                Route::put('{template}/build', 'save')->name('.save');
                Route::post('{template}/copy', 'copy')->name('.copy');
                Route::post('{template}/send', 'send')->middleware('throttle:10,1')->name('.send');
            });
            Route::delete('{template}', 'destroy')->middleware('permission:contact.delete')->name('.destroy');
        });

        Route::get('settings', [SettingController::class, 'edit'])->middleware('permission:settings.view')->name('settings');
        Route::put('settings', [SettingController::class, 'update'])->middleware('permission:settings.update')->name('settings.update');
        // Saving S3 settings uploads a check file, so it's throttled.
        Route::put('settings/storage', [SettingController::class, 'updateStorage'])->middleware(['permission:settings.update', 'throttle:10,1'])->name('settings.storage');
        Route::put('settings/studio', [SettingController::class, 'updateStudio'])->middleware('role:'.Role::SUPER_ADMIN)->name('settings.studio');
        Route::post('settings/ai-test', [SettingController::class, 'testAi'])->middleware(['permission:settings.update', 'throttle:20,1'])->name('settings.ai-test');

        Route::middleware('role:'.Role::SUPER_ADMIN)->controller(DatabaseController::class)->group(function () {
            Route::get('database', 'index')->name('database');
            Route::post('database/migrate', 'migrate')->name('database.migrate');
            Route::post('database/rollback', 'rollback')->name('database.rollback');
            Route::post('database/rollback-migration', 'rollbackMigration')->name('database.rollback-migration');
            Route::post('database/seed', 'seed')->name('database.seed');
        });
    });

    // /admin/articles, or /{address}/articles when the studio runs separately. Route names stay
    // admin.articles.* either way. AppServiceProvider loads the setting before routes register.
    Route::prefix(Studio::prefix())->name('admin.')->middleware('studio')->group(function () {
        // Before the resource, so "calendar" isn't read as an article id.
        Route::controller(EditorialCalendarController::class)->prefix('articles/calendar')->name('articles.calendar')->group(function () {
            Route::get('/', 'index')->middleware('permission:articles.view');
            Route::post('/', 'store')->middleware('permission:articles.update')->name('.store');
            Route::put('{plan}', 'update')->middleware('permission:articles.update')->name('.update');
            Route::delete('{plan}', 'destroy')->middleware('permission:articles.update')->name('.destroy');
        });
        // Imports from the editorial calendar workbook. Each checks its own permission.
        Route::controller(ArticleImportController::class)->prefix('articles/import')->name('articles.import')->group(function () {
            Route::post('{type}', 'store')->whereIn('type', array_keys(ArticleImportController::TYPES))->name('');
            Route::get('{type}/template', 'template')->whereIn('type', array_keys(ArticleImportController::TYPES))->name('.template');
        });
        Route::controller(ArticleTaxonomyController::class)->prefix('articles')->name('articles.')->group(function () {
            Route::get('categories', 'categories')->middleware('permission:articles.view')->name('categories');
            Route::get('tags', 'tags')->middleware('permission:articles.view')->name('tags');

            Route::middleware('permission:articles.update')->group(function () {
                Route::post('categories', 'storeCategory')->name('categories.store');
                Route::post('categories/order', 'orderCategories')->name('categories.order');
                Route::put('categories/{category}', 'updateCategory')->name('categories.update');
                Route::post('categories/{category}/toggle', 'toggleCategory')->name('categories.toggle');
                Route::delete('categories/{category}', 'destroyCategory')->name('categories.destroy');
                Route::post('tags', 'storeTag')->name('tags.store');
                Route::post('tags/merge', 'mergeTags')->name('tags.merge');
                Route::put('tags/{tag}', 'updateTag')->name('tags.update');
                Route::delete('tags/{tag}', 'destroyTag')->name('tags.destroy');
            });
        });
        // Videos had their own screen for a day; they're articles now.
        Route::get('articles/videos', fn () => redirect()->route('admin.articles.index', ['type' => 'video']))->middleware('permission:articles.view');
        Route::get('articles/settings', [ArticleController::class, 'settings'])->middleware('permission:articles.view')->name('articles.settings');
        Route::put('articles/settings', [ArticleController::class, 'saveSettings'])->middleware('permission:articles.publish')->name('articles.settings.update');
        Route::post('articles/launch', [ArticleController::class, 'launch'])->middleware('permission:articles.publish')->name('articles.launch');
        Route::post('articles/bulk', [ArticleController::class, 'bulk'])->middleware('permission:articles.update')->name('articles.bulk');
        Route::post('articles/images', [ArticleController::class, 'uploadImage'])->middleware('permission:articles.update')->name('articles.images');
        // Featured image from the AI: Gemini draws one, or an openly licensed photo is found. Limited, as each call costs.
        Route::controller(ArticleImageController::class)->prefix('articles/{article}/featured-image')->name('articles.featured-image.')
            ->middleware(['permission:articles.update', 'throttle:30,10'])->group(function () {
                Route::post('generate', 'generate')->name('generate');
                Route::post('search', 'search')->name('search');
                Route::post('pick', 'pick')->name('pick');
            });
        Route::post('articles/{article}/unbin', [ArticleController::class, 'unbin'])->withTrashed()->middleware('permission:articles.delete')->name('articles.unbin');
        Route::delete('articles/{article}/forever', [ArticleController::class, 'purge'])->withTrashed()->middleware('permission:articles.delete')->name('articles.purge');
        Route::get('articles/claude', [ArticleController::class, 'claude'])->name('articles.claude');
        Route::post('articles/claude', [ArticleController::class, 'storeBrief'])->name('articles.claude.store');
        Route::post('articles/{article}/write', [ArticleController::class, 'write'])->name('articles.write');
        Route::put('articles/{article}/brief', [ArticleController::class, 'brief'])->name('articles.brief');
        Route::get('articles/{article}/revisions', [ArticleController::class, 'revisions'])->name('articles.revisions');
        Route::post('articles/{article}/revisions/{revision}/restore', [ArticleController::class, 'restore'])->name('articles.restore');
        Route::resource('articles', ArticleController::class)->except('show');
    });

    if (Studio::separate()) {
        // Old /admin/articles links follow the studio to its own address.
        Route::get(Studio::path(), fn () => redirect()->route('admin.articles.index'))->middleware('studio')->name('studio.home');
        Route::get('admin/articles/{rest?}', fn (Request $request, ?string $rest = null) => redirect(url(Studio::path().'/articles'.($rest ? '/'.$rest : '')).($request->getQueryString() ? '?'.$request->getQueryString() : '')))
            ->where('rest', '.*');
    }

    Route::post('logout', LogoutController::class)->name('logout');
});

// Pages made from scratch in the page builder, at /{path}. A fallback, so it only runs when
// nothing else answers; unknown addresses still get the normal 404.
Route::fallback(BuiltPageController::class)->name('page');
