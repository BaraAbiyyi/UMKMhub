# RENCANA IMPLEMENTASI — MODUL 10 (Arsitektur Modular Monolith UMKMHub)

Rencana disusun berurutan sesuai prinsip refaktor bertahap Modul 10 (**satu modul per commit**, seluruh test hijau di setiap tahap).

---

## Langkah 1 — Modul `Calendar` (`app/Modules/Calendar`) `[Menutup: R1, R3, R4, R5, R8]`
- **File baru**:
  - `app/Modules/Calendar/Contracts/HolidayCalendar.php` (`isHoliday`, `holidays`, `checkDate`)
  - `app/Modules/Calendar/Data/HolidayDateStatus.php` (`final readonly class` DTO)
  - `app/Modules/Calendar/Services/HolidayClient.php` (`implements HolidayCalendar`, mempertahankan timeout, retry, cache, fail-open fallback)
  - `app/Modules/Calendar/Providers/CalendarServiceProvider.php` (mengikat `HolidayCalendar::class` → `HolidayClient::class`)
- **File diubah / dihapus**:
  - `bootstrap/providers.php` (daftarkan `CalendarServiceProvider`)
  - `app/Services/ShippingEstimateService.php` (sementara injeksi `HolidayCalendar` sampai langkah 2)
  - Hapus `app/Services/External/HolidayClient.php`
  - Perbarui namespace di `tests/Feature/HolidayClientTest.php`, `tests/Feature/HolidayClientResilienceTest.php`, `tests/Feature/ShippingAndOrderMockTest.php`
- **Verifikasi & Commit**: Jalankan PHPUnit suite → commit `refactor(calendar): extract Calendar module with HolidayCalendar contract and DTO`.

## Langkah 2 — Modul `Shipping` (`app/Modules/Shipping`) `[Menutup: R1, R4, R5, R8]`
- **File baru**:
  - `app/Modules/Shipping/Contracts/ShippingEstimator.php`
  - `app/Modules/Shipping/Data/ShippingEstimate.php` (`final readonly class` DTO + `toArray()`)
  - `app/Modules/Shipping/Services/ShippingEstimateService.php` (`implements ShippingEstimator`, bergantung pada `HolidayCalendar` bukan `HolidayClient`)
  - `app/Modules/Shipping/Http/Requests/EstimateShippingRequest.php`
  - `app/Modules/Shipping/Http/Controllers/ShippingEstimateController.php` (menginjeksi kontrak `ShippingEstimator`)
  - `app/Modules/Shipping/routes/api.php` (`GET /shipping/estimate` → `v1.shipping.estimate`)
  - `app/Modules/Shipping/Providers/ShippingServiceProvider.php` (binding + route prefix `api/v1` + middleware `['api', 'throttle:api']` + name `v1.`)
- **File diubah / dihapus**:
  - `bootstrap/providers.php` (daftarkan `ShippingServiceProvider`)
  - `routes/api.php` (hapus rute `/shipping/estimate` yang sudah dipindah ke modul)
  - Hapus `app/Services/ShippingEstimateService.php`, `app/Http/Controllers/Api/V1/ShippingEstimateController.php`, `app/Http/Requests/Shipping/EstimateShippingRequest.php`
- **Verifikasi & Commit**: Jalankan PHPUnit suite & `php artisan route:list --path=api/v1/shipping` → commit `refactor(shipping): extract Shipping module consuming HolidayCalendar contract`.

## Langkah 3 — Modul `Catalog` (`app/Modules/Catalog`) `[Menutup: R1, R3, R4, R5, R8]`
- **Migrasi dipindah ke `app/Modules/Catalog/database/migrations/`**:
  - `2026_10_24_091120_create_categories_table.php`
  - `2026_10_24_091127_create_products_table.php`
  - `2026_10_24_091142_create_stocks_table.php`
  - `2026_11_03_201255_add_store_id_and_image_path_to_products_table.php`
  - `2026_11_29_000001_add_unique_product_id_to_stocks_table.php`
- **Model, Kontrak, DTO, Policy, Service, HTTP, Routes & Provider baru di `app/Modules/Catalog/`**:
  - `Models/{Category,Product,Stock}.php` (dengan `newFactory()`, tanpa relasi ke `OrderItem`)
  - `Contracts/{ProductCatalog,ProductUsageChecker}.php`
  - `Data/ProductSummary.php` (`final readonly class` DTO)
  - `Policies/ProductPolicy.php`
  - `Services/{CategoryService,ProductService,StockService,EloquentProductCatalog,NullProductUsageChecker}.php`
  - `Http/Requests/{StoreCategoryRequest,UpdateCategoryRequest,IndexProductRequest,StoreMyProductRequest,UpdateMyProductRequest,IndexStockRequest,UpdateStockRequest}.php`
  - `Http/Resources/{CategoryResource,ProductResource,StockResource}.php`
  - `Http/Controllers/{CategoryController,ProductController,MyStoreProductController,MyStoreStockController}.php`
  - `routes/api.php` (`/categories*`, `/products*`, `/my-stores/{store}/products*`, `/my-stores/{store}/stocks*`)
  - `Providers/CatalogServiceProvider.php` (singleton `ProductCatalog`, `bindIf` `ProductUsageChecker`, `Gate::policy(Product::class, ProductPolicy::class)`, `loadMigrationsFrom`, `Route::middleware(['api', 'throttle:api'])->prefix('api/v1')->name('v1.')`)
