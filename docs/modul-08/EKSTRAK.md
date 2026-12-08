# EKSTRAK MODUL 08 — API Security: Authentication, Authorization, Token, CORS & Rate Limit

Sumber: `08 - Modul Ajar - API Security - Authentication, Authorization, Token, CORS dan Rate Limit.pdf` (39 halaman, Pemrograman Web Service, Minggu ke-9, Milestone M4 – Secure API).

---

## a. Tujuan & Indikator Pencapaian

### Indikator Pencapaian (Bagian 2.1)
1. Membedakan autentikasi dan otorisasi serta memetakan kegagalannya ke status code `401`, `403`, `404`, dan `429`.
2. Menganalisis risiko project menggunakan **OWASP API Security Top 10 (2023)**.
3. Membandingkan token Sanctum dan JWT, lalu memilih mekanisme token yang sesuai untuk project.
4. Mengimplementasikan endpoint `login`, `logout`, dan profil (`/me`) berbasis token Bearer.
5. Menerapkan RBAC melalui peran pengguna, token abilities, Gate, dan Policy.
6. Mencegah **Broken Object Level Authorization (BOLA)** dengan pemeriksaan kepemilikan data.
7. Menerapkan rate limiting yang berbeda untuk `login`, API umum, dan alur bisnis sensitif.
8. Mengonfigurasi CORS sesuai origin frontend resmi.
9. Menerapkan perlindungan data: HTTPS di produksi, rahasia di `.env`, hashing password, dan respons tanpa data sensitif.
10. Menulis feature test keamanan dan memperbarui kontrak OpenAPI dengan `securitySchemes`.

### Tujuan Pembelajaran (Bagian 3)
- **Pengetahuan**: Membedakan autentikasi vs otorisasi (`401`/`403`/`404`); analisis risiko BOLA (API1), BFLA (API5), mass assignment & excessive data exposure (API3); perbandingan Sanctum vs JWT (penyimpanan hash SHA-256 di DB, pencabutan instan, kedaluwarsa).
- **Keterampilan**: Implementasi Sanctum auth (login, logout, `/me`, abilities, masa berlaku), RBAC (token abilities + Gate + Policy + `FormRequest::authorize()`), rate limiting & CORS, minimal 8 feature test keamanan (`401`, `403`, `404`, `429`) yang lulus, dan security review antarkelompok.
- **Sikap**: Etis (uji hanya pada aplikasi sendiri/yang diizinkan), menjaga kerahasiaan kredensial, prinsip *least privilege*.

---

## b. Konsep Kunci yang Harus Muncul di Kode

1. **Autentikasi Token Bearer (Laravel Sanctum)**:
   - Model `User` menggunakan `HasApiTokens`, kolom `role` **tidak** di `$fillable`, `password` memakai cast `hashed` dan ada di `$hidden`, method helper peran (`hasRole()` / `isSuperadmin()`, `isUmkmAdmin()`, `isCustomer()`), dan method `tokenAbilities()` yang memetakan peran ke abilities token secara server-side.
   - Endpoint `POST /api/v1/auth/login` (validasi `email`, `password`, `device_name` jika diadopsi atau opsional backward-compatible), cek `Hash::check()`, pesan error **seragam** untuk email salah maupun password salah (anti-*user enumeration*), menerbitkan token dengan abilities sesuai peran dan **masa berlaku eksplisit** (`expiresAt` / `config/sanctum.php` `expiration`), serta mengembalikan respons memakai `UserResource` (tanpa field sensitif).
   - Endpoint `POST /api/v1/auth/logout` (`auth:sanctum`) mencabut **hanya token aktif** (`currentAccessToken()->delete()`).
   - Endpoint `GET /api/v1/me` (`auth:sanctum`) mengembalikan profil terautentikasi lewat `UserResource`.
2. **Otorisasi Berlapis (RBAC + Ownership / BOLA + BFLA)**:
   - **Lapisan Token**: middleware `abilities:` / `ability:` (alias `CheckAbilities::class`, `CheckForAnyAbility::class` di `bootstrap/app.php`).
   - **Lapisan Fungsi**: `Gate::define(...)` dan middleware `can:` / role middleware untuk aksi non-model atau fungsi khusus peran.
   - **Lapisan Objek**: `Policy` pada model (mis. `OrderPolicy`, `StorePolicy`, `ProductPolicy`, `AddressPolicy`, `CartItemPolicy`) + `Gate::authorize()` / `FormRequest::authorize()`. Gunakan `Response::denyAsNotFound()` (HTTP `404`) pada data milik orang lain yang keberadaannya sensitif agar ID tidak dapat dipetakan (*anti-enumeration* BOLA).
   - **Identitas dari Token**: `user_id`, `owner_id`, `role`, `status` tidak boleh diambil dari request body untuk menentukan kepemilikan/hak akses.
