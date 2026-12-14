# Dokumentasi Arsitektur UMKMHub (C4 Model & Alternatif Microservices)

Tanggal pembaruan: `2026-12-14`  
Keputusan arsitektur resmi: [ADR-001: Mempertahankan Arsitektur Modular Monolith](../adr/001-modular-monolith.md)

---

## 1. Daftar Diagram Arsitektur

| Level / Jenis | Sumber Mermaid (`.mmd`) | Ekspor Gambar (`.png`) | Audiens & Fokus |
|---|---|---|---|
| **C4 Level 1 — System Context** | [`c4-level1-context.mmd`](c4-level1-context.mmd) | [`c4-level1-context.png`](c4-level1-context.png) | Non-teknis & tim: aktor (`Customer`, `Admin UMKM`, `Superadmin`), sistem `UMKMHub`, dan sistem eksternal (`Nager.Date Holiday API`, `Mail/SMTP`). |
| **C4 Level 2 — Container** | [`c4-level2-container.mmd`](c4-level2-container.mmd) | [`c4-level2-container.png`](c4-level2-container.png) | Pengembang & operasional: unit deployment tunggal Laravel 13, database relasional, cache/queue store, dan rencana Queue Worker Minggu 12. |
| **C4 Level 3 — Component (Modul)** | [`c4-level3-component.mmd`](c4-level3-component.mmd) | [`c4-level3-component.png`](c4-level3-component.png) | Pengembang: 7 bounded context UMKMHub (`Calendar`, `Shipping`, `Catalog`, `Order`, `Notification` di `app/Modules/*`, plus `Identity` & `Store`), kontrak publik, event, dan `ModuleBoundaryTest`. |
| **Rancangan Alternatif Microservices** | [`alt-microservices-container.mmd`](alt-microservices-container.mmd) | [`alt-microservices-container.png`](alt-microservices-container.png) | Evaluasi arsitektur alternatif (tidak diimplementasikan): 6 service independen, API Gateway, Service Discovery, Database per Service, Message Broker, dan Observability terdistribusi. |

---

## 2. Daftar Komponen Tambahan yang Dibutuhkan Bila Dipecah ke Microservices

Sesuai Sub-CPMK-9, apabila UMKMHub suatu saat dipecah menjadi 6 microservices terpisah, tim wajib membangun dan mengoperasikan komponen infrastruktur tambahan berikut:

| Komponen Tambahan | Fungsi di Arsitektur Microservices | Contoh Alat | Padanan Lebih Hemat di Modular Monolith UMKMHub |
|---|---|---|---|
| **API Gateway** | Satu pintu masuk untuk klien: routing `/api/v1/*` ke 6 service, validasi token/JWT, rate limiting, CORS, terminasi TLS | Kong, NGINX, Traefik, AWS API Gateway | Router Laravel + middleware (`auth:sanctum`, `throttle:*`, `config/cors.php`) |
| **Service Discovery** | Menemukan alamat `host:port` instance service yang dinamis saat scaling/restart | Consul, Eureka, Kubernetes DNS | Tidak perlu — pemanggilan antarmodul berlangsung *in-process* lewat Service Container Laravel |
| **Database per Service** | Memisahkan fisik DB (`DB Identity`, `DB Store`, `DB Catalog`, `DB Order`, `DB Notification`) dan melepas seluruh foreign key lintas modul | MySQL / PostgreSQL terpisah per service | Satu DB relasional dengan aturan ketat *satu tabel, satu pemilik* yang ditegakkan `ModuleBoundaryTest` |
| **Message Broker** | Perantara pesan asinkron untuk event `OrderStatusChanged` & kompensasi stok (*Saga*) tanpa coupling jaringan langsung | RabbitMQ, Apache Kafka, Redis Streams | Event Laravel (`OrderStatusChanged`) + Queue Worker database (`jobs`) pada Minggu 12 |
| **Pola Ketahanan (*Resilience*)** | Timeout, retry, circuit breaker, dan bulkhead untuk setiap panggilan HTTP antar-service (mis. `Order -> Catalog`) | Resilience4j, Envoy, Istio | Timeout/retry/fail-open hanya dibutuhkan di batas eksternal (`HolidayClient`) |
| **Observability Terdistribusi** | Melacak satu alur checkout yang melintasi 3–4 service berbeda via *correlation/trace ID* | OpenTelemetry, Jaeger, Prometheus, Grafana | Log terstruktur Laravel + request ID (Minggu 14) |

---

## 3. Perbandingan Modular Monolith (Aktif) vs Alternatif Microservices pada UMKMHub

