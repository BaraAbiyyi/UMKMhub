# EKSTRAK MODUL 10 — Arsitektur Modular Monolith vs Microservices (Minggu ke-11)

Sumber: `10 - Modul Ajar - Arsitektur Modular Monolith vs Microservices.pdf` (35 halaman, Pertemuan 11 / Modul Ajar 10, Pembuka **Milestone M5 – Reliability & Performance**).

---

## a. Tujuan Pembelajaran & Indikator Pencapaian

### Indikator Pencapaian (Sub-CPMK-9 / CPMK-4)
Fokus utama: **menganalisis kapan pemisahan service benar-benar diperlukan**, dirinci menjadi:
1. Membedakan *monolith*, *modular monolith*, dan *microservices* berdasarkan unit deployment, kepemilikan data, dan cara komunikasi.
2. Menjelaskan komponen pendukung microservices: API gateway, service discovery, database per service, message broker, pola ketahanan, dan observability terdistribusi.
3. Menganalisis driver (alasan) dan biaya pemisahan service, termasuk *8 fallacies of distributed computing*, konsistensi eventual/saga, dan Hukum Conway.
4. Mengidentifikasi batas modul berdasarkan *bounded context*, kohesi tinggi, coupling rendah, dan prinsip kepemilikan data (*satu tabel, satu pemilik*) pada proyek kelompok.
5. Merefaktor API Laravel menjadi *modular monolith* di `app/Modules/` dengan service provider per modul, kontrak publik (`interface`), DTO `readonly`, dan *domain event* satu arah, serta menegakkan batas modul dengan test arsitektur (*fitness function*).
6. Mendokumentasikan arsitektur menggunakan diagram **Model C4** (Level 1 System Context, Level 2 Container, Level 3 Component/Modul), rancangan alternatif microservices, dan **Architecture Decision Record (ADR)**.
7. Mengevaluasi *trade-off* atribut kualitas antara *modular monolith* dan rancangan alternatif *microservices* menggunakan matriks keputusan berbasis bukti.

### Tujuan Keterampilan & Sikap Kunci
- Mengidentifikasi minimal **empat modul** proyek beserta kepemilikan tabel/data dan kontrak publik masing-masing.
- Merefaktor minimal **dua modul** ke `app/Modules/` dengan provider, kontrak + DTO, dan event antarmodul tanpa mengubah perilaku maupun URL API.
- Menulis test arsitektur (`ModuleBoundaryTest`) yang gagal ketika pelanggaran batas terjadi dan menjalankannya di CI.
- Menyusun diagram C4 Level 1–3, diagram container alternatif microservices, dan ADR bernomor (`docs/adr/001-*.md`) lengkap dengan matriks skor dan analisis atribut kualitas.
- Menyiapkan modul `Notification` beserta event domain untuk fondasi queue asinkron Minggu 12, serta menjaga seluruh test Minggu 10 tetap hijau di setiap langkah refaktor.

---

## b. Konsep Kunci yang Harus Muncul di Kode & Artefak

1. **Spektrum Arsitektur & *MonolithFirst***: Monolith, Modular Monolith, dan Microservices adalah spektrum pilihan, bukan tangga kematangan. Proyek inti tetap **satu aplikasi Laravel** sebagai *modular monolith*; microservices dirancang sebagai **alternatif** (tidak diimplementasikan).
2. **Matriks Keputusan & Prasyarat Operasional**: Penilaian 6 driver pemisahan (`Deployment independen`, `Profil skala berbeda`, `Isolasi kegagalan`, `Otonomi tim / Conway`, `Teknologi berbeda`, `Kepatuhan data`) berskala `0–2` (total `/12`) + evaluasi kesiapan operasional (CI/CD, monitoring, provisioning) + evaluasi 9 atribut kualitas.
3. **Bounded Context & Prinsip "Satu Tabel, Satu Pemilik"**: Setiap tabel database hanya dimiliki satu modul. Modul lain dilarang mengimpor Model Eloquent atau mengakses tabel modul lain secara langsung (`Model::find()` / `DB::table()`).
4. **Konvensi Folder `app/Modules/<Modul>/`**:
   - **API Publik Modul**: folder `Contracts/`, `Data/` (DTO `final readonly class`), dan `Events/` (data primitif saja, bukan Model Eloquent).
   - **Internal Modul** (terlarang di-`use` modul lain): `Models/`, `Services/`, `Http/`, `Policies/`, `Providers/`, `Listeners/`, `database/migrations/`, `routes/api.php`.