3. **Rate Limiting Eksplisit**:
   - Definisi di `AppServiceProvider::boot()` menggunakan `RateLimiter::for(...)`:
     - `api`: batas umum per menit (`by($request->user()?->id ?: $request->ip())`).
     - `login`: batas ketat per menit (mis. `5/menit`) dengan kunci kombinasi `strtolower(email) . '|' . $request->ip()`.
     - Limiter alur bisnis sensitif (di modul dicontohkan `bookings`; di UMKMHub diadaptasi ke alur bisnis sensitif seperti `orders`/`checkout` dan/atau `store-applications`).
   - Pemasangan middleware `throttle:api`, `throttle:login`, dan `throttle:<business>` secara eksplisit di `routes/api.php`.
4. **CORS Terbatas**:
   - `config/cors.php` dipublikasikan dan dikonfigurasi lewat env `CORS_ALLOWED_ORIGINS` (bukan `['*']`), `paths => ['api/*']`, `allowed_methods`, `allowed_headers` mencakup `Authorization`, `Content-Type`, `Accept`, `exposed_headers` mencakup `Location`, `Retry-After`, `supports_credentials => false`.
5. **Perlindungan Data & Format Error Keamanan Seragam**:
   - `URL::forceScheme('https')` saat `$this->app->isProduction()`.
   - Rahasia di `.env` (`.env` tidak di-commit; variabel baru dicatat di `.env.example`).
   - Exception handler di `bootstrap/app.php` memformat error keamanan secara seragam dengan field `code` dan `message`:
     - `401` (`AuthenticationException`) → `code: UNAUTHENTICATED`
     - `429` (`ThrottleRequestsException`) → `code: TOO_MANY_REQUESTS` + pertahankan header `Retry-After` & `X-RateLimit-*`
     - `403` (`FORBIDDEN` / kode domain existing bila konsisten), `404` (`NOT_FOUND`), `405` (`METHOD_NOT_ALLOWED`).
6. **Feature Test Keamanan & Kontrak OpenAPI**:
   - `UserFactory` menyediakan state peran; test memakai `Sanctum::actingAs($user, $abilities)` untuk otorisasi dan `$this->app['auth']->forgetGuards()` saat menguji token yang baru dicabut.
   - `docs/openapi.yaml` (dan Scramble) diperbarui dengan `securitySchemes` (`bearerAuth`), respons `401`/`403`/`429`, kenaikan `info.version` minor, dan lolos lint (`redocly lint`).

---

## c. Daftar Persyaratan Wajib

