# ANALISIS GAP & KEPUTUSAN DESAIN — MODUL 09 (UMKMHub)

## 1. Status Awal (Baseline Recon)

- **Branch Kerja**: `feature/api-testing` (dibuat dari `origin/main` commit `266fa76`, karena branch `main` lokal tertinggal 1 commit di `97937fc`).
- **Stack Terpasang**: PHP `8.5.6`, Laravel `13.40.0`, Laravel Sanctum `^4.0`, Dedoc Scramble `^0.13.52`, PHPUnit `12.5.43`, Laravel Pint `^1.27`, Redocly CLI `^2.71.0` (`node_modules`), Newman `6.2.3` (`npx`), Stoplight Prism CLI `5.15.11` (`npx`).
- **Baseline Test**: `68` test lulus (`385` assertions, durasi `5.89s`), `0` gagal.
- **Baseline Lint Kontrak**: `redocly lint docs/openapi.yaml` valid (`0` error, `0` warning), versi `1.4.0`.
- **Ekstensi Coverage Lokal**: `php -m` menunjukkan `xdebug` dan `pcov` belum terpasang pada PHP 8.5.6 lokal (harus ditegakkan melalui `coverage: pcov` di GitHub Actions).

---

## 2. Gap Analysis per Persyaratan Wajib (R1–R11)