5. **Service Provider per Modul**: Terdaftar di `bootstrap/providers.php`; mengikat kontrak → implementasi di `register()`, memuat migrasi modul (`loadMigrationsFrom`), mendaftarkan policy/listener, serta memuat route dengan prefix `api/v1` dan middleware `api` agar URL tidak berubah.
6. **Komunikasi Antarmodul Tanpa Siklus**:
   - **Sinkron via kontrak (`interface`) + DTO `readonly`**: ketika pemanggil butuh jawaban langsung.
   - **Event in-process (data primitif)**: untuk hubungan searah *"beri tahu bila terjadi sesuatu"* tanpa ketergantungan balik (siap dipindah ke queue pada Minggu 12).
7. **Fitness Function (`tests/Unit/ModuleBoundaryTest.php`)**: Test otomatis yang memindai seluruh file PHP di `app/Modules/` dan gagal bila ada modul yang mengimpor bagian non-publik modul lain, plus integrasi ke workflow CI GitHub Actions.
8. **Jalur Evolusi *Strangler Fig***: Strategi pemisahan bertahap (bukan *big bang rewrite*) yang terdokumentasi di ADR beserta identifikasi modul kandidat pertama (`Notification`) dan catatan FK lintas modul.

---

## c. Daftar Persyaratan Wajib (R1–R12)

Diambil dari **Aktivitas Praktikum (Bagian 18)**, **Tugas Kelompok & Kriteria Minimum (Bagian 19)**, **Rubrik Penilaian (Bagian 20)**, **Kesalahan Umum (Bagian 17)**, dan **Persiapan Minggu 12 (Bagian 24)**.

