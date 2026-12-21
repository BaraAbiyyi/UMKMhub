# ANALISIS GAP & KEPUTUSAN DESAIN — MODUL 10 (UMKMHub)

## 1. Status Awal (Baseline Recon)

- **Branch Kerja**: `feature/modular-architecture` dibuat dari `feature/api-testing` (`e084090`, hasil tuntas Modul 09 / Minggu 10 yang memuat seluruh test suite, Postman/Newman, OpenAPI v1.5.0, dan CI workflow `.github/workflows/api-tests.yml`).
- **Stack Terpasang**: PHP `8.5.6`, Laravel Framework `13.40.0`, Laravel Sanctum `4.3.3`, Dedoc Scramble `0.13.53`, PHPUnit `12.5.43`, Laravel Pint `1.32.1`, Redocly CLI `^2.71.0`.
- **Struktur Saat Ini**: Monolith berlapis klasik (`app/Models/`, `app/Services/`, `app/Http/Controllers/`, `app/Http/Requests/`, `app/Http/Resources/`, `app/Policies/`, `routes/api.php`, `database/migrations/`). Belum ada direktori `app/Modules/`, belum ada kontrak publik antarmodul (`interface` + DTO `readonly`), belum ada domain event antarmodul, belum ada `ModuleBoundaryTest`, belum ada `docs/architecture/`, dan belum ada `docs/adr/`.
- **Jumlah Rute**: `111` total rute Laravel (`49` endpoint REST API di bawah `/api/v1/*`, sisanya rute Web Blade, Scramble, Sanctum, dan healthcheck `/up`).
- **Jumlah Tabel Domain**: `11` tabel domain (`users`, `personal_access_tokens`, `addresses`, `customers`, `stores`, `categories`, `products`, `stocks`, `carts`, `cart_items`, `orders`, `order_items`, `payments`) + tabel infrastruktur Laravel (`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens`) dari `17` file migrasi. Tabel `jobs` sudah tersedia untuk persiapan Minggu 12 (`database/migrations/0001_01_01_000002_create_jobs_table.php`).
- **Baseline Test PHPUnit**: `88` test lulus, `0` gagal, `704` assertions (`php vendor/phpunit/phpunit/phpunit`).

---

## 2. Gap Analysis per Persyaratan Wajib (R1–R12)

