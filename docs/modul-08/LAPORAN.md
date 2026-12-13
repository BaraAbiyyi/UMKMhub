# LAPORAN IMPLEMENTASI — MODUL 08 (API Security)

Branch: `feature/api-security`
Tanggal: 2026-12-09
Basis: `main` (`97937fc`)

---

## 1. Ringkasan Perubahan

Implementasi keamanan API untuk **UMKMHub** mengikuti lima lapisan pengamanan pada Modul 08 dan pemetaan risiko OWASP API Security Top 10 (2023):

1. **Autentikasi Token Bearer (Laravel Sanctum)**:
   - Menghapus `'role'` dari `User::$fillable` untuk mencegah *mass assignment* (OWASP API3); assignment peran di `Api\V1\AuthController::register`, `Web\AuthController::register`, `StoreService::register`, dan `DatabaseSeeder` dilakukan secara eksplisit.
   - Menambahkan `User::hasRole()` dan `User::tokenAbilities()` (prinsip *least privilege* untuk `superadmin`, `umkm_admin`, dan `customer`).
   - Memperbarui `AuthController` (`register`, `login`, `logout`, `me`): menerbitkan token dengan `abilities` peran dan masa berlaku eksplisit (`SANCTUM_TOKEN_EXPIRATION_MINUTES=480` di `config/sanctum.php` + argumen `expiresAt`), mendukung `device_name` opsional pada `LoginRequest`/`RegisterRequest`, menggunakan `UserResource` tanpa field sensitif, pesan login gagal seragam (`INVALID_CREDENTIALS`), serta jadwal harian `sanctum:prune-expired --hours=24` di `routes/console.php`.
2. **Otorisasi Berlapis (Token Abilities + Gate + Policy) & Penutupan Celah BOLA/BFLA**:
   - Mendaftarkan alias middleware `abilities` (`CheckAbilities`) dan `ability` (`CheckForAnyAbility`) di `bootstrap/app.php` serta memasangnya di `routes/api.php`.
   - Mendefinisikan `Gate::define('manage-categories')` dan `Gate::define('manage-platform')` di `AppServiceProvider`, serta mengintegrasikan `FormRequest::authorize()` pada `RejectStoreRequest`, `StoreCategoryRequest`, `UpdateCategoryRequest`, dan `UpdateStoreRequest`.
   - Menambahkan `AddressPolicy` dan `CartItemPolicy` serta memperbarui `OrderPolicy` memakai `Response::denyAsNotFound()` (`404`) agar ID milik pengguna lain tidak dapat dipetakan.
   - Menutup dua celah BOLA lintas toko yang ditemukan saat audit: `MyStoreOrderController::updateStatus` (kini memanggil `OrderService::ensureBelongsToStore` + `Gate::authorize('updateStatus', $order)`) dan `MyStoreStockController::update` (kini memanggil `StockService::ensureBelongsToStore`).
   - Memperbaiki dua bug terkait exception yang terungkap oleh test keamanan: `CartEmptyException` (sebelumnya menginstansiasi kelas abstrak `ApiException` → HTTP 500) dan `ProductService::ensureBelongsToStore` (sebelumnya selalu 409 → kini `NotFoundHttpException` 404).