| ID | Sumber di Modul | Persyaratan Wajib |
|---|---|---|
| **R1** | Hal. 2, 32, 33 (Git & Branch) | Kerjakan di branch `feature/api-security`; tidak ada `.env`, token asli, atau kredensial yang di-commit; variabel env baru didokumentasikan di `.env.example`. |
| **R2** | Hal. 8, 32 (Aktivitas 1, OWASP) | Susun **Tabel Audit Celah OWASP API Security Top 10 (2023)** untuk endpoint proyek ini beserta rencana perbaikannya. |
| **R3** | Hal. 9–11, 32 (Aktivitas 2.1, User Model) | Kolom `role` pada `User` **tidak** dimasukkan ke `$fillable` (cegah *mass assignment* API3); `password` di `$hidden` dan cast `hashed`; model `User` memakai `HasApiTokens` dan memiliki method `tokenAbilities()` (serta helper peran). |
| **R4** | Hal. 9, 13–14, 24, 32–33 (Token & Auth) | Implementasikan `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`, dan `GET /api/v1/me` berbasis Sanctum; token diberi **abilities** sesuai peran (server-side) dan **masa berlaku eksplisit** (`expiresAt` / `config/sanctum.php` `expiration` tidak `null`), serta jadwal/perintah pembersihan token kedaluwarsa (`sanctum:prune-expired`). |
| **R5** | Hal. 13–14, 31, 33 (Anti-Enumerasi & Resource) | Pesan gagal login **seragam** untuk email salah dan password salah (anti-*user enumeration*); respons user/profil memakai `UserResource` dengan field eksplisit tanpa field sensitif (`password`, `remember_token`). |
| **R6** | Hal. 15, 32, 33 (Matriks Hak Akses) | Susun **Matriks Hak Akses** proyek (endpoint × peran, mencakup status `401`, `403`, `404`) dan masukkan ke `README.md`. |
| **R7** | Hal. 16–18, 21, 32, 33 (RBAC 3 Lapisan) | Terapkan otorisasi 3 lapisan: (1) Token abilities (`abilities:` / `ability:` middleware), (2) Fungsi (`Gate::define` + `can:` / role check untuk aksi admin/khusus peran), (3) Objek (`Policy` minimal 1 — dan konsisten untuk resource sensitif — memakai `Gate::authorize()` / `FormRequest::authorize()`). |
| **R8** | Hal. 6–8, 16–18, 31, 33 (Anti-BOLA & Identitas Token) | Cegah **BOLA** dan **BFLA**: pemeriksaan kepemilikan data pada seluruh endpoint milik user/toko (termasuk sub-resource `order`/`stock`/`product` milik toko dan `address`/`cartItem`/`order` milik pembeli); gunakan `Response::denyAsNotFound()` (404) agar keberadaan data milik orang lain tidak bocor; seluruh identitas (`user_id`, `owner_id`, `role`) diambil dari `$request->user()`, bukan request body. |
| **R9** | Hal. 19–22, 32, 33 (Rate Limiting) | Definisikan limiter `api` (umum, per user/IP), `login` (ketat, per `email|IP`), dan minimal 1 limiter alur bisnis sensitif (per user) di `AppServiceProvider`; pasang middleware `throttle:` secara eksplisit pada route di `routes/api.php`. |
| **R10** | Hal. 22–23, 32, 33 (CORS) | Publikasikan dan konfigurasi `config/cors.php` dengan `allowed_origins` dibatasi lewat `.env` (`CORS_ALLOWED_ORIGINS`), bukan `['*']`, `allowed_headers` mencakup `Authorization`, `Content-Type`, `Accept`, `exposed_headers` mencakup `Location`, `Retry-After`, `supports_credentials => false`. |
| **R11** | Hal. 23–26, 33 (Format Error & Proteksi Data) | Format error keamanan seragam di `bootstrap/app.php`: `401` (`UNAUTHENTICATED`), `429` (`TOO_MANY_REQUESTS` + pertahankan header `Retry-After`), `403`, `404`, `405`; aktifkan `URL::forceScheme('https')` pada environment produksi; tidak mencatat password/token di log; pastikan `$fillable` semua model aman / FormRequest memfilter input. |
| **R12** | Hal. 26–30, 32, 33 (Testing) | Tulis **minimal 8 feature test keamanan** yang membuktikan skenario gagal & sukses (`401`, `403`, `404`, `429`, token revoked + `forgetGuards()`, token ability, BOLA, BFLA, mass assignment) menggunakan `Sanctum::actingAs()`; perbarui test lama bila terdampak tanpa melemahkan assertion; seluruh `php artisan test` lulus. |
| **R13** | Hal. 30–31, 33, 39 (Kontrak OpenAPI & Postman) | Perbarui `docs/openapi.yaml` (dan integrasi Scramble) dengan `securitySchemes` (`bearerAuth`), respons `401`/`403`/`429`, naikkan `info.version` minor, dan lolos lint (`redocly lint`); perbarui `docs/postman/collection.json` dengan script penyimpanan token & contoh skenario keamanan tanpa token asli. |
| **R14** | Hal. 32, 33 (Kolaborasi & CI — Manual/Eksternal) | PR `feature/api-security` di-review anggota lain, GitHub Actions hijau, dan lakukan *security review* silang antarkelompok lalu catat temuan di issue repository kelompok pasangan (bagian yang memerlukan tindakan manual/eksternal di GitHub/kelas). |

---

## d. Daftar Perangkap (Gotcha) yang Disebut Modul

