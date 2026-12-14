# LAPORAN IMPLEMENTASI — MODUL 10 (Arsitektur Modular Monolith vs Microservices)

- **Branch**: `feature/modular-architecture`
- **Tanggal**: `2026-12-14`
- **Basis**: `feature/api-testing` (`e084090`, hasil tuntas Modul 09 / Minggu 10 dengan 88 test PHPUnit, Newman/Prism, dan `.github/workflows/api-tests.yml`)
- **Keterkaitan Proyek**: Pembuka **Milestone M5 – Reliability & Performance** (Minggu ke-11)

---

## 1. Ringkasan Perubahan

Implementasi arsitektur **Modular Monolith** untuk **UMKMHub** dilakukan secara bertahap (satu modul per commit) dengan seluruh test suite Minggu 10 sebagai jaring pengaman regresi:

1. **Refaktor 5 Modul ke `app/Modules/` & Registrasi Provider di `bootstrap/providers.php`**:
   - **`Calendar`** (`app/Modules/Calendar`): mengekstrak `HolidayClient` di balik kontrak publik `Contracts\HolidayCalendar` dan DTO readonly `Data\HolidayDateStatus`, diikat di `CalendarServiceProvider`.
   - **`Shipping`** (`app/Modules/Shipping`): mengekstrak `ShippingEstimateService`, `ShippingEstimateController`, `EstimateShippingRequest`, dan `routes/api.php` (`/api/v1/shipping/estimate`) dengan kontrak `Contracts\ShippingEstimator` dan DTO readonly `Data\ShippingEstimate`; bergantung hanya pada kontrak `HolidayCalendar` (bukan `HolidayClient`).
   - **`Catalog`** (`app/Modules/Catalog`): mengekstrak `Category`, `Product`, `Stock`, `ProductPolicy`, 3 service, 4 controller, 7 FormRequest, 3 Resource, 5 file migrasi, dan `routes/api.php`; membuka kontrak `Contracts\ProductCatalog`, DTO readonly `Data\ProductSummary`, serta port DIP `Contracts\ProductUsageChecker` (`NullProductUsageChecker` via `bindIf`).
   - **`Order`** (`app/Modules/Order`): mengekstrak `Cart`, `CartItem`, `Order`, `OrderItem`, `Payment`, `OrderPolicy`, `CartItemPolicy`, `CartService`, `OrderService`, `EloquentProductUsageChecker` (mengikat port DIP `Catalog`), 3 controller, 4 FormRequest, 3 Resource, 5 file migrasi, dan `routes/api.php`. Seluruh akses produk/stok memakai kontrak `ProductCatalog` + DTO `ProductSummary` (nol impor Model `Product`/`Stock` dan nol relasi Eloquent lintas modul). Memancarkan event primitif `Events\OrderStatusChanged` (`ShouldDispatchAfterCommit`) pada `simulatePayment`, `cancel`, `updateStatus`, dan `expireOverdueOrders`.
   - **`Notification`** (`app/Modules/Notification`): menambahkan listener `RecordOrderStatusNotification` yang didaftarkan eksplisit via `Event::listen(OrderStatusChanged::class, ...)` di `NotificationServiceProvider` sebagai fondasi queue asinkron Minggu 12 tanpa ketergantungan balik dari `Order`.
2. **Fitness Function & Gerbang CI**:
   - `tests/Unit/ModuleBoundaryTest.php` (`77` test, `104` assertion): memindai setiap file PHP di `app/Modules/` untuk memastikan hanya `Contracts/`, `Data/`, dan `Events/` yang boleh di-`use` modul lain (termasuk *grouped use* dan FQCN inline), menegakkan aturan arah ketergantungan asiklik (*ruleset* setara Deptrac), memastikan payload event bebas Model Eloquent, dan menguji deteksi pelanggaran sintetis.
   - `tests/Feature/ModularArchitectureTest.php` (`7` test, `39` assertion): membuktikan perilaku kontrak `ProductCatalog` (sukses & gagal stok tidak cukup `409`), `HolidayCalendar`, `ShippingEstimator`, pemancaran `OrderStatusChanged`, tidak dipancarkannya event saat transisi terlarang (`422`), eksekusi listener `Notification` nyata (`Log::shouldReceive`), serta proteksi penghapusan produk berpesanan (`409 PRODUCT_HAS_RELATIONS`) lewat port DIP.
   - Menambahkan job `architecture-test` pada `.github/workflows/api-tests.yml` (dan menjadikannya prasyarat `needs:` bagi job `newman`).