- **Pembaruan konsumen & cleanup file lama**:
  - `bootstrap/providers.php`, `app/Providers/AppServiceProvider.php`, `routes/api.php`
  - Pembaruan import di `app/Models/{Store,CartItem,OrderItem}.php`, `app/Services/{CartService,OrderService}.php`, `app/Http/Controllers/{Api/V1/PublicStoreController,Api/V1/Admin/StatController,Api/V1/StockController,Web/*}.php`, `database/factories/*`, `database/seeders/DatabaseSeeder.php`, dan `tests/Feature/*`
  - Hapus file lama yang dipindah ke `app/Modules/Catalog/`
- **Verifikasi & Commit**: Jalankan PHPUnit suite & `php artisan route:list` → commit `refactor(catalog): extract Catalog module with ProductCatalog contract and ProductSummary DTO`.

## Langkah 4 — Modul `Order` & `Notification` (`app/Modules/Order`, `app/Modules/Notification`) `[Menutup: R1, R3, R4, R5, R6, R8]`
- **Migrasi dipindah ke `app/Modules/Order/database/migrations/`**:
  - `2026_10_24_091204_create_orders_table.php`
  - `2026_10_24_091212_create_order_items_table.php`
  - `2026_11_03_201258_create_carts_and_cart_items_tables.php`
  - `2026_11_03_201259_update_orders_and_order_items_tables_for_v2.php`
  - `2026_11_03_201300_create_payments_table.php`
- **Modul `Order` (`app/Modules/Order/`)**:
  - `Events/OrderStatusChanged.php` (hanya data primitif: `orderId`, `orderCode`, `buyerId`, `storeId`, `previousStatus`, `newStatus`, `occurredAt`, `implements ShouldDispatchAfterCommit`)
  - `Models/{Cart,CartItem,Order,OrderItem,Payment}.php` (tanpa import `Catalog\Models\*`! `CartItem` menyimpan transient `?ProductSummary $productSummary`)
  - `Policies/{OrderPolicy,CartItemPolicy}.php`
  - `Services/{CartService,OrderService,EloquentProductUsageChecker}.php` (bergantung **hanya** pada `Catalog\Contracts\ProductCatalog`, `Catalog\Contracts\ProductUsageChecker`, dan `Catalog\Data\ProductSummary`; memancarkan `OrderStatusChanged` saat `simulatePayment`, `cancel`, `updateStatus`, `expireOverdueOrders`)
  - `Http/Requests/{StoreCartItemRequest,UpdateCartItemRequest,CheckoutRequest,SimulatePaymentRequest}.php`
  - `Http/Resources/{CartItemResource,OrderResource,OrderItemResource}.php`
  - `Http/Controllers/{CartController,OrderController,MyStoreOrderController}.php`
  - `routes/api.php` (`/cart*`, `/orders*`, `/my-stores/{store}/orders*`)
  - `Providers/OrderServiceProvider.php` (singleton `ProductUsageChecker` → `EloquentProductUsageChecker`, policy `Order` & `CartItem`, `loadMigrationsFrom`, routes `api/v1`)
- **Modul `Notification` (`app/Modules/Notification/`)**:
  - `Listeners/RecordOrderStatusNotification.php` (menangani `OrderStatusChanged`, menulis structured `Log::info` tanpa menyentuh Model `Order`, siap ditambahkan `ShouldQueue` pada Minggu 12)
  - `Providers/NotificationServiceProvider.php` (`Event::listen(OrderStatusChanged::class, RecordOrderStatusNotification::class)`)
- **Pembaruan konsumen & Blade**:
  - `bootstrap/providers.php`, `app/Providers/AppServiceProvider.php`, `routes/api.php`, `routes/console.php`
  - `app/Models/{User,Store}.php`, `app/Http/Controllers/{Api/V1/Admin/StatController,Api/V1/MyStoreController,Web/*}.php`
  - `resources/views/pages/cart.blade.php` & `resources/views/pages/checkout/index.blade.php` (gunakan `$item->productSummary`)
  - `database/factories/OrderFactory.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/*`
  - Hapus file lama yang dipindah ke `app/Modules/Order/`
- **Verifikasi & Commit**: Jalankan PHPUnit suite → commit 1 untuk `Order` (`refactor(order): extract Order module consuming ProductCatalog and emitting OrderStatusChanged`) dan commit 2 untuk `Notification` (`feat(notification): add Notification module listening to OrderStatusChanged event`).