| ID | Persyaratan Modul 09 | Status | Bukti Saat Ini (`file:baris`) | Tindakan |
|---|---|---|---|---|
| **R1** | Branch `feature/api-testing`, bebas rahasia di repo/collection/env, seeder membaca password demo dari `.env` (`DEMO_PASSWORD`) | **Sebagian** | Branch `feature/api-testing` baru dibuat dari `origin/main`; `docs/postman/collection.json:45` masih memuat `"password": "password123"`; `DatabaseSeeder.php:34,65,88,111,223` hardcode `Hash::make('password123')`; `.env.example` belum mencatat `DEMO_PASSWORD`. | Tambah `demo_password` di `config/umkmhub.php`, pakai di `DatabaseSeeder.php`, catat `DEMO_PASSWORD=` (kosong) di `.env.example`, dan hapus password hardcoded dari artefak Postman. |
| **R2** | Rancangan kasus uji (EP, BVA, Transisi Status, >= 2 negatif per sukses) & Matriks Cakupan `Endpoint × Status Code` di `README.md` | **Belum** | `README.md:438-498` hanya berisi daftar perintah dan file test; belum ada matriks cakupan `Endpoint × Status Code` (`P`/`F`/`–`) maupun ringkasan teknik EP/BVA/Transisi Status. | Susun rancangan EP/BVA/Transisi Status di `ANALISIS.md` dan tambahkan Matriks Cakupan `Endpoint × Status Code` untuk endpoint inti di `README.md` bagian Testing. |
| **R3** | Postman collection otomatis di `postman/` (>= 15 request, >= 4 folder, >= 25 assertion, Bearer `{{token}}`, auto-login, assertion global, >= 1 JSON Schema, >= 1 data-driven) | **Belum** | Folder `postman/` belum ada. `docs/postman/collection.json` berisi 47 request eksplorasi manual tanpa pre-request auto-login, tanpa script assertion terstruktur >= 25, tanpa JSON Schema, dan tanpa folder data-driven. | Buat `postman/umkmhub.postman_collection.json` (4+ folder: `01 Auth`, `02 Alur Bisnis`, `03 Validasi (data-driven)`, `04 Keamanan (langsung ke server)` dengan >= 16 request, >= 30 assertion, auto-login, chaining, tanggal dinamis, JSON Schema) + `postman/validasi-produk-stok.json`. |
| **R4** | Environment `local` & `ci` bersih tanpa password/token + lulus Newman dari DB baru di-seed dengan output JUnit | **Belum** | Belum ada `postman/local.postman_environment.json` dan `postman/ci.postman_environment.json`. | Buat kedua file environment (`password` kosong bertipe `secret`), jalankan dan verifikasi `npx newman@6` dari DB hasil `migrate:fresh --seed` hingga `0` failed dan hasilkan XML JUnit. |
| **R5** | Feature test berbasis `#[DataProvider]` (>= 5 aturan validasi, closure mutator, cek `422` + error field + tanpa efek samping DB) | **Belum** | Seluruh test di `tests/Feature/` belum menggunakan `#[DataProvider]`. | Buat `tests/Feature/ProductAndCheckoutValidationTest.php` (atau per domain inti) dengan `#[DataProvider]` >= 5 kasus validasi memakai closure mutator, `assertUnprocessable()`, `assertJsonValidationErrorFor()`, dan `assertDatabaseCount()`. |
| **R6** | Feature test ketahanan API eksternal (`Http::preventStrayRequests`, `Http::sequence`, `Sleep::fake`, `Sleep::assertSleptTimes`, `Http::failedConnection`, `Log::shouldReceive`, `Http::assertSent`, cache hit) + `$this->mock()` & `$this->travelTo()` | **Sebagian** | `HolidayClientTest.php:1-86` sudah memakai `Http::preventStrayRequests()`, `Http::fake()`, `Http::sequence()`, dan cache hit, tetapi belum memakai `Sleep::fake()`, `Sleep::assertSleptTimes()`, `Http::failedConnection()`, `Log::shouldReceive()`, `Http::assertSent()`, `$this->mock()`, maupun `$this->travelTo()`. | Buat `tests/Feature/HolidayClientResilienceTest.php` (retry dengan `Sleep::fake()`, `failedConnection` + `Log::shouldReceive`, `Http::assertSent` URL/method/header, cache hit) dan `tests/Feature/ShippingAndOrderMockTest.php` (`$this->mock(HolidayClient::class)` + `$this->travelTo()` untuk estimasi kirim dan kedaluwarsa order). |
| **R7** | Contract testing 3 lapis: `docs/openapi.yaml` (`additionalProperties: false`, error responses lengkap, bebas defect schema, lolos lint), `assertExactJsonStructure` + `AssertableJson`, dan Prism proxy (`--errors`) 0 `sl-violations` | **Sebagian** | `docs/openapi.yaml:4` versi `1.4.0` lolos lint, tetapi: (a) line 287 & 399 merujuk `#/components/schemas/Store` (bukan `StoreResource`); (b) line 3464 `OrderResource.shipping_address` bertipe `array` padahal aktualnya JSON `object`; (c) schema resource inti belum memakai `additionalProperties: false`; (d) endpoint checkout/stock belum mendokumentasikan `409`; (e) belum ada `ContractTest` dengan `assertExactJsonStructure`; (f) belum diuji lewat Prism proxy. | Perbaiki `docs/openapi.yaml` (bump ke `1.5.0`, perbaiki `StoreResource` ref & `shipping_address`, tambah `409` & `additionalProperties: false`), perbarui `config/scramble.php` & `docs/api.json`, buat `tests/Feature/ApiContractTest.php`, dan uji alur bisnis Newman melalui Prism proxy `--errors` hingga 0 `sl-violations`. |
| **R8** | Total >= 30 test PHPUnit lulus 100% + `--coverage --min=70` | **Sebagian** | Baseline 68 test sudah > 30 dan lulus 100%, namun belum ada eksekusi `--coverage --min=70` (CI belum dikonfigurasi dengan PCOV). | Pertahankan seluruh 68 test lama + tambah test baru (~85+ total test), tegakkan `--coverage --min=70` pada job `phpunit` di CI. |
| **R9** | Workflow `.github/workflows/api-tests.yml` (3 job: `contract-lint`, `phpunit --coverage --min=70`, `newman` via Prism proxy + 2 langkah langsung ke server + upload artefak JUnit) | **Belum** | Hanya ada `.github/workflows/laravel.yml` yang menjalankan `php artisan test` biasa tanpa lint kontrak, coverage, Prism, maupun Newman. | Buat `.github/workflows/api-tests.yml` sesuai struktur 3 job berurutan (`needs: [contract-lint, phpunit]`) dan upload artefak `if: always()`. |
| **R10** | `README.md` bagian Testing (perintah lengkap, variabel env wajib, Matriks Cakupan, Tabel Metrik Terakhir) & `CHANGELOG.md` | **Sebagian** | `README.md:438-498` belum memuat perintah Newman/Prism/Redocly/`--coverage --min=70`, Matriks Cakupan, maupun Tabel Metrik; `CHANGELOG.md` belum ada di root. | Perbarui `README.md` bagian Testing dengan data metrik nyata dan buat `CHANGELOG.md`. |
| **R11** | Peer testing antarkelompok, regression test tindak lanjut, PR & tag rilis | **Belum (Manual)** | Membutuhkan pasangan kelompok, GitHub Actions remote, PR review, dan git tag setelah merge. | Siapkan checklist/template peer testing & draf PR di `docs/modul-09/LAPORAN.md` untuk aksi manual user. |