| ID | Sumber Modul | Persyaratan Wajib |
|---|---|---|
| **R1** | Catatan Mahasiswa (hlm. 2), Aktivitas (hlm. 26) | Bekerja di branch `feature/modular-architecture` dengan commit bertahap (Conventional Commits, satu modul per commit) di atas basis test suite Minggu 10 yang hijau, bebas rahasia/file sampah. |
| **R2** | Aktivitas 1 (hlm. 26–27), Rubrik Analisis Keputusan 25% | Mengisi **Matriks Keputusan** pemisahan service (6 driver × skor `0–2` + bukti/alasan spesifik proyek + total skor + evaluasi kesiapan operasional & biaya *fallacies of distributed computing*) serta kesimpulan konsisten dalam dua kalimat. |
| **R3** | Aktivitas 2 (hlm. 27), Tujuan 3.2 (hlm. 4) | Menyusun **Peta Modul** proyek (**minimal 4 modul**) berdasarkan *bounded context* lengkap dengan kemampuan bisnis, kepemilikan tabel eksklusif (*satu tabel, satu pemilik*), daftar endpoint, API publik (kontrak, DTO, event), dan arah ketergantungan **tanpa siklus (acyclic)**. |
| **R4** | Aktivitas 3 (hlm. 27), Kriteria Minimum Refaktor (hlm. 28), Rubrik Refaktor 25% | Merefaktor **minimal 2 modul** ke `app/Modules/<Modul>/` lengkap dengan struktur modular (Controller, Request, Resource, Model, Service, Policy, Provider, `database/migrations/`, `routes/api.php` sesuai domain) dan mendaftarkan provider modul di `bootstrap/providers.php`. |
| **R5** | Bagian 12.2 & 12.4 (hlm. 15–18), Kriteria Minimum Refaktor (hlm. 28) | Membuat **minimal 1 kontrak (`interface`) di `Contracts/` + DTO `final readonly class` di `Data/`**, mengikatnya di Service Provider modul pemilik, dan memastikan modul pemakai bergantung pada kontrak (bukan Model Eloquent atau `DB::table()`). |
| **R6** | Bagian 12.5 (hlm. 18–19), Kriteria Minimum Refaktor (hlm. 28), Persiapan Minggu 12 (hlm. 34) | Membuat **minimal 1 event antarmodul di `Events/` berisi data primitif saja (bukan Model Eloquent)** dan modul `Notification` dengan listener yang didaftarkan eksplisit via `Event::listen()` di `NotificationServiceProvider` sehingga arah ketergantungan satu arah dan siap queue Minggu 12. |
| **R7** | Aktivitas 4 (hlm. 27), Kriteria Minimum Fitness Function (hlm. 28), Rubrik 10% | Menambahkan test arsitektur `tests/Unit/ModuleBoundaryTest.php` (*fitness function*) yang menegakkan batas modul (`Contracts`, `Data`, `Events` saja) & tanpa siklus, **membuktikan pelanggaran benar-benar terdeteksi (merah)** lalu menghapus pelanggaran (hijau), serta menambahkan langkah test arsitektur ke workflow CI `.github/workflows/api-tests.yml`. |
| **R8** | Aktivitas 3.5 (hlm. 27), Kriteria Minimum Regresi (hlm. 28), Rubrik 25% | **Zero Regression**: seluruh test PHPUnit (termasuk test Minggu 10) dan Postman/Newman (+ Prism proxy) tetap lulus 100%, serta seluruh URL endpoint (`/api/v1/...`), status code, middleware, dan kontrak OpenAPI tidak berubah. |
| **R9** | Aktivitas 4.3 (hlm. 27), Kriteria Minimum Diagram C4 (hlm. 28), Rubrik Diagram C4 20% | Menyediakan diagram **C4 Level 1 (System Context), Level 2 (Container), dan Level 3 (Component/Modul)** di `docs/architecture/` dalam bentuk sumber (`.mmd`/`.drawio`) **dan ekspor `.png`**, mematuhi aturan C4 (nama, jenis `[Person]`/`[Container]`/`[Component]`, teknologi, label panah & protokol, legenda, judul & tanggal) dan konsisten dengan kode aktual. |
| **R10** | Bagian 14 (hlm. 21–22), Kriteria Minimum Rancangan Alternatif (hlm. 28), Rubrik ADR & Alternatif 15% | Menyediakan **satu diagram container rancangan alternatif microservices** (sumber `.mmd` + ekspor `.png`) di `docs/architecture/` beserta tabel perbandingan Modular Monolith vs Microservices, daftar komponen tambahan (API gateway, service discovery, DB per service, message broker, pola ketahanan, observability), dampak 8 fallacies, dan rencana evolusi *Strangler Fig* (kandidat modul pertama). |
| **R11** | Bagian 15.2 & 16 (hlm. 24–26), Kriteria Minimum ADR (hlm. 28), Rubrik ADR 15% | Menyusun **`docs/adr/001-modular-monolith.md`** memuat: Status & Pengambil Keputusan, Konteks, Opsi yang dipertimbangkan, Matriks Keputusan, Evaluasi Trade-off 9 Atribut Kualitas, Keputusan, Konsekuensi (`+`/`-` termasuk catatan FK lintas modul), dan Kondisi Peninjauan Ulang. |
| **R12** | Kriteria Minimum README (hlm. 28), Aktivitas 5 Review Silang (hlm. 27), Rubrik 5% | Memperbarui **`README.md` Bagian Arsitektur** (ringkasan gaya arsitektur, tabel modul lengkap kemampuan/data/kontrak, tautan diagram C4, alternatif microservices, dan ADR), memperbarui `CHANGELOG.md`, serta menyiapkan panduan & checklist **Review Arsitektur Silang** (3 pertanyaan penelaah + template issue `architecture-review`) untuk pelaksanaan manual. |

---

## d. Daftar Perangkap, Gotcha & Anti-Pattern dari Modul

1. **Anti-Pattern (Bagian 17 — Kesalahan Umum)**:
   - Memilih microservices karena tren tanpa matriks keputusan.
   - Memecah berdasarkan lapisan teknis (service "controller", service "database") alih-alih *bounded context*.
   - Banyak service berbagi satu database (*distributed monolith*).
   - Modul saling memakai Model Eloquent atau `DB::table()` lintas modul (batas hanya di nama folder).
   - Ketergantungan melingkar (*circular dependency*) antarmodul (mis. `Order <-> Catalog`).
   - Refaktor besar sekaligus tanpa menjalankan test di tiap tahap.
   - Mengubah URL endpoint atau kehilangan middleware/prefix `api/v1` saat memindah route ke provider modul.
   - Event membawa Model Eloquent utuh (gagal/rapuh saat dikirim ke queue/broker di Minggu 12).
   - Diagram tanpa label panah, tanpa jenis/teknologi, atau tanpa legenda.
   - Keputusan arsitektur tidak dicatat dalam ADR bernomor di `docs/adr/`.