3. **Rate Limiting, CORS, HTTPS & Error Format Seragam**:
   - Mendefinisikan limiter `api` (60/mnt per user/IP), `login` (5/mnt per `email|IP`), `register` (10/mnt per IP), `store-applications` (5/mnt per IP), dan `checkout` (10/mnt per user) di `AppServiceProvider` serta memasang `throttle:` secara eksplisit di `routes/api.php`.
   - Memublikasikan dan membatasi `config/cors.php` menggunakan `CORS_ALLOWED_ORIGINS` dari `.env` (tanpa `*`), header eksplisit, `exposed_headers` (`Location`, `Retry-After`), dan `supports_credentials => false`.
   - Menambahkan `URL::forceScheme('https')` untuk environment produksi dan penyeragaman exception handler di `bootstrap/app.php` (`401 UNAUTHENTICATED`, `429 TOO_MANY_REQUESTS` sebelum `HttpExceptionInterface`, serta `403 FORBIDDEN`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`).
4. **Kontrak OpenAPI, Koleksi Postman & Dokumentasi**:
   - Memperbarui `docs/openapi.yaml` ke versi `1.4.0` dengan `401`/`403`/`404`/`429` + schema `code` + `TooManyRequests` + `device_name`, mengaktifkan `MiddlewareAuthSecurityStrategy` di `config/scramble.php`, dan mengekspor ulang `docs/api.json`.
   - Menambahkan Matriks Hak Akses (RBAC) dan bagian keamanan API di `README.md`, serta memperbarui `docs/postman/collection.json` (`device_name` dan pembersihan token saat logout).

---

## 2. Tabel Persyaratan → Bukti Verifikasi

| ID | Status | Bukti Nyata |
|---|---|---|
| **R1** | ✅ Sudah | Branch `feature/api-security`; `.env.example` memuat `CORS_ALLOWED_ORIGINS` dan `SANCTUM_TOKEN_EXPIRATION_MINUTES`; `git status` memastikan `.env`/token tidak ikut di-commit. |
| **R2** | ✅ Sudah | Tabel Audit OWASP API Top 10 (2023) tercantum lengkap di `docs/modul-08/ANALISIS.md` Bagian 1. |
| **R3** | ✅ Sudah | `app/Models/User.php` (`'role'` di luar `$fillable`, `$hidden` aman, `hashed` cast, `HasApiTokens`, `hasRole()`, `tokenAbilities()`); dibuktikan oleh `SecurityApiTest::test_register_ignores_role_in_request_body_to_prevent_mass_assignment`. |
| **R4** | ✅ Sudah | `app/Http/Controllers/Api/V1/AuthController.php`, `config/sanctum.php`, `routes/console.php`; dibuktikan oleh `SecurityApiTest::test_login_returns_token_with_expiration_abilities_and_no_sensitive_fields`, `test_logout_revokes_only_current_token_and_blocks_reuse`, `test_expired_token_is_rejected_with_401`. |
| **R5** | ✅ Sudah | `AuthController` memakai `UserResource` + pesan error login seragam; dibuktikan oleh `SecurityApiTest::test_login_uses_uniform_error_message_for_unknown_email_and_wrong_password` & `AuthApiTest`. |
| **R6** | ✅ Sudah | Tabel **Matriks Hak Akses (RBAC)** per peran (`Tamu`, `customer`, `umkm_admin`, `superadmin`) ditambahkan ke `README.md`. |
| **R7** | ✅ Sudah | `bootstrap/app.php` (`abilities`/`ability`), `AppServiceProvider` (`manage-categories`, `manage-platform`, 5 Policy), `routes/api.php`, FormRequests; dibuktikan oleh `SecurityApiTest::test_tokens_without_required_ability_are_rejected_with_403` & `test_role_and_gate_prevent_broken_function_level_authorization`. |
| **R8** | ✅ Sudah | `OrderPolicy`, `AddressPolicy`, `CartItemPolicy` (`denyAsNotFound()`), `OrderService::ensureBelongsToStore`, `StockService::ensureBelongsToStore`, `ProductService::ensureBelongsToStore`; dibuktikan oleh `SecurityApiTest::test_buyer_cannot_access_or_modify_other_buyers_resources_returning_404` & `test_store_admin_cannot_mutate_another_stores_order_stock_or_product_via_own_store_route`. |
| **R9** | ✅ Sudah | `AppServiceProvider` (`api`, `login`, `register`, `store-applications`, `checkout`) + `routes/api.php`; dibuktikan oleh `SecurityApiTest::test_sixth_login_attempt_for_same_email_and_ip_is_throttled`, `test_checkout_rate_limit_blocks_eleventh_request_in_a_minute`, dan probe HTTP `curl` (`429`, `Retry-After: 59`, `TOO_MANY_REQUESTS`). |
| **R10** | ✅ Sudah | `config/cors.php` dibatasi via `CORS_ALLOWED_ORIGINS`; dibuktikan oleh `SecurityApiTest::test_cors_allows_configured_origin_and_blocks_unknown_origin`. |
| **R11** | ✅ Sudah | `bootstrap/app.php` exception handlers (`401`/`429`/`403`/`404`/`405` seragam dengan `code`), `URL::forceScheme('https')` di produksi di `AppServiceProvider`, serta perbaikan `CartEmptyException`; dibuktikan oleh `SecurityApiTest` dan probe HTTP `curl`. |
| **R12** | ✅ Sudah | 13 feature test baru di `tests/Feature/SecurityApiTest.php` + 5 file test lama diperbarui (`Sanctum::actingAs`, BOLA order `404`); total **68 test (385 assertions) lulus**. |
| **R13** | ✅ Sudah | `docs/openapi.yaml` (`1.4.0`) lolos `npx redocly lint docs/openapi.yaml` (0 error, 0 warning); `docs/api.json` diekspor via Scramble; `docs/postman/collection.json` valid JSON. |
| **R14** | ⚠️ Manual | Memerlukan push branch `feature/api-security`, pembuatan & review PR oleh anggota kelompok di GitHub, verifikasi GitHub Actions, serta *security review* silang antarkelompok. |

---

## 3. Hasil Pengujian & Verifikasi

- **`php artisan test --compact`**: **68 passed, 0 failed (385 assertions)** — naik dari baseline 55 test.
- **`vendor/bin/pint --test --format agent`**: **passed** (seluruh kode PHP sesuai gaya Laravel Pint).
- **`npx redocly lint docs/openapi.yaml`**: **validated, 0 errors, 0 warnings**.
- **`php artisan scramble:export --path=docs/api.json`**: berhasil diekspor ke `docs/api.json` (`1.4.0`, bearer security scheme).
- **`php artisan route:list --path=api/v1 -v`**: 49 route API terverifikasi memasang `ThrottleRequests:api`, `Authenticate:sanctum`, `EnsureRole`, `Authorize`, `CheckAbilities`, dan limiter spesifik (`login`, `register`, `store-applications`, `checkout`).
- **Uji HTTP `curl` langsung** (pada database SQLite sementara + `CACHE_STORE=database`):
  - Tanpa kredensial (`GET /api/v1/me`) → `401 Unauthorized`, `{"message":"Silakan login terlebih dahulu.","code":"UNAUTHENTICATED"}`.
  - Peran salah (`GET /api/v1/admin/stats` dengan token `customer`) → `403 Forbidden`, `{"message":"Anda tidak memiliki hak akses untuk resource ini.","code":"FORBIDDEN_ROLE_ACCESS"}`.
  - Data toko lain (`PATCH /api/v1/my-stores/1/orders/2/status` dengan token `sari@umkmhub.id`) → `404 Not Found`, `{"message":"Resource tidak ditemukan.","code":"NOT_FOUND"}`.
  - Batas request login terlampaui (percobaan ke-6 `POST /api/v1/auth/login`) → `429 Too Many Requests`, `Retry-After: 59`, `X-RateLimit-Limit: 5`, `X-RateLimit-Remaining: 0`, `{"message":"Terlalu banyak permintaan. Coba lagi nanti.","code":"TOO_MANY_REQUESTS"}`.

---

## 4. Temuan yang Belum Tertutup / Catatan Jujur

1. **Aktivitas Repository & Review Silang (R14)**: Pull request ke `main`, review oleh anggota tim, eksekusi GitHub Actions di remote, *security review* antarkelompok di kelas, dan unggahan tangkapan layar ke LMS belum dapat dijalankan dari lingkungan lokal dan memerlukan tindakan manual dari pengguna/tim.
2. **Pre-existing Scramble Diagnostics**: `php artisan scramble:analyze` melaporkan 9 error `SE001 Schema UnknownType` pada kode dari modul sebelumnya (`MyStoreController::stats`, `OrderController::index`, `ShippingEstimateService`, serta konstruksi array di `AuthController`). Karena hal ini berada di luar cakupan Modul 08 (kontrak resmi berada di `docs/openapi.yaml` yang sudah bersih 0 error & 0 warning di Redocly), file `ShippingEstimateService` dan `MyStoreController::stats` tidak dimodifikasi agar perubahan tetap fokus pada keamanan API.
3. **Perubahan Working Tree Pra-Sesi**: File `boost.json`, `composer.json`, dan `composer.lock` sudah berstatus modified sebelum pengerjaan Modul 08 dimulai dan sengaja tidak diikutsertakan dalam commit `feature/api-security`.

---

## 5. Estimasi Skor terhadap Rubrik Modul 08

| Kriteria (Bobot) | Skor Estimasi | Justifikasi Jujur |
|---|---|---|
| Autentikasi token (20%) | **4 / 4** | Login/register/logout/me Sanctum lengkap, token kedaluwarsa (480 mnt) + jadwal prune, pencabutan hanya token aktif, pesan anti-enumerasi, dan diuji. |
| Otorisasi & RBAC (25%) | **4 / 4** | Matriks RBAC lengkap, 3 lapisan (`abilities:`, `Gate::define`/`can:`, 5 `Policy` dengan `denyAsNotFound()` 404), serta celah BOLA lintas toko pada order & stock ditutup. |
| Rate limit & CORS (15%) | **4 / 4** | 5 limiter terpisah (`api`, `login` email+IP, `register`, `store-applications`, `checkout`), 429 berformat kontrak + `Retry-After`, CORS terbatas lewat `CORS_ALLOWED_ORIGINS`. |
| Perlindungan data (10%) | **4 / 4** | `role` dihapus dari `User::$fillable`, `UserResource` tanpa field sensitif, `URL::forceScheme('https')` di produksi, `.env` tidak ter-commit, variabel didokumentasikan di `.env.example`. |
| Test keamanan (20%) | **4 / 4** | 13 feature test keamanan (`401`, `403`, `404`, `429`, mass assignment, CORS, revoked/expired token) + seluruh 55 test lama diperbarui dan lulus (total 68 test lulus). |
| Kontrak & repository (10%) | **3 / 4** *(4/4 setelah PR+CI)* | `docs/openapi.yaml` (`1.4.0`) lolos `redocly lint` tanpa warning, `docs/api.json` & Postman diperbarui; dikurangi 1 poin sementara karena PR review, GitHub Actions remote, dan *security review* silang masih menunggu tindakan manual. |

**Estimasi nilai saat ini**: `(4×20 + 4×25 + 4×15 + 4×10 + 4×20 + 3×10) / 4 = 390 / 4 = 97.5 / 100` (menjadi **100 / 100** setelah PR di-review, Actions hijau, dan temuan *security review* silang dilampirkan).

---

## 6. Draf Deskripsi Pull Request

**Judul PR**:
`feat(security): implement Sanctum RBAC, token abilities, BOLA protection, rate limiting, and CORS`

**Ringkasan**:
- Menerapkan keamanan API berlapis sesuai Modul 08 (Milestone M4 – Secure API) pada UMKMHub:
  - **Autentikasi Sanctum**: Token membawa `abilities` sesuai peran (`User::tokenAbilities()`), masa berlaku eksplisit (`SANCTUM_TOKEN_EXPIRATION_MINUTES`), jadwal `sanctum:prune-expired`, `UserResource` tanpa field sensitif, dan proteksi mass assignment (`role` dikeluarkan dari `User::$fillable`).
  - **Otorisasi RBAC & Anti-BOLA**: Alias middleware `abilities`/`ability`, `Gate::define` (`manage-categories`, `manage-platform`), `AddressPolicy` & `CartItemPolicy` + `OrderPolicy` dengan `Response::denyAsNotFound()` (404), serta penutupan celah BOLA lintas toko pada endpoint update status pesanan dan stok toko.
  - **Rate Limiting & CORS**: Limiter eksplisit `api`, `login` (`email|IP`), `register`, `store-applications`, dan `checkout`; `config/cors.php` dibatasi via `CORS_ALLOWED_ORIGINS`; handler exception seragam (`401 UNAUTHENTICATED`, `429 TOO_MANY_REQUESTS` + `Retry-After`, `403 FORBIDDEN`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`).
  - **Kontrak & Dokumentasi**: `docs/openapi.yaml` v1.4.0 lolos `redocly lint`, `docs/api.json` diperbarui, Postman collection dan Matriks Hak Akses di `README.md` dilengkapi.

