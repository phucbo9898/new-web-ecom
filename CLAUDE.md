# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

E-commerce website for a single store selling electronics/technology products (phones, laptops, tablets, accessories). One Laravel app serves two areas:

- **Shop (user)**: browse/search/filter/compare products, cart, checkout, payment, order history, reviews, warranty lookup by IMEI/serial. Multilingual: Vietnamese (default) and English.
- **Admin** (`/admin`): products, specs/attributes, variants, stock & serials, orders, customers, coupons, reviews, dashboard, staff roles. English UI only (`SetAdminLocale` forces `en`); content is still entered in vi and en.

Built in phases: 1 foundation (done: auth, guards, localization, full schema, seeders) → 2 catalog → 3 cart & orders (COD) → 4 online payments (VNPay, MoMo, Stripe) → 5 coupons, reviews, wishlist, banners → 6 dashboard, exports, staff roles, settings → 7 SEO, performance, deploy. Unbuilt admin screens show as "Soon" in the sidebar.

## Stack

Laravel 13, PHP 8.6 (Sail runtime), Blade + Tailwind CSS 3 + Alpine.js (from Breeze, built with Vite), MySQL 8.4, Redis (cache/queue/session), Mailpit, Pest 5.
Key packages: laravel/breeze (Blade), spatie/laravel-permission, spatie/laravel-medialibrary, spatie/laravel-activitylog, spatie/laravel-translatable, maatwebsite/excel, stripe/stripe-php, laravel-lang/common (dev, translations).

PHP and Composer are **not installed on the host**; run everything through Sail (`./vendor/bin/sail`, or alias `sail`).

## Commands

- Start / stop: `./vendor/bin/sail up -d` / `./vendor/bin/sail stop` — app at <http://localhost>, Mailpit at <http://localhost:8025>
- Reset DB with demo data: `sail artisan migrate:fresh --seed`
- Frontend: `sail npm run dev` (build: `sail npm run build`)
- All tests: `sail artisan test` — single file: `sail artisan test tests/Feature/LocalizationTest.php` — single test: `sail artisan test --filter="redirects guests"`
- Code style: `sail pint`
- Queue worker: `sail artisan queue:work`; scheduler: `sail artisan schedule:work`
- Refresh framework translations (keeps custom keys): `sail artisan lang:update`

Sail's MySQL is published on host port **3307** (`FORWARD_DB_PORT`) because a local MySQL already uses 3306. Tests run against the `testing` database in the Sail MySQL container (see `phpunit.xml`).

Demo accounts (password `password`): admin `admin@techshop.test` (Super Admin), `kho@techshop.test` (Warehouse Staff), `cskh@techshop.test` (Customer Support); customers `customer@techshop.test`, `customer.en@techshop.test`.

## Architecture