1. **Laravel 11/12/13 tidak memasang `throttle:api` secara default**: Grup middleware `api` kosong untuk rate limit sampai `RateLimiter::for(...)` didefinisikan dan middleware `throttle:` dipasang eksplisit di `routes/api.php` (Hal. 19, 31, 36).
2. **Urutan callback exception di `bootstrap/app.php`**: `ThrottleRequestsException` adalah turunan/implementasi `HttpExceptionInterface`, sehingga handler `ThrottleRequestsException` (429) **wajib didaftarkan sebelum** handler `HttpExceptionInterface` umum; selain itu pertahankan `$e->getHeaders()` agar header `Retry-After` dan `X-RateLimit-*` tidak hilang (Hal. 25–26).
3. **`$this->authorize()` vs `Gate::authorize()`**: Class `Controller` bawaan Laravel modern kosong tanpa `AuthorizesRequests` (walau di proyek ini `App\Http\Controllers\Controller` sudah memakai `AuthorizesRequests`, `Gate::authorize()` tetap lebih bersih dan eksplisit) (Hal. 19).
4. **Token Sanctum default tidak pernah kedaluwarsa**: `config/sanctum.php` memiliki `'expiration' => null` secara bawaan, sehingga masa berlaku wajib ditetapkan lewat `'expiration'` dan/atau argumen ke-3 `$user->createToken($name, $abilities, $expiresAt)` serta dijadwalkan `sanctum:prune-expired` (Hal. 9, 24, 31).
5. **Guard caching dalam PHPUnit setelah logout**: Laravel meng-cache user terautentikasi pada guard dalam satu instance test. Saat menguji token yang baru saja dicabut (`logout`), wajib memanggil `$this->app['auth']->forgetGuards()` sebelum request verifikasi berikutnya agar Sanctum mengecek DB ulang (Hal. 28, 30, 36).
6. **Rate limiter login hanya per IP vs per email**: Membatasi per IP saja bisa memblokir satu jaringan NAT kampus/kantor; membatasi per email saja memungkinkan penyerang mengunci akun orang lain. Gunakan `strtolower($email) . '|' . $request->ip()` (Hal. 20, 22, 36).
7. **Mengembalikan `403` vs `404` untuk data milik orang lain (BOLA)**: Mengembalikan `403` membocorkan bahwa ID resource tersebut valid/ada. Gunakan `Response::denyAsNotFound()` (`404`) untuk objek milik pengguna lain yang keberadaannya sensitif (Hal. 16, 31, 35, 37–38).
8. **CORS bukan autentikasi**: Postman, `curl`, dan aplikasi mobile mengabaikan CORS. CORS hanya melindungi browser dari origin tak dikenal; endpoint tetap wajib dilindungi token dan otorisasi (Hal. 23, 31).
9. **Mass assignment `role` dan kebocoran `User` utuh**: Menaruh `'role'` di `$fillable` membuka celah eskalasi hak jika ada `.create($request->all())` atau `.update($request->validated())`. Mengembalikan model `User` mentah berisiko membocorkan kolom internal/hash (Hal. 9–10, 14, 31).
10. **`CACHE_STORE=array` di `phpunit.xml`**: Diperlukan agar hitungan rate limiter otomatis ter-reset antar-test (sudah ada di `phpunit.xml` proyek, namun perlu diperhatikan saat menulis test rate limit agar hitungan dalam satu test method tidak bocor/saling mengganggu jika memakai key yang sama) (Hal. 30).

---

## e. Artefak di Luar Kode yang Diminta Modul

1. **Tabel Audit Celah OWASP API Security Top 10 (2023)** (Aktivitas 1, Hal. 32 & Pengumpulan Hal. 33) → ditulis di `docs/modul-08/ANALISIS.md` dan diringkas di `docs/modul-08/LAPORAN.md`.
2. **Matriks Hak Akses Proyek (Endpoint × Peran)** (Aktivitas 3.1, Hal. 15, 32, 33) → dimasukkan ke `README.md` (serta dirujuk di `ANALISIS.md`).
3. **Kontrak OpenAPI diperbarui (`docs/openapi.yaml` & `docs/api.json`)** (Bagian 16 & 19, Hal. 30–31, 33): `securitySchemes` (`bearerAuth`), respons `401`/`403`/`429`, kenaikan `info.version` minor, lolos `redocly lint` & `scramble:analyze`.
4. **Koleksi Postman (`docs/postman/collection.json`)** (Hal. 15, 39): environment/variabel (`base_url`, `token`), script post-response menyimpan `access_token`, contoh request tiap peran (termasuk `device_name` jika digunakan), tanpa token asli ter-commit.
5. **Laporan & Artefak Tugas (`docs/modul-08/LAPORAN.md`) + Deskripsi Pull Request** (Fase 6 & Hal. 33).
6. **Catatan Manual untuk Mahasiswa/Kelompok**: Tangkapan layar `php artisan test`, tautan PR yang di-review anggota lain, status GitHub Actions hijau, dan *security review* silang antarkelompok + issue di repository pasangan (Hal. 32–33).