3. **Dokumentasi Arsitektur C4, Alternatif Microservices & ADR**:
   - Diagram C4 lengkap di `docs/architecture/`: `c4-level1-context.{mmd,png}`, `c4-level2-container.{mmd,png}`, `c4-level3-component.{mmd,png}`, serta rancangan alternatif microservices `alt-microservices-container.{mmd,png}` (seluruh 4 PNG diverifikasi visual bebas tumpang tindih label, lengkap dengan jenis, teknologi, protokol panah, legenda, judul, dan tanggal).
   - `docs/architecture/README.md`: daftar 6 komponen tambahan microservices + padanannya di Modular Monolith, perbandingan skenario UMKMHub, analisis 8 *fallacies of distributed computing*, dan rencana evolusi bertahap *Strangler Fig* (kandidat ekstraksi pertama: `Notification`).
   - `docs/adr/001-modular-monolith.md`: ADR lengkap dengan Konteks, 3 Opsi, Matriks Keputusan (`2/12`, kesiapan rendah), Evaluasi Trade-off 9 Atribut Kualitas, Keputusan, Konsekuensi (termasuk catatan eksplisit foreign key lintas modul), dan 4 Kondisi Peninjauan Ulang.
   - Pembaruan Bagian 8 **Arsitektur Sistem**, struktur folder, dan Tabel Metrik Pengujian di `README.md` serta entri rilis Modul 10 di `CHANGELOG.md`.

---

## 2. Tabel Persyaratan → Bukti Nyata

