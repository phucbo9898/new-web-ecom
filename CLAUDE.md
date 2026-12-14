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

Warranty lookup demo units (seeded, sold without orders): `356938035643809` (iPhone 16 Pro Max, under warranty), `C02XG0FDJGH5` (MacBook Air, about a month left), `352911098765433` (Galaxy S25 Ultra, expired), `354802103456787` (Xiaomi 15, returned). Valid IMEIs for tests can be made with `Imei::withCheckDigit()`.

## Architecture

- **Two areas, one codebase.** Shop routes: `routes/shop.php` (included per locale by `routes/web.php`), controllers in `app/Http/Controllers/Shop` plus Breeze's `Auth`/`ProfileController`, views in `resources/views/shop` with the Breeze layouts (`layouts/app`, `layouts/guest`, `<x-app-layout>`). Admin routes: `routes/admin.php`, registered in `bootstrap/app.php` with prefix `/admin` and name prefix `admin.`; controllers in `app/Http/Controllers/Admin`, views in `resources/views/admin` using `<x-admin.layout>`.
- **Separate auth guards sharing one session.** Customers use `web` (`users`), staff use `admin` (`admins`, `App\Models\Admin`). Admin logout must not invalidate the session (it would log the customer out too); it only logs out the `admin` guard and rotates the CSRF token. `admin.active` middleware kicks out deactivated staff.
- **Permissions:** spatie roles/permissions on guard `admin` (list in `RolePermissionSeeder`). Protect admin routes with `can:<permission>`; "Super Admin" passes every check via `Gate::before` in `AppServiceProvider`.
- **Localized routing.** Every shop route exists once per locale: `vi` has no URL/name prefix (`/login`, `login`), `en` has `/en/...` and `en.` (`/en/login`, `en.login`). `App\Support\LocalizedUrlGenerator` replaces the URL generator so `route('login')` resolves to the current locale's route — always use plain route names in shop code. Helpers in `app/helpers.php`: `localized_route($name, $locale, $params)`, `current_url_for_locale($locale)` (language switcher/hreflang), `route_is(...)` (use instead of `request()->routeIs()` in shop views), `format_vnd()`. Every route needs an explicit unique name (unnamed routes would all be named `en.`/`admin.` and break `route:cache`).
- **Locale detection:** `SetLocale` (`locale:{code}` middleware) takes the locale from the route group only, and runs before auth (registered in the middleware priority list) so guest redirects go to the right language. It saves the choice to `users.locale` for emails.
- **Translations:** UI strings use `__()` with English source keys in `lang/vi.json` / `lang/en.json`; `app.fallback_locale` is `en` so missing keys show English, never another language. Content columns (names, slugs, descriptions, meta, attribute names/values, banner text) are JSON via `spatie/laravel-translatable` and fall back to `vi` (`Translatable::fallback` in `AppServiceProvider`). Slugs are translated: query with the `whereSlug($slug, $locale)` scope. Pages with translated route parameters must pass `alternateUrls` to `<x-app-layout>` so hreflang/switcher links use the other locale's slug.
- **Catalog model:** `products` → `product_variants` (SKU, price, stock — the only purchasable unit; one is `is_default`). Specs are dynamic: `attributes` (+ `attribute_values` options) are attached to categories via `attribute_category` (`Category::specs()`); product-level specs live in `product_attribute_values`; variant options (storage/color) in `attribute_value_product_variant` (`ProductVariant::options()`). Products with `track_serial` have one `product_serials` row per unit (IMEI); their variant `stock` must equal the count of `in_stock` serials. Serials link to `order_items` when shipped.
- **Shop listings** (`/products`, `/search`, `/category/{slug}`) share one view and `App\Services\ProductListingService`; query-string filters are parsed leniently by `App\Support\ProductFilters` (bad values are dropped, never a 422), sort orders are `App\Enums\ProductSort`. What the shop shows is `Product::visible()` (active, has an active variant, category and all its parents active — `Category::visibleIds()`); load cards with `Product::withCardData()`. The listed price is the cheapest active variant (`cheapestVariant`), and price filters/sorting use the same value. Spec filters exist only on category pages: the category's `is_filterable` select attributes, matching product specs or active variant options.
- **Product page** (`/product/{slug}`, `products.show`): `App\Services\ProductDetailService` builds it; `?variant=<id>` preselects an active variant (bad values fall back to the default, then the cheapest), and the Alpine picker keeps that parameter in the URL. A slug of the other locale 301-redirects. The buy box posts to `cart.store`: "Add to cart" goes through `$store.cart` (fetch), "Buy now" (`buy_now=1`) is a normal post that redirects to the cart.
- **Compare** (`/compare`, `compare.*`): `App\Services\CompareService` keeps up to 3 product ids of one category in the session (guests too, survives a language switch); hidden/deleted products are dropped on read. Add/remove/clear answer JSON to the Alpine store `$store.compare` (`resources/js/compare.js`, seeded by `<x-shop.compare-bar>` in `layouts/app`) and redirect back with a `compare_message` flash to plain forms. Use `<x-shop.compare-button :product>` for buttons. A product of another category is refused (422, `other_category`); `replace=1` starts a new list with it. The table rows (overview, variant options, specs in the category's order) come from `CompareService::rows()`; rows nobody has a value for are left out. Empty slots (compare page and bar) open `<x-shop.compare-picker>`, which searches `GET /compare/suggestions?q=` (`CompareService::suggestions()`: same category, not listed, shop-search matching, closest price first); on the compare page an add reloads the server-rendered table. The page never scrolls sideways: always 3 equal grid columns, property names sit above the values on small screens and in a left label column from `lg`; prices live only in the product header (lowest one badged), and a compact header sticks to the top on scroll.
- **Warranty lookup** (`/warranty?imei=`, route `warranty`, public): `App\Services\WarrantyService` normalizes the input (drops spaces/dashes/dots, uppercases), finds the `product_serials` row and returns `App\Enums\WarrantyStatus` (active/expired/none/not activated/void) with dates. The end date is `warranty_expires_at`, else `sold_at` + the order item's `warranty_months` (else the product's). It never shows the order, customer or serial note; lookups are limited to `WarrantyController::MAX_LOOKUPS_PER_MINUTE` per IP. Phase 3 must set `sold_at` and `warranty_expires_at` when a serial ships.
- **Cart** (`/cart`, `cart.*`): `App\Services\CartService`. Customers have one cart on `user_id`; a guest's cart id is kept in the session (`cart_id`) and `App\Listeners\MergeGuestCart` merges it into the customer's cart on login/registration (`web` guard only; quantities added up and capped). Quantities are capped by stock and `CartService::MAX_PER_ITEM` (results in `App\Enums\CartResult`, messages in `App\Support\CartOutcome`); stock is not reserved until checkout. The cart page uses `App\Support\CartLine` (current variant price); a line whose product is hidden, sold out or short of stock is flagged, left out of the totals and blocks checkout. Shipping is `App\Support\ShippingFee` (flat `shipping_fee`, free from `free_shipping_threshold`). Changes answer JSON to `$store.cart` (`resources/js/cart.js`, toast `<x-shop.cart-toast>`) and redirect with a `cart_message` flash to plain forms. Guest carts untouched for 30 days are pruned by the scheduled `model:prune`.
- **Account area** pages use `<x-shop.account-layout :title>` (account menu on the left). **Address book** (`/account/addresses`, `addresses.*`, auth): `App\Services\AddressService` keeps exactly one default per customer (first address becomes it; deleting it promotes the newest), max `AddressService::MAX_PER_USER`. Addresses follow the 2025 two-level system: province from `App\Support\Provinces::ALL` (34), ward typed in, no district (legacy `district` values are shown and cleared on edit). Phones go through `App\Support\Phone` (normalize `+84`/spaces to `0…`, validate VN mobile/landline). `<x-shop.address-fields>` renders the fields for both the address book and checkout (`AddressRequest` rules).
- **Checkout** (`/checkout`, `checkout.*`, COD only for now): `CheckoutController` → `App\Services\CheckoutService` → `App\Services\OrderService::placeCodOrder()`. In one transaction the cart's variants are locked (`lockForUpdate`, id order), re-checked (visible, active, enough stock) and decremented; serial-tracked units are set `reserved` and linked to the order item (stock recounted via `InventoryService::syncStock`; `sold_at` is set later, on shipping). Problems throw `App\Exceptions\CheckoutException` (back to the cart, or back to checkout when the total differs from the posted `expected_total`). The order email `App\Mail\OrderPlaced` is queued in the order's locale. Customers pick a saved address or type a new one (`save_address`). Guests give an email that must not belong to an account (else: log in); with `create_account` (ticked by default) a user with a **null password**, unverified and never logged in, is created with the address as default. The order email then carries a signed 7-day link to `password.setup` (`SetPasswordController`); setting it — or a normal password reset (`ClaimGuestOrders` listener) — marks the email verified and attaches guest orders with that email (`GuestAccountService::claim`). The thank-you page (`checkout.complete`) opens from a signed link (`App\Support\OrderLinks`) or for the order's customer. Guest orders are limited to `CheckoutController::MAX_GUEST_ORDERS_PER_HOUR` per IP.
- **Customer orders** (`/account/orders`, `orders.*`, auth): `OrderController` + `App\Services\CustomerOrderService` (list with `?status=` tabs, find by code scoped to the customer — another's order is 404, reorder). Cancelling goes through `OrderService::cancel($order, $by, $reason, byCustomer:)`: order row locked and status re-checked (customers: `isCancellableByCustomer()`, i.e. pending only), units put back (reserved serials → `in_stock` + `syncStock`, other lines `increment('stock')`), `cancelled_at`, history logged. `cancel_reason` stores an `App\Enums\CancelReason` value or the customer's own words for "other"; show it with `Order::cancelReasonLabel()`. Status badges: `<x-shop.order-status :status>`.
- **Orders** snapshot product name, variant, price and shipping address into `orders`/`order_items`, so later catalog edits don't change history. Allowed status transitions are defined in `App\Enums\OrderStatus::allowedTransitions()`; every change is logged in `order_status_histories` (who changed it: Admin, User or null for system). Payment status is separate (`PaymentStatus`). Route key for orders is `code`.
- **Planned (not built yet):** business logic in `app/Services` (CouponService, ReportService; CartService, OrderService, InventoryService exist) with thin controllers and FormRequests in `app/Http/Requests/{Admin,Shop}`; unpaid online orders cancelled after `payment_expires_at` by a scheduled job; payments via `app/Payments` (`PaymentGateway` interface with Cod/Vnpay/Momo/Stripe drivers resolved by `PaymentManager`) where only the signature-verified, idempotent IPN/webhook marks an order paid (`payments` has a unique `gateway + transaction_id`).
- Money is stored as integers in VND (no floats); language does not change currency. Store settings (shipping fee, thresholds, contact) are key/value rows read via `Setting::get()` (cached; `Setting::set()` clears the cache).
- `Model::shouldBeStrict()` is on outside production: lazy loading, unknown attributes and missing attributes throw — eager-load relations.

## Conventions

- Never hardcode shop UI strings: use `__()` and add every new key to **both** `lang/vi.json` and `lang/en.json`. Admin views are written directly in English (no `__()` keys needed); admin validation messages, enum labels and dates are English because admin routes run with the `en` locale.
- Enum labels (`label()`) go through `__()` too; use `Enum::options()` for selects.
- Code, identifiers and commit messages are in English.
- Credentials for payment gateways come from `.env` via `config/payments.php`; use the sandbox/test modes in development.

## Gotchas (lessons learned)

- **Uploaded images 404 without the storage link.** Media files live on the `public` disk (`storage/app/public`) and are served from `/storage/...` through the `public/storage` symlink, which is gitignored. On a fresh clone run `sail artisan storage:link` (part of `composer setup`), or from the host `ln -s ../storage/app/public public/storage` (`storage:link --relative` needs symfony/filesystem, which isn't installed). Pest uses `Storage::fake()`, so tests never catch a missing link — after touching uploads, upload a real file in the browser and check the image URL returns 200.
- **New Tailwind classes need a build.** No Vite dev server runs by default, so classes added to Blade views don't exist until `sail npm run build` (or `sail npm run dev` is running).
- **Screenshots/E2E over http, not `file://`.** Opened as a file, the Vite module is blocked by CORS and Alpine never runs (no previews, `x-cloak` content stays hidden). Copy the HTML into `public/` temporarily, load it from `http://localhost`, then delete it.
- **Chosen files are lost when validation fails.** Browsers can't refill `<input type="file">` after a redirect, so the admin must pick images again; the forms say so. Previews are client-side only (`URL.createObjectURL`); the server still validates type and size.
- **Product images upload through a hidden input.** The visible picker in `admin/products/form` adds files to Alpine state and copies them into the hidden `images[]` input with `DataTransfer`, so previews can be removed one by one before saving.
- **Turning on IMEI tracking takes two saves.** A variant's stock must be 0 before `track_serial` is switched on (stock then comes from in-stock serials); the form shows "Set the stock of these variants to 0 before turning on IMEI tracking…".
- **Factory IMEIs are random digits** (`35` + 13 digits), so most fail the Luhn check that the admin "Add IMEIs" form applies to 15-digit numbers (`App\Support\Imei`). Don't paste them into that form or use them in tests of it; a valid sample is `353918053785826`.
- **Product descriptions are stored as HTML.** Render them in the shop only through `App\Support\Html::sanitize()` (symfony/html-sanitizer allowlist), never raw `{!! !!}`; style them with the `.rich-text` class (no typography plugin).
- **MySQL JSON columns don't keep key order.** Compare translated arrays with `toEqual`, not `toBe`.
- **Alpine only runs inside an `x-data` element.** A component placed at the top level (toast, modal) needs its own `x-data`, or its `x-show`/`x-cloak` stays hidden. Inside an `x-data` method, `this.$el` is the element that fired the event, not the component root: use `this.$root`.
- **Signed pages break the language switcher.** A signed URL (`checkout.complete`, `password.setup`) changes path per locale, so its signature doesn't carry over: pass signed `alternateUrls` for every locale (`OrderLinks::orderAlternates()`; `<x-guest-layout :alternate-urls>`), keeping the original `expires`. Build them with `Localizable::withLocale()` — `URL::signedRoute()` resolves names in the *current* locale.
- **Cleaning up test orders by hand:** deleting an order nulls `product_serials.order_item_id` but leaves the serials `reserved`. Set them back to `in_stock` and run `InventoryService::syncStock()`; don't add the quantity to `stock` by hand.
- **Strict models.** `Model::shouldBeStrict()` throws on lazy loading; eager-load in controllers, including on the edit forms' Alpine state.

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