- **Two areas, one codebase.** Shop routes: `routes/shop.php` (included per locale by `routes/web.php`), controllers in `app/Http/Controllers/Shop` plus Breeze's `Auth`/`ProfileController`, views in `resources/views/shop` with the Breeze layouts (`layouts/app`, `layouts/guest`, `<x-app-layout>`). Admin routes: `routes/admin.php`, registered in `bootstrap/app.php` with prefix `/admin` and name prefix `admin.`; controllers in `app/Http/Controllers/Admin`, views in `resources/views/admin` using `<x-admin.layout>`.
- **Separate auth guards sharing one session.** Customers use `web` (`users`), staff use `admin` (`admins`, `App\Models\Admin`). Admin logout must not invalidate the session (it would log the customer out too); it only logs out the `admin` guard and rotates the CSRF token. `admin.active` middleware kicks out deactivated staff.
- **Permissions:** spatie roles/permissions on guard `admin` (list in `RolePermissionSeeder`). Protect admin routes with `can:<permission>`; "Super Admin" passes every check via `Gate::before` in `AppServiceProvider`.
- **Localized routing.** Every shop route exists once per locale: `vi` has no URL/name prefix (`/login`, `login`), `en` has `/en/...` and `en.` (`/en/login`, `en.login`). `App\Support\LocalizedUrlGenerator` replaces the URL generator so `route('login')` resolves to the current locale's route — always use plain route names in shop code. Helpers in `app/helpers.php`: `localized_route($name, $locale, $params)`, `current_url_for_locale($locale)` (language switcher/hreflang), `route_is(...)` (use instead of `request()->routeIs()` in shop views), `format_vnd()`. Every route needs an explicit unique name (unnamed routes would all be named `en.`/`admin.` and break `route:cache`).
- **Locale detection:** `SetLocale` (`locale:{code}` middleware) takes the locale from the route group only, and runs before auth (registered in the middleware priority list) so guest redirects go to the right language. It saves the choice to `users.locale` for emails.
- **Translations:** UI strings use `__()` with English source keys in `lang/vi.json` / `lang/en.json`; `app.fallback_locale` is `en` so missing keys show English, never another language. Content columns (names, slugs, descriptions, meta, attribute names/values, banner text) are JSON via `spatie/laravel-translatable` and fall back to `vi` (`Translatable::fallback` in `AppServiceProvider`). Slugs are translated: query with the `whereSlug($slug, $locale)` scope. Pages with translated route parameters must pass `alternateUrls` to `<x-app-layout>` so hreflang/switcher links use the other locale's slug.
- **Catalog model:** `products` → `product_variants` (SKU, price, stock — the only purchasable unit; one is `is_default`). Specs are dynamic: `attributes` (+ `attribute_values` options) are attached to categories via `attribute_category` (`Category::specs()`); product-level specs live in `product_attribute_values`; variant options (storage/color) in `attribute_value_product_variant` (`ProductVariant::options()`). Products with `track_serial` have one `product_serials` row per unit (IMEI); their variant `stock` must equal the count of `in_stock` serials. Serials link to `order_items` when shipped.
- **Orders** snapshot product name, variant, price and shipping address into `orders`/`order_items`, so later catalog edits don't change history. Allowed status transitions are defined in `App\Enums\OrderStatus::allowedTransitions()`; every change is logged in `order_status_histories` (who changed it: Admin, User or null for system). Payment status is separate (`PaymentStatus`). Route key for orders is `code`.
- **Planned (not built yet):** business logic in `app/Services` (CartService, OrderService, CouponService, InventoryService, ReportService) with thin controllers and FormRequests in `app/Http/Requests/{Admin,Shop}`; stock decremented in a DB transaction with `lockForUpdate()`; unpaid online orders cancelled after `payment_expires_at` by a scheduled job; payments via `app/Payments` (`PaymentGateway` interface with Cod/Vnpay/Momo/Stripe drivers resolved by `PaymentManager`) where only the signature-verified, idempotent IPN/webhook marks an order paid (`payments` has a unique `gateway + transaction_id`).
- Money is stored as integers in VND (no floats); language does not change currency. Store settings (shipping fee, thresholds, contact) are key/value rows read via `Setting::get()` (cached; `Setting::set()` clears the cache).
- `Model::shouldBeStrict()` is on outside production: lazy loading, unknown attributes and missing attributes throw — eager-load relations.

## Conventions

- Never hardcode shop UI strings: use `__()` and add every new key to **both** `lang/vi.json` and `lang/en.json`. Admin views are written directly in English (no `__()` keys needed); admin validation messages, enum labels and dates are English because admin routes run with the `en` locale.
- Enum labels (`label()`) go through `__()` too; use `Enum::options()` for selects.
- Code, identifiers and commit messages are in English.
- Credentials for payment gateways come from `.env` via `config/payments.php`; use the sandbox/test modes in development.

## Definition of done (applies to every feature)

A feature is **done only when its test cases are listed and all of them pass**. For each feature:

1. **List the test cases before or while implementing**, and show the list to the user. Cover:
   - the happy path;
   - validation and invalid input;
   - authorization: guest, customer, staff without the permission, and staff with the permission (`can:` checks on admin routes);
   - edge cases: out of stock, inactive or deleted records, limits and boundaries;
   - both locales (`vi` and `/en`) for shop pages, including translated slugs;
   - side effects: DB rows, stock/serials, status history, emails/jobs (`Mail::fake()`, `Queue::fake()`).
2. **Write them as Pest tests**:
   - Feature tests go in `tests/Feature/{Shop,Admin}/...`.
   - Pure logic in services and enums goes in `tests/Unit`.
   - Each test is named after the behaviour it checks.
3. **Run the tests and fix the code until every one passes.**
   - Then run the full suite (`sail artisan test`) to catch regressions, and run `sail pint`.
   - Never weaken or delete a test just to make it pass.
4. **Report the results.** Give the test case list with pass/fail and the final `sail artisan test` result. Name anything that could only be checked manually, such as payment sandboxes or UI look, and say how it was checked.