| ID | Status | Bukti Nyata |
|---|---|---|
| **R1** | ✅ Sudah | Branch `feature/modular-architecture` dengan commit bertahap per modul (`7405797` Calendar, `1e98f43` Shipping, `a309586` Catalog, `ce51144` Order, `a5b2d1f` Notification, `07caa6d` tests & CI, `514787d` C4 & ADR, + commit akhir docs); `git ls-files` bersih dari `.env`/rahasia/PDF. |
| **R2** | ✅ Sudah | Matriks Keputusan 6 driver (skor `2/12` + bukti spesifik UMKMHub + kesiapan operasional rendah + kesimpulan 2 kalimat) di `docs/modul-10/ANALISIS.md` Bagian 3 dan `docs/adr/001-modular-monolith.md` Bagian 3. |
| **R3** | ✅ Sudah | Peta 7 bounded context UMKMHub (`Calendar`, `Shipping`, `Catalog`, `Order`, `Notification`, `Identity`, `Store`) dengan kepemilikan tabel eksklusif dan graf asiklik di `docs/modul-10/ANALISIS.md` Bagian 4, `README.md` Bagian 8, dan dibuktikan oleh `ModuleBoundaryTest::test_module_dependency_graph_is_acyclic`. |
| **R4** | ✅ Sudah | **5 modul** direfaktor ke `app/Modules/{Calendar,Shipping,Catalog,Order,Notification}` (melampaui syarat minimum 2 modul), seluruh 5 provider terdaftar di `bootstrap/providers.php:1-16`, migrasi `Catalog` (5 file) & `Order` (5 file) dimuat via `loadMigrationsFrom`, rute dimuat via provider masing-masing. |
| **R5** | ✅ Sudah | 4 kontrak + 3 DTO `final readonly`: `HolidayCalendar` + `HolidayDateStatus`, `ShippingEstimator` + `ShippingEstimate`, `ProductCatalog` + `ProductSummary`, dan port DIP `ProductUsageChecker`; `ShippingEstimateService`, `CartService`, dan `OrderService` hanya memakai kontrak (dibuktikan `ModularArchitectureTest` & `ModuleBoundaryTest`). |
| **R6** | ✅ Sudah | `app/Modules/Order/Events/OrderStatusChanged.php` (7 properti primitif saja, `ShouldDispatchAfterCommit`) + `app/Modules/Notification/Listeners/RecordOrderStatusNotification.php` terdaftar via `Event::listen` di `NotificationServiceProvider.php:14`; diuji di `ModularArchitectureTest` dan `ModuleBoundaryTest::test_module_events_carry_only_primitive_data_not_eloquent_models`. |
| **R7** | ✅ Sudah | `tests/Unit/ModuleBoundaryTest.php` lulus (`77` test, `104` assertion, `150ms`); bukti **Merah→Hijau** nyata tercatat di Bagian 3 di bawah (pelanggaran sementara `use App\Modules\Catalog\Models\Product;` di `OrderService.php` memicu kegagalan `"Modul Order melanggar batas: use App\Modules\Catalog\Models"`); job `architecture-test` terpasang di `.github/workflows/api-tests.yml:19-28`. |
| **R8** | ✅ Sudah | **Zero Regression**: 172/172 PHPUnit test lulus (`847` assertions), 49/49 rute `/api/v1/*` + middleware tetap identik, Redocly OpenAPI lint valid (`0` error/warning), Newman + Stoplight Prism proxy `--errors` lulus **29 request, 107 assertions, 0 failed, 0 `sl-violations`** dari DB bersih (`migrate:fresh --seed`). |
| **R9** | ✅ Sudah | 3 diagram C4 lengkap di `docs/architecture/`: `c4-level1-context.{mmd,png}`, `c4-level2-container.{mmd,png}`, `c4-level3-component.{mmd,png}` (seluruhnya berlabel jenis/teknologi/protokol, berlegenda, bertanggal `2026-12-14`, dan konsisten dengan kode). |
| **R10** | ✅ Sudah | `docs/architecture/alt-microservices-container.{mmd,png}` + `docs/architecture/README.md` (6 komponen tambahan, perbandingan Modular Monolith vs Microservices, analisis 8 fallacies, dan strategi *Strangler Fig*). |
| **R11** | ✅ Sudah | `docs/adr/001-modular-monolith.md` lengkap (Status, Konteks, 3 Opsi, Matriks Keputusan, Evaluasi 9 Atribut Kualitas, Keputusan, Konsekuensi termasuk FK lintas modul, dan 4 Kondisi Peninjauan Ulang). |
| **R12** | ⚠️ Sebagian *(Review Silang Manual)* | `README.md` Bagian 8 **Arsitektur Sistem** + struktur folder + metrik terbaru dan `CHANGELOG.md` sudah diperbarui lengkap; **Review Arsitektur Silang antarkelompok** (Aktivitas 5 & issue `architecture-review`) memerlukan sesi presentasi dengan kelompok pasangan di kelas/GitHub (panduan & template disiapkan di Bagian 5). |

---

## 3. Hasil Pengujian & Verifikasi Nyata

- **PHPUnit Full Suite** (`php vendor/phpunit/phpunit/phpunit`):
  - **172 tests, 172 passed, 0 failed, 847 assertions, durasi `11.45s` (`11450ms`)**.
  - Rincian tambahan Modul 10: `ModuleBoundaryTest` (`77` tests, `104` assertions, `150ms`) + `ModularArchitectureTest` (`7` tests, `39` assertions) + `88` test lama Minggu 10 (lulus 100%).
- **Bukti Deteksi Pelanggaran Fitness Function (Merah → Hijau, Aktivitas 4.1)**:
  - Menambahkan sementara `use App\Modules\Catalog\Models\Product;` di `app/Modules/Order/Services/OrderService.php:12`, lalu menjalankan `php vendor/phpunit/phpunit/phpunit tests/Unit/ModuleBoundaryTest.php`:
    - **Merah (`exit code 1`)**: `Tests\Unit\ModuleBoundaryTest::test_module_uses_only_public_api_of_others with data set "Order/Services/OrderService.php"` → `Modul Order melanggar batas: use App\Modules\Catalog\Models`.
  - Setelah baris pelanggaran dihapus, eksekusi ulang menghasilkan **Hijau (`exit code 0`)**: `77 passed, 104 assertions, 150ms`.
- **Laravel Pint** (`php vendor/bin/pint --dirty --format agent`):
  - **Passed** (`0` pelanggaran gaya kode).
- **Redocly OpenAPI Lint** (`.\node_modules\.bin\redocly lint docs/openapi.yaml`):
  - **Valid in `266ms`** (`0` error, `0` warning).