## Langkah 5 — Fitness Function, Test Modularitas & CI Gate `[Menutup: R5, R6, R7, R8]`
- **File baru**:
  - `tests/Unit/ModuleBoundaryTest.php` (DataProvider atas semua file `app/Modules/*.php`: cek hanya `Contracts`/`Data`/`Events` untuk modul lain termasuk grouped `use` & FQCN inline, cek aturan arah dependensi modul, cek ketiadaan siklus, dan unit test kasus gagal pelanggaran batas)
  - `tests/Feature/ModularArchitectureTest.php` (menguji kontrak `ProductCatalog` + `ProductSummary` DTO, `HolidayCalendar` + `HolidayDateStatus` DTO, `ShippingEstimator` + `ShippingEstimate` DTO, pemancaran event `OrderStatusChanged` hanya saat transaksi commit dan TIDAK saat transaksi gagal/rollback, serta pemanggilan listener `RecordOrderStatusNotification` via `Log::shouldReceive('info')`)
- **Demonstrasi Merah→Hijau (Aktivitas 4.1)**:
  - Sementara tambahkan `use App\Modules\Catalog\Models\Product;` di `OrderService.php`, jalankan `ModuleBoundaryTest` untuk membuktikan test **MERAH** dengan pesan `"Modul Order melanggar batas: ..."`, catat bukti output, lalu hapus pelanggaran dan buktikan **HIJAU**.
- **CI Workflow**:
  - Perbarui `.github/workflows/api-tests.yml` menambahkan job `architecture-test` (`php vendor/phpunit/phpunit/phpunit tests/Unit/ModuleBoundaryTest.php`) dan memasukkan ke `needs:` job `newman`.
- **Verifikasi & Commit**: Jalankan seluruh PHPUnit suite + Pint → commit `test(architecture): add ModuleBoundaryTest fitness function, modular contract/event tests, and CI gate`.

## Langkah 6 — Diagram C4 (L1–L3), Alternatif Microservices (`.mmd` + `.png`) & ADR-001 `[Menutup: R2, R9, R10, R11]`
- **File baru di `docs/architecture/`**:
  - `docs/architecture/c4-level1-context.{mmd,png}`
  - `docs/architecture/c4-level2-container.{mmd,png}`
  - `docs/architecture/c4-level3-component.{mmd,png}`
  - `docs/architecture/alt-microservices-container.{mmd,png}`
  - `docs/architecture/README.md` (daftar komponen tambahan microservices, perbandingan Modular Monolith vs Microservices, 8 fallacies pada UMKMHub, strategi *Strangler Fig*)
- **File baru di `docs/adr/`**:
  - `docs/adr/001-modular-monolith.md` (Konteks, Opsi, Matriks Keputusan 6 driver, Evaluasi Trade-off 9 Atribut Kualitas, Keputusan, Konsekuensi termasuk FK lintas modul, Kondisi Peninjauan Ulang)
- **Verifikasi Visual & Commit**: Periksa setiap file `.png` dengan `read_file` untuk memastikan label, legenda, judul, tanggal, dan tata letak tajam tanpa teks terpotong → commit `docs(architecture): add C4 Level 1-3 diagrams, microservices alternative, and ADR-001`.

## Langkah 7 — Pembaruan README, CHANGELOG, Verifikasi Menyeluruh & Laporan `[Menutup: R8, R12]`
- Perbarui `README.md` (Bagian Arsitektur: ringkasan gaya, tabel 7 modul lengkap, tautan diagram & ADR, struktur folder terbaru, perintah test arsitektur, dan Tabel Metrik Pengujian Terakhir).
- Perbarui `CHANGELOG.md` dengan entri perubahan arsitektur Modul 10.
- Jalankan **Fase 5 Verifikasi Penuh**:
  1. `php vendor/phpunit/phpunit/phpunit` (semua lulus 100%)
  2. `php vendor/bin/pint --dirty --format agent`
  3. `.\node_modules\.bin\redocly lint docs/openapi.yaml` (`0` error, `0` warning)
  4. `php artisan route:list --path=api` (verifikasi 48 endpoint & middleware identik)
  5. Uji Newman + Stoplight Prism proxy (`--errors`) pada DB SQLite terisolasi (`migrate:fresh --seed`) — pastikan `0` failed dan `0` `sl-violations`
  6. Uji HTTP manual (`curl.exe`) untuk skenario: tanpa kredensial (`401`), peran salah (`403`), data milik orang lain (`404`), dan rate limit terlampaui (`429`)
  7. Verifikasi `git status` bersih dari `.env`, token, atau file sampah
- Tulis `docs/modul-10/LAPORAN.md` (ringkasan, tabel R1–R12 → bukti nyata, hasil seluruh pengujian, panduan Review Arsitektur Silang `architecture-review`, estimasi skor rubrik jujur, draf PR).
- Commit akhir mencakup seluruh file dokumen/perubahan yang tersisa (`docs(modul-10): update README architecture section, CHANGELOG, and modul-10 report`).