**Checklist PR**:
- [x] Seluruh 68 feature/unit test lulus (`php artisan test`)
- [x] Format kode lolos Laravel Pint (`vendor/bin/pint --test`)
- [x] Kontrak `docs/openapi.yaml` valid tanpa warning (`npx redocly lint docs/openapi.yaml`)
- [x] Tidak ada `.env`, token, atau kredensial yang di-commit
- [ ] Review oleh anggota tim & GitHub Actions hijau
- [ ] Security review silang antarkelompok dicatat di repository pasangan

**Cara Uji**:
1. Salin `.env.example` ke `.env` dan pastikan `CORS_ALLOWED_ORIGINS` & `SANCTUM_TOKEN_EXPIRATION_MINUTES` terisi.
2. Jalankan `php artisan test --compact` → pastikan 68 test lulus.
3. Jalankan `npx redocly lint docs/openapi.yaml` → pastikan 0 error dan 0 warning.
4. Uji manual lewat Postman (`docs/postman/collection.json`) atau `curl`:
   - `GET /api/v1/me` tanpa token → `401 UNAUTHENTICATED`
   - `GET /api/v1/admin/stats` dengan token `customer` → `403 FORBIDDEN_ROLE_ACCESS`
   - `PATCH /api/v1/my-stores/{storeA}/orders/{orderStoreB}/status` dengan token admin toko A → `404 NOT_FOUND`
   - `POST /api/v1/auth/login` 6× berturut-turut dengan email sama → `429 TOO_MANY_REQUESTS` + `Retry-After`