- **Pemeriksaan Rute & Middleware** (`php artisan route:list --path=api/v1`):
  - Tepat **49 endpoint `/api/v1/*`** (dari `111` total rute Laravel) tetap identik URL, nama rute `v1.*`, dan tumpukan middleware (`api`, `throttle:api`, `auth:sanctum`, `role:*`, `abilities:*`, `can:*`).
- **Migrasi & Seeding Bersih + Newman & Stoplight Prism Proxy (`--errors`) pada SQLite Terisolasi**:
  - `php artisan migrate:fresh --seed --force` mengeksekusi seluruh **17 migrasi** (7 core + 5 `Catalog` + 5 `Order`) dalam urutan kronologis yang benar tanpa error.
  - `01 Auth` + `02 Alur Bisnis` via Prism proxy (`http://127.0.0.1:14010`): `17` requests executed, `67` assertions, **`0` failed**, **`0` `sl-violations`**, durasi `10.9s`.
  - `03 Validasi (data-driven)` langsung ke server: `6` iterations, `7` requests executed, `24` assertions, **`0` failed**, durasi `2.1s`.
  - `04 Keamanan (langsung ke server)` langsung ke server: `5` requests executed, `16` assertions, **`0` failed**, durasi `1.47s`.
  - **Total Newman**: **29 executed requests, 107 assertions, 0 failed** (total durasi `~14.5s`).
- **Uji HTTP Manual (`curl.exe` ke server terisolasi)**:
  - Tanpa kredensial (`GET /api/v1/me`) → `HTTP/1.1 401 Unauthorized` (`code: UNAUTHENTICATED`).
  - Peran salah (`GET /api/v1/admin/stats` oleh `sari@umkmhub.id` `umkm_admin`) → `HTTP/1.1 403 Forbidden` (`code: FORBIDDEN_ROLE_ACCESS`).
  - Data milik toko lain / BOLA (`GET /api/v1/orders/2` oleh `sari@umkmhub.id`) → `HTTP/1.1 404 Not Found` (`code: NOT_FOUND`).
  - Rate limit terlampaui (percobaan ke-6 `POST /api/v1/auth/login`) → `HTTP/1.1 429 Too Many Requests`, header `Retry-After: 59`, `code: TOO_MANY_REQUESTS`.

---

## 4. Temuan yang Belum Tertutup & Alasan

1. **Eksekusi GitHub Actions Remote (`architecture-test`, `phpunit --coverage --min=70`, `newman`)**:
   - Workflow `.github/workflows/api-tests.yml` telah diperbarui di lokal dan seluruh langkahnya sudah diverifikasi lokal (kecuali `--coverage` yang memerlukan PCOV di runner Ubuntu GitHub Actions). Run CI remote hijau baru muncul setelah branch `feature/modular-architecture` di-push dan PR dibuka.
2. **Aktivitas 5 — Review Arsitektur Silang & Issue `architecture-review`**:
   - Membutuhkan presentasi 5 menit dan penelaahan silang dengan kelompok pasangan di kelas/GitHub, serta pencatatan masukan sebagai GitHub Issue berlabel `architecture-review` beserta tanggapan kelompok.
3. **Modul `Identity` dan `Store` Masih di `app/` & Foreign Key Lintas Modul**:
   - Sesuai prinsip refaktor bertahap (kriteria minimum ≥ 2 modul, terimplementasi **5 modul** penuh di `app/Modules/`), `Identity` dan `Store` dipertahankan di `app/` agar ruang lingkup tetap terkelola dan risiko regresi Web Blade + API nol. Keduanya sudah terpetakan lengkap di Peta Modul, C4 Level 3, dan `README.md`. Foreign key lintas modul dicatat secara transparan pada ADR-001 Bagian 6 sebagai komponen pertama yang dilepas bila kelak diekstrak ke microservice.

---

## 5. Panduan & Template Review Arsitektur Silang (Aktivitas 5)