| ID | Persyaratan Modul 10 | Status | Bukti Saat Ini (`file:baris`) | Tindakan |
|---|---|---|---|---|
| **R1** | Branch `feature/modular-architecture`, commit bertahap (Conventional Commits, satu modul per commit) di atas basis Minggu 10 hijau | **Sebagian** | Branch `feature/modular-architecture` baru dibuat dari `e084090` (`feature/api-testing`) dengan 88/88 test hijau. | Lakukan refaktor bertahap satu modul per commit dan verifikasi test hijau pada setiap commit. |
| **R2** | Matriks Keputusan pemisahan service (6 driver skor `0–2` + bukti + kesiapan operasional + kesimpulan 2 kalimat) | **Belum** | Belum ada matriks keputusan maupun analisis driver/biaya microservices di `docs/`. | Susun Matriks Keputusan lengkap berbasis bukti UMKMHub di Bagian 3 dokumen ini dan abadikan di `docs/adr/001-modular-monolith.md`. |
| **R3** | Peta Modul (>= 4 modul), satu tabel satu pemilik, daftar endpoint, API publik (kontrak/DTO/event), nol ketergantungan melingkar | **Belum** | Seluruh 12 model bercampur di `app/Models/` (`OrderService.php:10-16` mengakses langsung `Cart`, `Order`, `Payment`, `Product`, `Stock`, `Store`, `User`; `Product.php:53-56` punya relasi langsung ke `OrderItem`). | Susun Peta Modul lengkap (7 bounded context UMKMHub) dengan aturan *satu tabel, satu pemilik* dan arah ketergantungan asiklik di Bagian 4 dokumen ini serta `README.md`. |
| **R4** | Refaktor minimal 2 modul ke `app/Modules/` dengan Service Provider terdaftar di `bootstrap/providers.php` | **Belum** | Direktori `app/Modules/` belum ada; `bootstrap/providers.php:5-7` hanya mendaftarkan `AppServiceProvider`. | Refaktor **5 modul** penuh ke `app/Modules/`: `Calendar`, `Shipping`, `Catalog`, `Order`, dan `Notification`, masing-masing dengan Service Provider di `bootstrap/providers.php`. |
| **R5** | Minimal 1 kontrak (`interface`) di `Contracts/` + DTO `final readonly` di `Data/`; modul pemakai bergantung pada kontrak, bukan Model | **Belum** | `ShippingEstimateService.php:14` menginjeksi kelas konkret `HolidayClient`; `OrderService.php:54-58,217` & `CartService.php:20` memanggil `Product::findOrFail` dan `Stock::query` langsung. | Buat kontrak + DTO readonly: `Calendar\Contracts\HolidayCalendar` + `HolidayDateStatus`, `Shipping\Contracts\ShippingEstimator` + `ShippingEstimate`, `Catalog\Contracts\ProductCatalog` + `ProductSummary` + DIP `ProductUsageChecker`; ubah `Shipping` dan `Order` agar hanya memakai kontrak. |
| **R6** | Minimal 1 event antarmodul di `Events/` berisi data primitif (bukan Model) + modul `Notification` dengan listener eksplisit `Event::listen` | **Belum** | Belum ada event domain di `app/` dan belum ada modul `Notification`. | Buat `App\Modules\Order\Events\OrderStatusChanged` (hanya properti primitif + `ShouldDispatchAfterCommit`), dispatch saat perubahan status pesanan (`simulatePayment`, `cancel`, `updateStatus`, `expireOverdueOrders`), dan buat `App\Modules\Notification` dengan listener `RecordOrderStatusNotification` terdaftar via `Event::listen` di `NotificationServiceProvider`. |
| **R7** | `tests/Unit/ModuleBoundaryTest.php` (*fitness function*) + bukti deteksi pelanggaran (merah→hijau) + langkah test arsitektur di CI | **Belum** | `tests/Unit/` hanya berisi `ExampleTest.php`; `.github/workflows/api-tests.yml` belum punya langkah test arsitektur khusus. | Buat `tests/Unit/ModuleBoundaryTest.php` (cek API publik `Contracts`/`Data`/`Events`, grouped use, FQCN inline, aturan arah modul, dan deteksi siklus), uji skenario merah→hijau nyata, serta tambahkan job/step `architecture-test` ke `.github/workflows/api-tests.yml`. |
| **R8** | Regresi nol: seluruh test PHPUnit + Newman/Prism Minggu 10 tetap hijau, URL & kontrak API tidak berubah | **Sudah (Baseline)** | 88/88 test PHPUnit lulus (`704` assertions); `docs/openapi.yaml` v1.5.0 lolos Redocly lint. | Jaga prefix `api/v1`, nama rute `v1.*`, dan middleware `['api', 'throttle:api', ...]` di tiap provider modul; verifikasi ulang seluruh PHPUnit + Redocly + Newman/Prism + uji HTTP manual setelah refaktor. |
| **R9** | Diagram C4 Level 1 (Context), Level 2 (Container), Level 3 (Component/Modul) di `docs/architecture/` (`.mmd` + `.png`) berlabel & berlegenda | **Belum** | Direktori `docs/architecture/` belum ada. | Buat `c4-level1-context.{mmd,png}`, `c4-level2-container.{mmd,png}`, dan `c4-level3-component.{mmd,png}` lengkap dengan jenis kotak, teknologi, label panah/protokol, legenda, judul, dan tanggal, lalu verifikasi visual tiap PNG. |
| **R10** | Diagram container alternatif microservices (`.mmd` + `.png`) + daftar komponen tambahan & perbandingan biaya | **Belum** | Belum ada rancangan alternatif microservices di `docs/architecture/`. | Buat `alt-microservices-container.{mmd,png}` dan `docs/architecture/README.md` (tabel perbandingan, 6 komponen tambahan, analisis 8 fallacies pada UMKMHub, dan strategi *Strangler Fig*). |
| **R11** | `docs/adr/001-modular-monolith.md` lengkap (konteks, opsi, matriks keputusan, evaluasi atribut kualitas, keputusan, konsekuensi, peninjauan ulang) | **Belum** | Direktori `docs/adr/` belum ada. | Buat `docs/adr/001-modular-monolith.md` mengikuti format Nygard + Matriks Keputusan + tabel 9 Atribut Kualitas + catatan FK lintas modul dan kondisi peninjauan ulang. |
| **R12** | `README.md` Bagian Arsitektur + `CHANGELOG.md` + panduan Review Arsitektur Silang (`architecture-review`) | **Belum** | `README.md` belum memiliki bagian Arsitektur, tabel modul, maupun tautan C4/ADR; `CHANGELOG.md` belum mencatat perubahan Modul 10. | Tambahkan Bagian Arsitektur di `README.md`, perbarui struktur folder & metrik test, tambah entri Modul 10 di `CHANGELOG.md`, dan sediakan panduan & template issue `architecture-review` di `docs/modul-10/LAPORAN.md`. |

