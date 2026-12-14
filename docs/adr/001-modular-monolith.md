# ADR-001: Mempertahankan Arsitektur Modular Monolith untuk UMKMHub

- **Status**: Diterima (`2026-12-14`)
- **Pengambil Keputusan**: Kelompok 1 — Tim Pengembang UMKMHub (Mata Kuliah Pemrograman Web Service)
- **Keterkaitan Milestone**: Pembuka Milestone M5 – Reliability & Performance (Modul 10 / Minggu 11)

---

## 1. Konteks

UMKMHub adalah platform marketplace UMKM multi-toko (Web Blade SSR + REST API v1 dengan 48 endpoint, 11 tabel domain, autentikasi Sanctum RBAC + abilities, anti-BOLA, OCC stok, dan integrasi API eksternal hari libur Nager.Date). Sampai akhir Minggu 10 (Milestone M4, versi OpenAPI `1.5.0`), aplikasi telah memiliki 88 feature/unit test PHPUnit, koleksi Postman/Newman + validasi kontrak Prism proxy, serta CI GitHub Actions (`.github/workflows/api-tests.yml`), namun struktur kode masih berbentuk monolith berlapis tanpa batas internal antar-domain:

- `OrderService` dan `CartService` mengakses langsung Model Eloquent `Product` dan `Stock`, serta `Product` memiliki relasi balik langsung ke `OrderItem` (ketergantungan dua arah).
- `ShippingEstimateService` bergantung pada kelas konkret `App\Services\External\HolidayClient`, bukan kontrak publik.
- Belum ada mekanisme event satu arah dan modul notifikasi untuk memisahkan efek samping perubahan status pesanan (persiapan queue asinkron Minggu 12).
- Seluruh aplikasi dikembangkan oleh satu tim mahasiswa kecil dengan satu jadwal rilis; CI pengujian sudah ada, tetapi infrastruktur monitoring terdistribusi, provisioning otomatis per service, dan orkestrasi kontainer (Kubernetes) belum tersedia.

---

## 2. Opsi yang Dipertimbangkan

1. **Opsi 1 — Monolith berlapis tanpa batas internal (kondisi v1.5.0)**  
   Mempertahankan struktur `app/Models/` & `app/Services/` saat ini tanpa isolasi modul.
2. **Opsi 2 — Modular Monolith dengan kontrak, DTO `readonly`, domain event, dan `ModuleBoundaryTest`**  
   Tetap 1 unit deployment Laravel dan 1 database, tetapi membagi domain ke `app/Modules/*` (`Calendar`, `Shipping`, `Catalog`, `Order`, `Notification`, dengan `Identity` dan `Store` terpetakan untuk tahap lanjutan), menerapkan prinsip *satu tabel, satu pemilik*, komunikasi sinkron melalui interface + DTO `readonly`, komunikasi satu arah melalui event primitif (`OrderStatusChanged`), dan menegakkan batasnya otomatis lewat *fitness function* di CI.
3. **Opsi 3 — Microservices penuh (6 layanan terpisah)**  
   Memecah `Identity`, `Store`, `Catalog`, `Order`, `Shipping & Calendar`, dan `Notification` menjadi 6 aplikasi, database per service, API Gateway, Service Discovery, dan Message Broker.

---

## 3. Matriks Keputusan Pemisahan Service

Penilaian 6 driver pemisahan (skor `0` = tidak ada, `1` = ada tetapi kecil, `2` = nyata dan mendesak):

| Kriteria / Driver | Skor UMKMHub (0–2) | Bukti / Alasan |
|---|---|---|
| **Deployment independen** | **0** | Satu tim kecil (Kelompok 1), satu jadwal rilis per milestone di satu repository; tidak ada kebutuhan merilis modul secara terpisah setiap hari. |
| **Profil skala berbeda** | **1** | Endpoint baca katalog publik (`/api/v1/products`) berpotensi lebih sering diakses dibanding checkout, namun pada beban skala proyek/UMKM awal masih memadai dengan caching & scaling satu aplikasi. |
| **Isolasi kegagalan** | **1** | Pengiriman notifikasi pesanan dan panggilan API eksternal Nager.Date tidak boleh menggagalkan transaksi inti. API eksternal sudah memakai pola *timeout + retry + cache + fail-open*; notifikasi cukup diisolasi lewat event + *queue worker* Minggu 12. |
| **Otonomi tim (Hukum Conway)** | **0** | Satu tim dengan komunikasi harian langsung; memecah ke banyak service hanya menambah overhead koordinasi tanpa manfaat otonomi tim. |
| **Teknologi berbeda** | **0** | Seluruh komponen sistem homogen pada PHP 8.5 + Laravel 13; tidak ada komponen ML/komputasi runtime lain. |
| **Kepatuhan & keamanan data** | **0** | Pembayaran bersifat simulasi (`PaymentStatus::*`), bukan transaksi finansial PCI-DSS yang mewajibkan isolasi fisik server/database. |
| **Total Skor Manfaat** | **2 dari 12** | Jauh di bawah ambang pembenaran pemisahan service. |
| **Kesiapan Operasional (CI/CD, Monitoring, Provisioning)** | **Rendah** | CI pengujian tersedia (`.github/workflows/api-tests.yml`), tetapi belum ada provisioning otomatis multi-service, service discovery, maupun distributed tracing. |

---

## 4. Evaluasi *Trade-off* Atribut Kualitas