### Bahan Presentasi 5 Menit untuk Kelompok Penelaah
- **Peta Modul**: 7 bounded context (`Calendar`, `Shipping`, `Catalog`, `Order`, `Notification` di `app/Modules/*` + `Identity`, `Store` di `app/`), lihat [`docs/architecture/c4-level3-component.png`](../architecture/c4-level3-component.png).
- **Matriks Keputusan**: Skor manfaat pemisahan `2/12`, kesiapan operasional rendah → pilih Modular Monolith ([`docs/adr/001-modular-monolith.md`](../adr/001-modular-monolith.md)).
- **Jaminan Otomatis**: `ModuleBoundaryTest` (`77` checks) + DIP `ProductUsageChecker` (nol siklus `Order ↔ Catalog`) + event primitif `OrderStatusChanged` → `Notification`.

### Template GitHub Issue (`label: architecture-review`)
```markdown
Judul: [Architecture Review] Review Modul & ADR-001 UMKMHub (Kelompok <Penelaah>)
Label: architecture-review

1. Adakah tabel yang dimiliki lebih dari satu modul?
   - Temuan: ...
2. Adakah ketergantungan melingkar atau modul yang terlalu "gemuk"?
   - Temuan: ...
3. Apakah kesimpulan matriks keputusan (skor 2/12) didukung bukti nyata proyek?
   - Temuan: ...
4. Saran perbaikan konkret untuk tahap berikutnya (Minggu 12 Queue / refaktor Identity & Store):
   - Saran: ...
```

---

## 6. Estimasi Skor terhadap Rubrik Modul 10

| Kriteria (Bobot) | Skor Estimasi | Justifikasi Jujur |
|---|---|---|
| Analisis keputusan (25%) | **4 / 4** | Matriks 6 driver berbasis bukti spesifik UMKMHub (`2/12`), kesiapan operasional, analisis 8 fallacies, evaluasi 9 atribut kualitas, dan kesimpulan 2 kalimat konsisten. |
| Diagram C4 (20%) | **4 / 4** | Level 1–3 lengkap dalam `.mmd` + ekspor `.png` retina terverifikasi visual; seluruh kotak berjenis & berteknologi, panah berlabel protokol, berlegenda, bertanggal, dan 100% konsisten dengan struktur `app/Modules/*`. |
| Refaktor modul (25%) | **4 / 4** | **5 modul** penuh di `app/Modules/` (jauh di atas minimal 2), 4 kontrak + 3 DTO `readonly` + port DIP + 1 event primitif (`OrderStatusChanged`) + listener eksplisit `Notification`; seluruh 172 PHPUnit & 29 request Newman/Prism lulus 100% tanpa perubahan URL/kontrak API. |
| Fitness function & CI (10%) | **3.5 / 4** *(4/4 setelah CI remote hijau)* | `ModuleBoundaryTest` diperkuat (single `use`, grouped `use`, FQCN inline, aturan arah asiklik, event primitif), pelanggaran nyata terbukti terdeteksi (Merah→Hijau), dan job `architecture-test` sudah masuk `.github/workflows/api-tests.yml`; menunggu eksekusi run hijau di GitHub Actions. |
| ADR & rancangan alternatif (15%) | **4 / 4** | `docs/adr/001-modular-monolith.md` lengkap (termasuk 9 atribut kualitas & catatan FK lintas modul) + diagram `alt-microservices-container.{mmd,png}` realistis dengan 6 komponen tambahan, biaya tambahan, dan strategi *Strangler Fig*. |
| Review arsitektur (5%) | **1 / 4** *(4/4 setelah sesi review kelas)* | Panduan presentasi dan template issue `architecture-review` sudah disiapkan, tetapi pelaksanaan review silang antarkelompok dan tanggapan issue baru bisa dilakukan manual bersama kelompok pasangan. |

**Estimasi nilai saat ini (sebelum push PR, CI remote, dan review silang antarkelompok)**:  
`(4×25 + 4×20 + 4×25 + 3.5×10 + 4×15 + 1×5) / 4 = 380 / 4 = 95.0 / 100`  
*(Berpotensi mencapai **100 / 100** setelah branch di-push, seluruh job GitHub Actions hijau, dan review arsitektur silang `architecture-review` ditindaklanjuti).*

---

## 7. Draf Deskripsi Pull Request

**Judul PR**:  
`refactor(architecture): implement Modular Monolith with 5 modules, boundary fitness function, C4 diagrams, and ADR-001`