---

## 3. Aktivitas 1 — Matriks Keputusan Pemisahan Service (UMKMHub)

Penilaian 6 driver pemisahan untuk proyek **UMKMHub** (skala `0` = tidak ada, `1` = ada tetapi kecil, `2` = nyata dan mendesak):

| Driver | Skor (0–2) | Bukti / Alasan Spesifik UMKMHub |
|---|---|---|
| **Deployment independen** | **0** | Seluruh aplikasi dikembangkan oleh satu kelompok mahasiswa (Kelompok 1, 1 tim kecil) dengan satu siklus rilis per milestone di satu repository GitHub. Tidak ada modul yang memerlukan jadwal rilis harian terpisah dari modul lain. |
| **Profil skala berbeda** | **1** | Katalog publik (`GET /api/v1/products`, `GET /api/v1/stores`) secara alami lebih banyak dibaca dibanding endpoint mutasi transaksi (`POST /api/v1/orders/checkout`), namun pada skala proyek kampus/demo UMKM beban masih rendah dan cukup ditangani cache/indexing serta penskalaan vertikal/horizontal satu unit Laravel. |
| **Isolasi kegagalan** | **1** | Pengiriman notifikasi perubahan status pesanan dan panggilan HTTP ke API hari libur eksternal (Nager.Date pada `/api/v1/shipping/estimate`) tidak boleh menggagalkan checkout maupun perubahan status pesanan. Untuk API hari libur sudah diatasi dengan pola *timeout + retry + cache + fail-open* di `HolidayClient`; untuk notifikasi cukup diisolasi lewat event & *queue worker* asinkron (Minggu 12) tanpa memecah service jaringan. |
| **Otonomi tim (Hukum Conway)** | **0** | Hanya ada satu tim pengembang dengan komunikasi harian langsung; memecah menjadi banyak repository/service justru menimbulkan *coordination overhead* dan risiko *distributed monolith*. |
| **Teknologi berbeda** | **0** | Seluruh domain UMKMHub (REST API v1, Blade SSR, Sanctum, Eloquent, Scramble, PHPUnit) homogen pada ekosistem PHP 8.5 / Laravel 13; tidak ada komponen ML/AI atau komputasi non-PHP yang menuntut runtime berbeda. |
| **Kepatuhan & keamanan data** | **0** | Pembayaran bersifat simulasi (`PaymentStatus::Pending/Success/Failed/Expired/RefundedSimulation`, bukan pemrosesan kartu kredit PCI-DSS nyata), sehingga tidak ada regulasi pemisahan fisik database per layanan. |
| **Total Skor Manfaat** | **2 dari 12** | Skor sangat rendah (< 6/12); tidak ada driver mendesak bernilai 2. |
| **Kesiapan Operasional (CI/CD, Monitoring, Provisioning)** | **Rendah** | CI pengujian (`api-tests.yml`) sudah tersedia sejak Minggu 10, namun belum ada orkestrasi kontainer (Kubernetes/Docker Swarm), service discovery, distributed tracing (OpenTelemetry), maupun provisioning otomatis per service. |

**Kesimpulan (2 kalimat):**  
Berdasarkan skor manfaat pemisahan yang rendah (**2 dari 12**) dan kesiapan operasional yang masih rendah, UMKMHub **dipertahankan sebagai Modular Monolith** dalam satu unit deployment Laravel dengan batas modul tegas yang ditegakkan oleh kontrak, event, dan `ModuleBoundaryTest`. Kebutuhan isolasi kegagalan notifikasi pesanan akan diselesaikan secara jauh lebih hemat melalui *domain event* (`OrderStatusChanged`) dan *queue worker* asinkron pada Minggu 12, sementara pemisahan ke microservices hanya ditinjau ulang apabila tim berkembang menjadi beberapa tim otonom dan beban skala antarmodul berbeda jauh.

---

## 4. Aktivitas 2 — Peta Modul UMKMHub (7 Bounded Contexts)

Setiap tabel domain di UMKMHub hanya memiliki **tepat satu modul pemilik** (*satu tabel, satu pemilik*), dan arah ketergantungan membentuk **DAG (Directed Acyclic Graph)** tanpa ketergantungan melingkar:

| Modul | Status di Modul 10 | Kemampuan Bisnis | Data / Tabel yang Dimiliki | Endpoint API (`/api/v1/...`) | API Publik (Kontrak / DTO / Event) | Bergantung Pada |
|---|---|---|---|---|---|---|
| **Identity** | Terpetakan *(tetap di `app/`)* | Autentikasi (register, login, logout), profil `/me`, token Sanctum + abilities peran, alamat pengiriman, daftar pengguna admin | `users`, `personal_access_tokens`, `addresses`, `password_reset_tokens`, `sessions` *(+ `customers` legacy)* | `/auth/*`, `/me`, `/addresses*`, `/admin/users` | `UserDirectory` *(dirancang)* | *(tidak ada)* |
| **Store** | Terpetakan *(tetap di `app/`)* | Pendaftaran toko UMKM, etalase toko publik, pengelolaan profil & statistik toko sendiri, review persetujuan/penolakan/suspensi toko | `stores` | `/store-applications`, `/stores`, `/stores/{slug}`, `/my-stores*`, `/admin/store-applications`, `/admin/stores*`, `/admin/stats` | `StoreCatalog` *(dirancang)* | `Identity` |
| **Calendar** | **Direfaktor (`app/Modules/Calendar`)** | Adapter API hari libur nasional eksternal (Nager.Date) dengan timeout, retry, cache, fail-open fallback | Cache `holidays:{country}:{year}` *(tanpa tabel DB)* | *(internal — tanpa endpoint HTTP langsung)* | Kontrak `HolidayCalendar`, DTO `HolidayDateStatus` | *(tidak ada)* |
| **Shipping** | **Direfaktor (`app/Modules/Shipping`)** | Estimasi ongkos kirim dan tanggal kirim/tiba dengan pergeseran hari libur nasional | *(config `umkmhub.shipping_cost`, tanpa tabel DB)* | `GET /shipping/estimate` | Kontrak `ShippingEstimator`, DTO `ShippingEstimate` | `Calendar` (`HolidayCalendar`) |
| **Catalog** | **Direfaktor (`app/Modules/Catalog`)** | Pengelolaan kategori, katalog produk publik, manajemen produk toko, monitoring & update stok OCC | `categories`, `products`, `stocks` | `/categories*`, `/products*`, `/stores/{slug}/products`*, `/my-stores/{store}/products*`, `/my-stores/{store}/stocks*` | Kontrak `ProductCatalog`, Kontrak `ProductUsageChecker` (DIP port), DTO `ProductSummary` | *(tidak ada modul lain di `app/Modules/`)* |
| **Order** | **Direfaktor (`app/Modules/Order`)** | Keranjang belanja lintas toko, checkout atomik + reservasi stok, simulasi pembayaran, pembatalan, transisi status pesanan, kedaluwarsa otomatis | `carts`, `cart_items`, `orders`, `order_items`, `payments` | `/cart*`, `/orders*`, `/my-stores/{store}/orders*` | Event `OrderStatusChanged` *(data primitif + `ShouldDispatchAfterCommit`)* | `Catalog` (`ProductCatalog`, `ProductUsageChecker`, `ProductSummary`) |
| **Notification** | **Direfaktor (`app/Modules/Notification`)** | Pencatatan & pengiriman notifikasi setiap perubahan status pesanan (fondasi queue Minggu 12) | *(log/mail notifikasi; tabel `jobs` siap untuk Minggu 12)* | *(tidak diekspos — hanya mendengar event)* | *(tidak ada)* | `Order` (`OrderStatusChanged`) |