| Atribut Kualitas | Modular Monolith (Opsi 2) | Microservices (Opsi 3) | Prioritas UMKMHub |
|---|---|---|---|
| **Kesederhanaan pengembangan** | Tinggi | Rendah | **Tinggi** |
| **Kemudahan deployment** | Tinggi (1 unit deployment) | Rendah (≥ 6 pipeline + orkestrasi) | **Tinggi** |
| **Kinerja (latensi)** | Tinggi (*in-process*, nanodetik) | Sedang (banyak hop jaringan & serialisasi) | **Sedang** |
| **Skalabilitas granular** | Rendah (skala per aplikasi) | Tinggi (skala per service) | **Rendah** |
| **Isolasi kegagalan** | Sedang (dibantu queue Minggu 12 & fail-open HTTP client) | Tinggi (bila circuit breaker & bulkhead benar) | **Sedang** |
| **Konsistensi data** | Tinggi (ACID lokal `DB::transaction()` pada checkout & stok OCC) | Rendah–sedang (*eventual consistency* + pola Saga) | **Tinggi** |
| **Testability** | Tinggi (PHPUnit + Newman/Prism cepat dalam 1 suite) | Sedang (butuh contract test antar-service & environment terpadu) | **Tinggi** |
| **Otonomi tim** | Sedang (batas modul jelas per folder) | Tinggi (repo/deploy per tim) | **Rendah** |
| **Biaya infrastruktur** | Rendah | Tinggi (gateway, broker, multi-DB, tracing) | **Tinggi** *(anggaran terbatas)* |

Dengan bobot prioritas UMKMHub saat ini, **Modular Monolith unggul pada seluruh atribut berprioritas tinggi** (kesederhanaan, kemudahan deployment, konsistensi ACID checkout/stok, testability, dan biaya rendah), sementara keunggulan microservices berada pada atribut berprioritas rendah (skalabilitas granular dan otonomi banyak tim).

---

## 5. Keputusan

**Dipilih Opsi 2 — Mempertahankan UMKMHub sebagai Modular Monolith** dengan batas modul tegas di `app/Modules/` yang ditegakkan oleh kontrak, DTO `readonly`, domain event primitif, dan `tests/Unit/ModuleBoundaryTest.php` di CI.

Kebutuhan isolasi kegagalan notifikasi perubahan status pesanan diselesaikan melalui event `App\Modules\Order\Events\OrderStatusChanged` yang didengarkan modul `Notification` (disiapkan untuk *queue worker* asinkron pada Minggu 12), tanpa membayar biaya jaringan dan kompleksitas microservices. Rancangan alternatif microservices tetap didokumentasikan pada [`docs/architecture/alt-microservices-container.mmd`](../architecture/alt-microservices-container.mmd) sebagai acuan evolusi **Strangler Fig** bila suatu saat sistem perlu dipecah.

---

## 6. Konsekuensi

### Positif (`+`)
- **Satu unit deployment & satu pipeline CI** tetap sederhana, cepat, dan murah dioperasikan oleh satu tim kecil.
- **Transaksi ACID lokal tetap terjaga** untuk alur checkout atomik multi-toko + pemotongan stok `lockForUpdate()` melalui kontrak `ProductCatalog::reserveStock()` tanpa memerlukan kompensasi Saga lintas jaringan.
- **Latensi antarmodul tetap *in-process***, dan seluruh 48 endpoint API v1 tetap mempertahankan URL, status code, serta kontrak OpenAPI `1.5.0` tanpa perubahan dari sudut pandang klien.
- **Ketergantungan antarmodul satu arah & asiklik** (`Shipping → Calendar`, `Notification → Order → Catalog`), dengan modul `Notification` sudah siap dipindah ke queue (Minggu 12) atau diekstrak paling awal via *Strangler Fig* karena tidak ada satu pun modul lain yang bergantung padanya.
- **Batas modul ditegakkan otomatis di CI** melalui job `architecture-test` (`ModuleBoundaryTest`), bukan sekadar konvensi di README.

### Negatif & Utang Teknis yang Diterima (`-`)
- Seluruh modul tetap diskalakan bersama sebagai satu proses aplikasi PHP/Laravel.
- Disiplin batas modul bergantung pada kelengkapan *fitness function* (`ModuleBoundaryTest`) dan konsistensi review PR; modul `Identity` dan `Store` masih berada di `app/` dan memerlukan tahap refaktor lanjutan agar 100% modul berada di `app/Modules/`.
- **Foreign key lintas modul di level skema database** (yaitu `products.store_id -> stores.id`, `cart_items.product_id -> products.id`, `order_items.product_id -> products.id`, `orders.user_id -> users.id`, dan `orders.store_id -> stores.id`) **sengaja dipertahankan** pada tahap Modular Monolith untuk menjaga integritas referensial database. Tim mencatat secara eksplisit bahwa **foreign key lintas modul tersebut adalah komponen pertama yang wajib dilepas** (diganti referensi ID logis + sinkronisasi event/snapshot) apabila salah satu modul kelak diekstrak menjadi microservice dengan database terpisah.

---

## 7. Kondisi Peninjauan Ulang

Keputusan ADR-001 ini wajib ditinjau ulang dan diganti dengan **ADR-002** apabila minimal salah satu kondisi berikut terpenuhi:
1. Jumlah tim pengembang tumbuh menjadi **lebih dari 2 tim otonom** yang terhambat saat merilis pada satu repository/pipeline yang sama.
2. Terjadi perbedaan profil beban skala ekstrem (misalnya trafik baca katalog publik > 10× beban checkout secara konsisten) yang membuat penskalaan satu aplikasi tidak lagi efisien.
3. Pembayaran beralih dari mode simulasi ke integrasi **payment gateway / data finansial teregulasi** yang menuntut pemisahan fisik jaringan, audit khusus, atau isolasi kepatuhan tersendiri.
4. Prasyarat operasional microservices (provisioning otomatis, monitoring & distributed tracing, serta CI/CD terpisah) telah tersedia dan dikuasai tim.