2. **Perangkap Teknis Framework (Laravel 11/12/13 & PHPUnit)**:
   - **Auto-discovery Listener**: Listener di luar `app/Listeners/` (mis. di `app/Modules/Notification/Listeners/`) **tidak otomatis ditemukan** oleh Laravel kecuali didaftarkan eksplisit via `Event::listen(...)` di `boot()` Service Provider modul (hlm. 19).
   - **Registrasi Provider**: Provider modul wajib didaftarkan di `bootstrap/providers.php` (bukan `config/app.php`), dan urutan registrasi penting bila satu modul meng-override binding kontrak dari modul lain (hlm. 16–17).
   - **Route Middleware & Prefix**: Saat memindah route ke `app/Modules/<Modul>/routes/api.php`, pastikan prefix `api/v1`, name prefix `v1.`, dan middleware `['api', 'throttle:api']` (sesuai `routes/api.php` UMKMHub) tetap terpasang, serta dibungkus `if (! $this->app->routesAreCached())` (hlm. 17).
   - **Factory & Policy Resolution saat Model Dipindah**: Memindah Model dari `App\Models\*` ke `App\Modules\<Modul>\Models\*` memutus resolusi otomatis `Factory` dan `Policy` bawaan Laravel kecuali diatur eksplisit (`newFactory()` + `protected $model` pada Factory, serta `Gate::policy(...)` di provider modul).
   - **Keterbatasan Regex Sederhana `ModuleBoundaryTest`**: Regex baris tunggal `use App\Modules\...` tidak menangkap *grouped use* (`use App\Modules\X\{A, B}`) maupun pemanggilan FQCN inline (`\App\Modules\X\Models\Y`) (hlm. 21) — perlu diperluas pada implementasi test arsitektur kita agar celah ini ikut tertutup.
   - **Event di Dalam `DB::transaction()`**: Event domain sebaiknya mengimplementasikan `ShouldDispatchAfterCommit` agar jika transaksi gagal/rollback (mis. stok tidak cukup), event tidak pernah dipancarkan ke listener.
   - **Foreign Key Lintas Modul**: Masih dapat dipertahankan di *modular monolith* demi integritas referensial, namun wajib dicatat eksplisit di ADR sebagai hal pertama yang harus dilepas saat ekstraksi ke microservice (hlm. 13, 33).

---

## e. Artefak Non-Kode yang Diminta Modul

1. `docs/architecture/c4-level1-context.mmd` & `docs/architecture/c4-level1-context.png` (Diagram C4 Level 1 — System Context).
2. `docs/architecture/c4-level2-container.mmd` & `docs/architecture/c4-level2-container.png` (Diagram C4 Level 2 — Container).
3. `docs/architecture/c4-level3-component.mmd` & `docs/architecture/c4-level3-component.png` (Diagram C4 Level 3 — Component / Modul).
4. `docs/architecture/alt-microservices-container.mmd` & `docs/architecture/alt-microservices-container.png` (Rancangan Alternatif Microservices).
5. `docs/architecture/README.md` (Daftar komponen tambahan microservices, perbandingan Modular Monolith vs Microservices, analisis 8 fallacies, dan rencana *Strangler Fig*).
6. `docs/adr/001-modular-monolith.md` (ADR-001 lengkap dengan Matriks Keputusan & Evaluasi 9 Atribut Kualitas).
7. `README.md` (Bagian **Arsitektur**: ringkasan gaya arsitektur, tabel modul, tautan diagram & ADR, update struktur folder dan metrik pengujian).
8. `CHANGELOG.md` (Catatan perubahan rilis arsitektur Modular Monolith Modul 10).
9. Panduan & template issue `architecture-review` untuk **Review Arsitektur Silang** (di `docs/modul-10/LAPORAN.md`).
10. Laporan & dokumentasi fase kerja di `docs/modul-10/` (`EKSTRAK.md`, `ANALISIS.md`, `RENCANA.md`, `LAPORAN.md`).
