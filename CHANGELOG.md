# Changelog — UMKMHub API

Semua perubahan penting pada proyek **UMKMHub** dicatat dalam berkas ini.

---

## [Unreleased — Modul 10 / Minggu 11] — 2026-12-14 (Pembuka Milestone M5 — Modular Architecture)

### Arsitektur Modular Monolith & Fitness Function
- Merefaktor 5 modul domain ke `app/Modules/` dengan Service Provider masing-masing di `bootstrap/providers.php` tanpa mengubah satu pun URL endpoint `/api/v1/*`, middleware, maupun kontrak OpenAPI `1.5.0`:
  - **`Calendar`** (`app/Modules/Calendar`): kontrak `HolidayCalendar`, DTO readonly `HolidayDateStatus`, adapter `HolidayClient`.
  - **`Shipping`** (`app/Modules/Shipping`): kontrak `ShippingEstimator`, DTO readonly `ShippingEstimate`, bergantung pada kontrak `HolidayCalendar` (bukan kelas konkret), rute `/api/v1/shipping/estimate`.
  - **`Catalog`** (`app/Modules/Catalog`): kontrak `ProductCatalog`, port DIP `ProductUsageChecker`, DTO readonly `ProductSummary`, model (`Category`, `Product`, `Stock`), policy (`ProductPolicy`), 5 file migrasi, dan rute katalog/stok.
  - **`Order`** (`app/Modules/Order`): model (`Cart`, `CartItem`, `Order`, `OrderItem`, `Payment`), policy (`OrderPolicy`, `CartItemPolicy`), 5 file migrasi, `OrderService` & `CartService` mengonsumsi `ProductCatalog` (tanpa mengimpor Model `Product`/`Stock`), serta event domain primitif `OrderStatusChanged` (`ShouldDispatchAfterCommit`).
  - **`Notification`** (`app/Modules/Notification`): listener `RecordOrderStatusNotification` terdaftar eksplisit melalui `Event::listen` di `NotificationServiceProvider` sebagai fondasi queue asinkron Minggu 12.
- Menambahkan *fitness function* `tests/Unit/ModuleBoundaryTest.php` (menegakkan batas API publik `Contracts`/`Data`/`Events`, grouped use, FQCN inline, aturan arah asiklik, dan larangan Model Eloquent pada event) serta `tests/Feature/ModularArchitectureTest.php`.
- Menambahkan job `architecture-test` ke `.github/workflows/api-tests.yml` agar pelanggaran batas modul gagal otomatis di CI.
- Mendokumentasikan arsitektur sistem secara lengkap pada `docs/architecture/` (diagram C4 Level 1–3 + rancangan alternatif microservices dalam `.mmd` & `.png`, daftar 6 komponen tambahan, 8 fallacies, dan rencana *Strangler Fig*), `docs/adr/001-modular-monolith.md` (Matriks Keputusan & evaluasi 9 atribut kualitas), serta Bagian Arsitektur di `README.md`.

---

## [1.5.0] — 2026-12-14 (Milestone M4 — Secure & Tested API)

### Keamanan API (Modul 08 / Minggu 9)
- Menerapkan autentikasi Bearer token Laravel Sanctum dengan *abilities* berbasis peran (`User::tokenAbilities()`), masa berlaku eksplisit (`SANCTUM_TOKEN_EXPIRATION_MINUTES`), dan jadwal pembersihan token kedaluwarsa (`sanctum:prune-expired`).
- Menerapkan otorisasi berlapis (middleware `role:` + `abilities:`/`ability:`, `Gate::define` `manage-categories` & `manage-platform`, serta `Policy` dengan `Response::denyAsNotFound()` 404 untuk mencegah enumerasi BOLA).
- Menutup celah BOLA lintas toko pada pembaruan status pesanan dan stok, serta menghapus `'role'` dari `User::$fillable`.
- Menambahkan rate limiting terpisah (`api`, `login`, `register`, `store-applications`, `checkout`), pembatasan CORS via `CORS_ALLOWED_ORIGINS`, dan format error keamanan seragam (`UNAUTHENTICATED`, `FORBIDDEN`, `NOT_FOUND`, `METHOD_NOT_ALLOWED`, `TOO_MANY_REQUESTS` + `Retry-After`).

### Pengujian Otomatis, Mocking, Contract Testing & CI (Modul 09 / Minggu 10)
- Menambahkan feature test lanjutan:
  - `tests/Feature/ProductValidationTest.php`: uji validasi `#[DataProvider]` (EP & BVA) pada pembuatan produk toko.
  - `tests/Feature/HolidayClientResilienceTest.php`: uji ketahanan adapter eksternal memakai `Http::preventStrayRequests()`, `Http::sequence()`, `Sleep::fake()`, `Sleep::assertSleptTimes()`, `Http::failedConnection()`, `Log::shouldReceive()`, `Http::assertSent()`, dan cache hit.
  - `tests/Feature/ShippingAndOrderMockTest.php`: isolasi logika bisnis memakai `$this->mock(HolidayClient::class)` dan `$this->travelTo()`.
  - `tests/Feature/ApiContractTest.php`: contract test memakai `assertExactJsonStructure()` dan `AssertableJson` untuk resource utama dan respons error (`401`, `403`, `404`, `422`, `429`).
- Menyusun Postman collection otomatis di `postman/umkmhub.postman_collection.json` (`01 Auth`, `02 Alur Bisnis`, `03 Validasi (data-driven)`, `04 Keamanan (langsung ke server)`), `postman/local.postman_environment.json`, `postman/ci.postman_environment.json`, dan `postman/validasi-produk.json` tanpa rahasia/password tersimpan.
- Memperbarui `DatabaseSeeder` untuk membaca `DEMO_PASSWORD` dari `config('umkmhub.demo_password')` serta menghapus password hardcoded dari `docs/postman/collection.json`.
- Menyelaraskan kontrak `docs/openapi.yaml` ke versi `1.5.0` (perbaikan skema `UserResource`/`StoreResource` dan `OrderResource.shipping_address`, penambahan `additionalProperties: false`, serta respons `409` & `422` domain), lolos `redocly lint` tanpa warning dan lolos Stoplight Prism proxy `--errors` tanpa `sl-violations`.
- Menambahkan workflow CI `.github/workflows/api-tests.yml` (job `contract-lint`, `phpunit --coverage --min=70` dengan PCOV, dan `newman` via Prism proxy + unggah artefak JUnit XML).
- Memperbarui `README.md` bagian Testing dengan perintah verifikasi lengkap, Matriks Cakupan `Endpoint × Status Code`, dan Tabel Metrik Terakhir.

---

## [1.1.0] — 2026-11-08 (Milestone M3 — Core API & Web UI)
- Rilis dasar arsitektur berlapis UMKMHub, manajemen produk/stok OCC, alur keranjang & checkout atomik, pembayaran simulasi, integrasi `HolidayClient` + endpoint `/api/v1/shipping/estimate`, serta desain ulang antarmuka marketplace.