> **Verifikasi Nol Siklus (Acyclic Graph):**  
> `Shipping -> Calendar` (kedalaman 1, tidak balik)  
> `Notification -> Order -> Catalog` (linear 1 arah, tidak ada jalur balik dari `Catalog` ke `Order` maupun dari `Order` ke `Notification`).  
> Pengecekan apakah suatu produk masih dipakai `order_items` sebelum penghapusan produk diselesaikan dengan **Dependency Inversion Principle (DIP)**: `Catalog` mendefinisikan interface `ProductUsageChecker` di `Catalog\Contracts\`, menyediakan default `NullProductUsageChecker` via `bindIf()`, dan `OrderServiceProvider` mengikat implementasi `EloquentProductUsageChecker` — sehingga `Catalog` **tidak pernah mengimpor satu pun kelas dari modul `Order`**.

---

## 5. Keputusan Desain & Penanganan Ketidakkonsistenan Modul

1. **Basis Branch (`feature/api-testing` vs tag `v1.2.0` / `main`)**:
   - Modul 10 menyebut basis `tag v1.2.0` dan *"test suite Minggu 10 / workflow CI Minggu 10"*. Pada repository UMKMHub saat ini, tag terbaru adalah `v1.1.0`, `origin/main` berhenti di Modul 08 (`266fa76`), sedangkan seluruh hasil Modul 09 / Minggu 10 (`88` test PHPUnit, Postman/Newman, OpenAPI v1.5.0, `.github/workflows/api-tests.yml`) berada di branch lokal `feature/api-testing` (`e084090`).
   - **Keputusan**: Branch `feature/modular-architecture` dibuat dari `feature/api-testing` (`e084090`) agar seluruh jaringan pengaman test dan CI Minggu 10 langsung tersedia sesuai instruksi modul.
2. **Cakupan Modul yang Direfaktor (5 Modul vs Minimal 2 Modul)**:
   - Kriteria minimum mensyaratkan minimal 2 modul di `app/Modules/` + 1 kontrak/DTO + 1 event, dan Persiapan Minggu 12 mensyaratkan modul `Notification` beserta event domain.
   - **Keputusan**: Refaktor **5 modul lengkap** (`Calendar`, `Shipping`, `Catalog`, `Order`, `Notification`) sehingga seluruh alur inti UMKMHub yang saling berinteraksi (`Shipping → Calendar` dan `Notification → Order → Catalog`) benar-benar dibatasi oleh kontrak, DTO `readonly`, event primitif, dan `ModuleBoundaryTest`. Modul `Identity` dan `Store` tetap berada di `app/` (terpetakan lengkap di Peta Modul dan C4 Level 3) sesuai prinsip refaktor bertahap tanpa *big bang rewrite*.
3. **Menghapus Relasi Eloquent Lintas Modul pada `CartItem`, `OrderItem`, dan `Product`**:
   - Sebelumnya `CartItem::product()`, `OrderItem::product()`, dan `Product::orderItems()` membuat *coupling* langsung antar Model Eloquent `Catalog` dan `Order`.
   - **Keputusan**:
     - `OrderService` dan `CartService` menggunakan `ProductCatalog` (`find()`, `findMany()`, `reserveStock()`, `restoreStock()`) yang mengembalikan DTO `ProductSummary` (`final readonly class`).
     - `CartItem` menyimpan referensi `product_id` saja dan `CartService::getCart()` menyematkan ringkasan DTO `ProductSummary` melalui *batch lookup* `findMany()` (sekaligus mencegah N+1 query); `CartItemResource` serta Blade `cart.blade.php` & `checkout/index.blade.php` membaca data dari `ProductSummary` sehingga output API/Web 100% identik tanpa menyentuh Model `Product`.
     - `ProductService::delete()` memakai port `ProductUsageChecker` (DIP) sehingga `Catalog` tetap 0 dependensi ke `Order`.
4. **Kompatibilitas Factory, Migration, Policy & Scramble**:
   - Migrasi milik `Catalog` (5 file) dan `Order` (5 file) dipindah ke `app/Modules/Catalog/database/migrations/` dan `app/Modules/Order/database/migrations/` dan dimuat melalui `$this->loadMigrationsFrom(...)`. Nama file dan urutan timestamp tetap sama sehingga `Migrator` Laravel mengeksekusinya dalam urutan kronologis identik tanpa merusak tabel `migrations`.
   - Setiap Model yang dipindah mendefinisikan `protected static function newFactory()` dan Factory-nya menetapkan `protected $model = ...::class;` agar seluruh `Factory` dan test lama berjalan mulus.
   - `ProductPolicy`, `OrderPolicy`, dan `CartItemPolicy` didaftarkan langsung di masing-masing Service Provider modul (`CatalogServiceProvider` dan `OrderServiceProvider`), bukan lagi menumpuk di `AppServiceProvider`.
5. **Fitness Function Tanpa Menambah Dependensi Baru (`ModuleBoundaryTest` vs Deptrac)**:
   - Aturan proyek melarang perubahan `composer.json` tanpa persetujuan, dan Modul 10 menempatkan `deptrac/deptrac` sebagai *pengayaan*.
   - **Keputusan**: Perkuat `tests/Unit/ModuleBoundaryTest.php` melampaui regex satu baris bawaan contoh modul agar juga menangkap *grouped use* (`use App\Modules\X\{...}`), pemanggilan FQCN inline (`\App\Modules\X\...`), aturan arah ketergantungan (*allowed dependencies* setara `deptrac.yaml`), deteksi siklus graf, serta unit test terisolasi yang membuktikan pelanggaran batas benar-benar ditolak.
6. **Kontrak OpenAPI & Versi API**:
   - Refaktor arsitektur internal tidak mengubah URL, status code, maupun struktur payload API (`docs/openapi.yaml` tetap pada versi `1.5.0`, lolos Redocly lint & Prism proxy `--errors`).
7. **Versi Runtime Proyek**:
   - Mengikuti proyek (`PHP 8.5.6`, `Laravel 13.40.0`, `PHPUnit 12.5.43`), bukan menurunkan ke Laravel 11/12.