---

## 3. Rancangan Kasus Uji (EP, BVA & Transisi Status) — Persyaratan R2

Dipilih 4 endpoint inti UMKMHub yang merepresentasikan autentikasi, alur bisnis pesanan + OCC stok, serta integrasi eksternal:

### 3.1 Partisi Ekuivalen (EP) & Analisis Nilai Batas (BVA)

1. **`POST /api/v1/my-stores/{store}/products`** (`StoreMyProductRequest`):
   - `name` (`required|string|max:150`): tidak ada (`422`), 150 karakter (`201` batas atas valid), 151 karakter (`422` batas atas tidak valid).
   - `price` (`required|integer|min:0`): `-1` (`422` batas bawah tidak valid), `0` (`201` batas bawah valid), non-integer (`422`).
   - `category_id` (`required|integer|exists:categories,id`): tidak ada / ID tidak ditemukan (`422`).
2. **`PATCH /api/v1/my-stores/{store}/stocks/{stock}`** (`UpdateStockRequest`):
   - `quantity` (`required|integer|min:0`): `-1` (`422`), `0` (`200` batas bawah valid).
   - `version` (OCC): `version` sesuai DB (`200`), `version` usang (`409 STOK_VERSION_MISMATCH`).
3. **`GET /api/v1/shipping/estimate`** (`EstimateShippingRequest`):
   - `city` (`sometimes|string|max:100`): kosong/opsional (`200`), 100 karakter (`200`), 101 karakter (`422`).
   - `order_date` (`sometimes|date|date_format:Y-m-d`): format valid `YYYY-MM-DD` (`200`), format salah `29-11-2026` (`422`).
4. **Rate Limit Login (`POST /api/v1/auth/login`)**:
   - BVA batas `5/menit` per `email + IP`: percobaan ke-5 kredensial salah (`401`), percobaan ke-6 (`429 TOO_MANY_REQUESTS` + `Retry-After`).

### 3.2 Pengujian Transisi Status (`OrderStatus`)
- Alur sah: `pending_payment` → `paid` (`simulate-payment` `success` -> `200`), `paid` → `processing` → `shipped` → `completed` (`PATCH /my-stores/{store}/orders/{order}/status` -> `200`), `pending_payment`/`paid` → `cancelled` (`POST /orders/{order}/cancel` -> `200`).
- Transisi terlarang: `paid` → `completed` langsung (melompati `processing`/`shipped` -> `422 INVALID_STATUS_TRANSITION`), `cancelled` → `processing` (`422 INVALID_STATUS_TRANSITION`), `simulate-payment` pada order yang sudah `paid`/`cancelled` (`422 INVALID_STATUS_TRANSITION`).

---

## 4. Keputusan Desain & Penanganan Ketidakkonsistenan Modul