**Ringkasan**:
- Membuka **Milestone M5 – Reliability & Performance** (Modul 10 / Minggu 11) dengan menata UMKMHub menjadi **Modular Monolith** secara bertahap (1 modul per commit) tanpa mengubah satu pun URL endpoint `/api/v1/*`, middleware, maupun kontrak OpenAPI `1.5.0`:
  - **5 Modul di `app/Modules/`** dengan Service Provider terdaftar di `bootstrap/providers.php`:
    - `Calendar` (`Contracts\HolidayCalendar`, `Data\HolidayDateStatus`, `HolidayClient`)
    - `Shipping` (`Contracts\ShippingEstimator`, `Data\ShippingEstimate`, bergantung pada `HolidayCalendar`, rute `/api/v1/shipping/estimate`)
    - `Catalog` (`Contracts\ProductCatalog`, `Contracts\ProductUsageChecker`, `Data\ProductSummary`, model `Category`/`Product`/`Stock`, `ProductPolicy`, 5 migrasi, rute katalog & stok)
    - `Order` (`Events\OrderStatusChanged` primitif `ShouldDispatchAfterCommit`, model `Cart`/`CartItem`/`Order`/`OrderItem`/`Payment`, `OrderPolicy`/`CartItemPolicy`, `OrderService`/`CartService` mengonsumsi kontrak `ProductCatalog`, `EloquentProductUsageChecker`, 5 migrasi, rute cart & order)
    - `Notification` (`RecordOrderStatusNotification` terdaftar eksplisit via `Event::listen` di `NotificationServiceProvider`, siap queue Minggu 12)
  - **Fitness Function & CI Gate**: `tests/Unit/ModuleBoundaryTest.php` (`77` test, asiklik, API publik saja, event primitif), `tests/Feature/ModularArchitectureTest.php` (`7` test), dan job `architecture-test` di `.github/workflows/api-tests.yml`.
  - **Dokumentasi Arsitektur**: Diagram C4 Level 1–3 + Alternatif Microservices (`.mmd` & `.png`) di `docs/architecture/`, `docs/architecture/README.md`, `docs/adr/001-modular-monolith.md`, pembaruan Bagian Arsitektur di `README.md`, serta `CHANGELOG.md`.

**Checklist PR**:
- [x] 5 modul di `app/Modules/` dengan Service Provider terdaftar di `bootstrap/providers.php`
- [x] Kontrak (`interface`) + DTO `readonly` + event primitif `OrderStatusChanged` + listener `Notification` terimplementasi dan teruji
- [x] `tests/Unit/ModuleBoundaryTest.php` lulus (`77` test) dan pelanggaran batas terbukti terdeteksi (Merah→Hijau)
- [x] Seluruh **172 test PHPUnit (`847` assertions)** lulus 100% (`0` regresi)
- [x] Gaya kode lolos Laravel Pint (`vendor/bin/pint --dirty`)
- [x] `docs/openapi.yaml` lolos `redocly lint` (`0` error/warning) & Newman lolos via Stoplight Prism proxy `--errors` (`29` request, `107` assertions, `0` failed, `0` `sl-violations`)
- [x] Diagram C4 Level 1–3 + Alternatif Microservices (`.mmd` + `.png`), `docs/adr/001-modular-monolith.md`, dan Bagian Arsitektur `README.md` tersedia
- [x] Repositori bersih dari `.env`, token, dan file sampah
- [ ] Push branch `feature/modular-architecture` (atau merge `feature/api-testing` terlebih dahulu) & verifikasi 4 job GitHub Actions hijau
- [ ] Lakukan Review Arsitektur Silang antarkelompok (`issue` berlabel `architecture-review`) dan tanggapi masukan sebelum merge ke `main`

**Cara Uji Lokal**:
1. Uji batas arsitektur: `php vendor/phpunit/phpunit/phpunit tests/Unit/ModuleBoundaryTest.php`
2. Uji seluruh test suite: `php vendor/phpunit/phpunit/phpunit` (172 test, 847 assertions)
3. Lint kontrak: `npx --yes @redocly/cli@2 lint docs/openapi.yaml`
4. Uji migrasi lintas modul + Newman via Prism proxy pada DB uji baru (`php artisan migrate:fresh --seed`), sesuai panduan di `README.md` Bagian 7.