| Skenario UMKMHub | Modular Monolith (Saat Ini) | Alternatif Microservices (Tidak Diimplementasikan) |
|---|---|---|
| **Checkout cek produk & potong stok OCC** | `ProductCatalog::reserveStock()` *in-process* dalam satu `DB::transaction()` (ACID) | HTTP sinkron `Order -> Catalog` + timeout, retry, circuit breaker; perlu pola **Saga** & aksi kompensasi bila langkah berikutnya gagal |
| **Bila Catalog gagal / down** | Tidak mungkin terpisah (satu proses aplikasi) | `Order Service` harus mengembalikan `503 Service Unavailable` atau menerapkan fallback/circuit breaker |
| **Notifikasi perubahan status pesanan** | Event `OrderStatusChanged` in-process (siap dipindah ke Laravel Queue Minggu 12) | Publish ke Message Broker (RabbitMQ/Redis Streams); `Notification Service` men-consume secara asinkron |
| **Integritas referensi `product_id` / `store_id` di `orders`** | Foreign key lintas modul masih dapat dipertahankan sementara (dicatat di ADR-001) | Seluruh FK lintas DB dilepas; `Order Service` menyimpan snapshot / salinan lokal yang disinkronkan via event |
| **Autentikasi & Otorisasi Sanctum** | Middleware `auth:sanctum`, `role:*`, `abilities:*`, Policy langsung di satu proses | Validasi token di API Gateway, identitas & abilities diteruskan melalui header bertanda tangan/JWT internal |
| **Pengujian integrasi & kontrak** | 1 suite PHPUnit + Newman/Prism (`api-tests.yml`) | Contract test antar-service (mis. Pact) + environment terpadu multi-container |
| **CI/CD & Deployment** | 1 repository, 1 pipeline, 1 unit deploy | ≥ 6 pipeline terpisah + orkestrasi kontainer (Docker Compose / Kubernetes) |

---

## 4. Analisis 8 *Fallacies of Distributed Computing* pada UMKMHub

| Asumsi Keliru (*Fallacy*) | Dampak Konkret Bila UMKMHub Dipecah ke Microservices |
|---|---|
| 1. **Jaringan selalu andal** | `POST /api/v1/orders/checkout` bisa gagal di tengah jalan setelah stok dipotong di `Catalog Service` karena koneksi ke `Order Service` putus → butuh idempotency key & kompensasi Saga. |
| 2. **Latensi nol** | Satu request checkout perlu menghubungi `Identity` (alamat), `Store` (status toko), dan `Catalog` (harga & reservasi stok) lewat jaringan → waktu respons melonjak beberapa kali lipat. |
| 3. **Bandwidth tak terbatas** | Serialisasi JSON berulang untuk katalog produk dan daftar pesanan lintas service menambah beban jaringan internal dan CPU. |
| 4. **Jaringan aman** | Trafik internal `Order -> Catalog` dapat disadap bila tidak dienkripsi (mTLS) dan diautentikasi antar-service. |
| 5. **Topologi tidak berubah** | Alamat IP container `Catalog Service` berubah saat restart/scaling → memerlukan Service Discovery. |
| 6. **Ada satu administrator** | Konfigurasi `.env`, secret database, dan batas rate limit tersebar di 6 layanan terpisah. |
| 7. **Biaya transport nol** | Biaya server/cloud untuk 6 container + broker + gateway + DB terpisah jauh melampaui anggaran tim kecil. |
| 8. **Jaringan homogen** | Perubahan format payload kontrak `ProductCatalog` antar-service menuntut manajemen versi kontrak terkoordinasi. |

---

## 5. Jalur Evolusi: Pola *Strangler Fig*

Jika di masa depan UMKMHub memenuhi kondisi peninjauan ulang pada [ADR-001](../adr/001-modular-monolith.md), pemisahan **tidak dilakukan melalui *big bang rewrite***, melainkan bertahap memakai pola **Strangler Fig**:

1. **Langkah Perantara (Minggu 12 — tetap Modular Monolith)**: Mengubah listener `RecordOrderStatusNotification` di modul `Notification` menjadi *queued listener* (`ShouldQueue`) memakai tabel `jobs` yang sudah tersedia. Langkah ini menyelesaikan driver isolasi kegagalan tanpa biaya jaringan microservices.
2. **Kandidat Ekstraksi Pertama: Modul `Notification`**:
   - Paling siap diangkat menjadi service independen karena **tidak dipanggil secara sinkron** oleh request klien, **tidak memiliki tabel yang dirujuk modul lain**, dan komunikasinya sudah murni satu arah melalui event primitif `OrderStatusChanged`.
   - Jumlah file di luar modul `Notification` yang perlu diubah bila diekstrak: **hanya 1 titik** (mengganti transport event lokal ke publisher message broker), tanpa menyentuh `OrderService` maupun `Catalog`!
3. **Kandidat Berikutnya (bila skala baca katalog melonjak tajam)**: Modul `Catalog` atau `Shipping & Calendar`, dengan urutan:
   - Lepas foreign key lintas modul (`order_items.product_id`, `cart_items.product_id`, `products.store_id`).
   - Ganti binding `ProductCatalog` di Service Provider dari `EloquentProductCatalog` menjadi `HttpProductCatalog` (adapter HTTP dengan timeout, retry, circuit breaker) — sementara kode domain `OrderService` dan `CartService` tidak perlu diubah karena sudah bergantung pada interface `ProductCatalog`.
   - Alihkan trafik endpoint `/api/v1/products*` dan `/api/v1/categories*` di reverse proxy / API Gateway secara bertahap.