1. **Basis Branch (`origin/main` vs `main` lokal)**:
   - `main` lokal tertinggal di `97937fc` (Modul 07), sedangkan `origin/main` berada di `266fa76` (hasil merge PR `feature/api-security` Modul 08).
   - **Keputusan**: Branch `feature/api-testing` dibuat dari `origin/main` (`266fa76`) agar seluruh fitur keamanan Modul 08 (Sanctum abilities, RBAC, BOLA 404, rate limiting, CORS, dan 68 baseline test) menjadi fondasi langsung Modul 09.
2. **Penyesuaian Versi Rilis (`1.5.0` vs `1.2.0`)**:
   - Modul 09 menyebut `docs/openapi.yaml` versi `1.2.0` dan tag `v1.2.0` berdasarkan contoh studi kasus yang sebelumnya di `v1.1.0`. Namun UMKMHub sudah berada di `docs/openapi.yaml` versi `1.4.0` (dari Modul 08).
   - **Keputusan**: Naikkan `docs/openapi.yaml` dan `config/scramble.php` secara konsisten ke `1.5.0`, catat entri `1.5.0` di `CHANGELOG.md` (menjelaskan cakupan Modul 08 & Modul 09 penutup Milestone M4), dan rekomendasikan tag rilis `v1.5.0` (ekuivalen target rilis Milestone M4 di modul).
3. **Target `$this->mock()` + `$this->travelTo()`**:
   - Di contoh modul, `BookingController` memanggil `HolidayClient` saat membuat booking. Di UMKMHub, `HolidayClient` dipanggil oleh `ShippingEstimateService` pada `GET /api/v1/shipping/estimate`, sedangkan batas waktu pembayaran pesanan (`expires_at`) dipengaruhi waktu sekarang pada `OrderService`.
   - **Keputusan**: Gunakan `$this->mock(HolidayClient::class, ...)` + `$this->travelTo(...)` pada `GET /api/v1/shipping/estimate` (uji tanggal default dari waktu beku dan pergeseran hari libur tanpa HTTP), serta `$this->travelTo(...)` pada alur kedaluwarsa order/token sehingga seluruh test deterministik.
4. **Penyelarasan Kontrak `docs/openapi.yaml` untuk Prism Proxy**:
   - Ditemukan dua inkonsistensi kontrak dari Modul 08 yang akan menyebabkan *false positive* `sl-violations` di Prism proxy: referensi `#/components/schemas/Store` (seharusnya `StoreResource`) dan `OrderResource.shipping_address` bertipe `array` (aktual JSON `object`).
   - **Keputusan**: Perbaiki kedua skema tersebut, tambahkan `additionalProperties: false` pada schema resource inti (`UserResource`, `StoreResource`, `CategoryResource`, `ProductResource`, `StockResource`, `CartItemResource`, `AddressResource`, `OrderItemResource`, `OrderResource`, `ShippingEstimateResource`), dan lengkapi respons `409` pada endpoint yang memunculkan konflik stok/kategori.
5. **Pengelolaan `DEMO_PASSWORD` Tanpa Membocorkan Rahasia**:
   - `DatabaseSeeder.php` sebelumnya me-hardcode `'password123'` dan `docs/postman/collection.json` juga menyimpan `"password": "password123"`.
   - **Keputusan**: Tambahkan `config('umkmhub.demo_password')` yang membaca `env('DEMO_PASSWORD', 'password123')` dan gunakan di `DatabaseSeeder.php`. Di `.env.example` tulis `DEMO_PASSWORD=` (kosong, dengan komentar). Di `postman/*.json` dan `docs/postman/collection.json`, kosongkan nilai password agar tidak ada kredensial tersimpan di repository; jalankan Newman selalu dengan `--env-var password=...`.
6. **Penanganan Coverage Lokal tanpa PCOV/Xdebug**:
   - PHP 8.5.6 lokal tidak memiliki ekstensi `pcov`/`xdebug`.
   - **Keputusan**: Workflow CI `.github/workflows/api-tests.yml` menggunakan `coverage: pcov` dan menegakkan `php artisan test --coverage --min=70`, sedangkan verifikasi lokal mencatat ketidakhadiran ekstensi coverage secara jujur.
