# RENCANA IMPLEMENTASI — MODUL 08 (API Security)

Branch kerja: `feature/api-security` (dari `main`).
Setiap langkah dijalankan berurutan dan di-commit terpisah dengan pesan Conventional Commits.

## Langkah 1 — Konfigurasi CORS, Sanctum Expiration, Schedule Prune & Environment
- **File**:
  - `config/cors.php` (publikasi dan konfigurasi `CORS_ALLOWED_ORIGINS`, `allowed_methods`, `allowed_headers`, `exposed_headers`, `supports_credentials => false`)
  - `config/sanctum.php` (atur `'expiration' => (int) env('SANCTUM_TOKEN_EXPIRATION_MINUTES', 480)`)
  - `config/scramble.php` (aktifkan `MiddlewareAuthSecurityStrategy`)
  - `.env.example` (tambah `CORS_ALLOWED_ORIGINS` dan `SANCTUM_TOKEN_EXPIRATION_MINUTES`)
  - `routes/console.php` (jadwalkan `sanctum:prune-expired --hours=24` harian)
- **Persyaratan**: R1, R4, R10, R13

## Langkah 2 — Perketat Model `User` (Anti-Mass Assignment & `tokenAbilities()`)
- **File**:
  - `app/Models/User.php` (hapus `'role'` dari `$fillable`, tambah `hasRole(string ...$roles): bool` dan `tokenAbilities(): array`)
  - `app/Services/StoreService.php` (assignment eksplisit `$user->role = UserRole::UmkmAdmin`)
  - `app/Http/Controllers/Web/AuthController.php` (assignment eksplisit `$user->role = UserRole::Customer`)
  - `database/seeders/DatabaseSeeder.php` (assignment eksplisit `$user->role = ...`)
- **Persyaratan**: R3, R8, R11

## Langkah 3 — Pembaruan Auth API (Token Abilities, Expiration, `UserResource`, `device_name`)
- **File**:
  - `app/Http/Requests/Auth/LoginRequest.php` (tambah rule opsional `device_name`)
  - `app/Http/Controllers/Api/V1/AuthController.php` (terbitkan token dengan `$user->tokenAbilities()` dan `expiresAt`, sertakan `expires_at` dan `expires_in` dinamis, pakai `UserResource`, pertahankan pesan error login seragam)
  - `app/Http/Resources/UserResource.php` (pastikan aman tanpa field sensitif)
- **Persyaratan**: R4, R5, R11

## Langkah 4 — Policy, Gate, dan Penutupan Celah BOLA/BFLA
- **File**:
  - `app/Policies/AddressPolicy.php` (baru: `view`, `update`, `delete` dengan `Response::denyAsNotFound()`)
  - `app/Policies/CartItemPolicy.php` (baru: `update`, `delete` dengan `Response::denyAsNotFound()`)
  - `app/Policies/OrderPolicy.php` (pakai `Response::denyAsNotFound()` pada `view`, `cancel`, `pay`, `updateStatus`)
  - `app/Services/OrderService.php` & `app/Services/StockService.php` (tambah `ensureBelongsToStore()` dengan HTTP 404)
  - `app/Http/Controllers/Api/V1/AddressController.php` (ganti `abort_unless` dengan `Gate::authorize()`)
  - `app/Http/Controllers/Api/V1/CartController.php` (ganti `abort_unless` dengan `Gate::authorize()`)
  - `app/Http/Controllers/Api/V1/OrderController.php` (pakai `Gate::authorize('view'|'cancel'|'pay', $order)`)
  - `app/Http/Controllers/Api/V1/MyStoreOrderController.php` (tutup BOLA lintas toko via `ensureBelongsToStore`)
  - `app/Http/Controllers/Api/V1/MyStoreStockController.php` (tutup BOLA lintas toko via `ensureBelongsToStore`)
  - `app/Http/Controllers/Api/V1/MyStoreProductController.php` & `app/Http/Controllers/Api/V1/Admin/StoreController.php` (integrasikan `Gate::authorize` dengan `ProductPolicy`/`StorePolicy`)
  - `app/Http/Requests/Admin/RejectStoreRequest.php`, `app/Http/Requests/Category/StoreCategoryRequest.php`, `app/Http/Requests/Category/UpdateCategoryRequest.php` (`authorize()` lewat `can()`)
- **Persyaratan**: R7, R8

## Langkah 5 — Rate Limiting, Gate, HTTPS, Exception Handler & Route Middleware
- **File**:
  - `app/Providers/AppServiceProvider.php` (daftarkan `AddressPolicy`, `CartItemPolicy`, `Gate::define('manage-categories')`, `Gate::define('manage-platform')`, `RateLimiter::for('api'|'login'|'register'|'store-applications'|'checkout')`, dan `URL::forceScheme('https')` saat produksi)
  - `bootstrap/app.php` (daftarkan alias `abilities` & `ability`, handler `AuthenticationException` 401 `UNAUTHENTICATED`, `ThrottleRequestsException` 429 `TOO_MANY_REQUESTS` sebelum `HttpExceptionInterface` `403`/`404`/`405`)
  - `routes/api.php` (pasang `throttle:api`, `throttle:login`, `throttle:register`, `throttle:store-applications`, `throttle:checkout`, middleware `abilities:`, dan `can:manage-categories`/`can:manage-platform`)
- **Persyaratan**: R7, R9, R11

## Langkah 6 — Feature Test Keamanan & Pembaruan Test Lama
- **File**:
  - `tests/Feature/AuthApiTest.php`, `tests/Feature/OrderFlowTest.php`, `tests/Feature/ProductWeek3ApiTest.php`, `tests/Feature/StoreApplicationTest.php`, `tests/Feature/StoreIsolationTest.php` (perbarui ke `Sanctum::actingAs($user, $user->tokenAbilities())` & ekspektasi `404` untuk BOLA order)
  - `tests/Feature/SecurityApiTest.php` (baru: >= 12 skenario mencakup 401, 403 role, 403 token ability, 404 BOLA lintas user & lintas toko pada order/stock/address/cart, 429 rate limit login & checkout + `Retry-After`, logout revoke + `forgetGuards()`, token expired, mass assignment `role`, anti-enumerasi login, dan preflight CORS)
- **Persyaratan**: R12

## Langkah 7 — Dokumentasi Matriks Hak Akses, Kontrak OpenAPI & Koleksi Postman
- **File**:
  - `README.md` (tambah Matriks Hak Akses endpoint × peran dan bagian keamanan API)
  - `docs/openapi.yaml` (naikkan `info.version` ke `1.4.0`, lengkapi `401`/`403`/`404`/`429`, schema `code`, lolos `redocly lint`)
  - `docs/api.json` (ekspor ulang via `php artisan scramble:export --path=docs/api.json`)
  - `docs/postman/collection.json` (pastikan script token & contoh skenario keamanan tanpa token asli)
- **Persyaratan**: R6, R13

## Langkah 8 — Verifikasi Akhir & Laporan Modul 08
- **File**:
  - `docs/modul-08/LAPORAN.md`
- **Verifikasi**: `php artisan test`, `vendor/bin/pint --dirty --format agent`, `npx redocly lint docs/openapi.yaml`, `php artisan route:list`, uji manual endpoint kunci, dan `git status`.
- **Persyaratan**: R1, R2, R12, R13, R14
