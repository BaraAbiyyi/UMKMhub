# EKSTRAK MODUL 09 — API Testing, Mocking, Contract Test & Automation Dasar

Sumber: `09 - Modul Ajar - API Testing, Mocking, Contract Test dan Automation Dasar.pdf` (37 halaman, Pemrograman Web Service, Minggu ke-10, Penutup Milestone M4 – Secure API).

---

## a. Tujuan & Indikator Pencapaian

### Indikator Pencapaian (Bagian 2.1)
Menguji API secara **terukur** dan **repeatable**, dirinci sebagai berikut:
1. Membedakan unit test, feature/integration test, API test, contract test, dan end-to-end test beserta posisinya dalam piramida pengujian.
2. Merancang kasus uji dengan partisi ekuivalen (EP), analisis nilai batas (BVA), dan transisi status, lalu memetakannya dalam matriks cakupan `endpoint × status code`.
3. Menyusun Postman collection dengan environment, variabel, login otomatis, script assertion, chaining, dan validasi JSON Schema.
4. Menjalankan collection secara otomatis dengan Newman, termasuk pengujian berbasis data dan laporan JUnit.
5. Menerapkan test double (dummy, stub, fake, mock, spy) di Laravel: `Http::fake`, `Sleep::fake`, `$this->mock`, dan `travelTo`.
6. Menguji kesesuaian implementasi dengan kontrak OpenAPI melalui lint, `assertExactJsonStructure`, dan proxy validasi Prism.
7. Menyusun workflow GitHub Actions yang menjalankan lint kontrak, PHPUnit dengan ambang coverage, dan Newman.
8. Melaporkan hasil pengujian secara terukur (pass rate, cakupan, coverage, defect) dan melakukan peer testing dengan laporan bug yang dapat direproduksi.

### Tujuan Pembelajaran (Bagian 3)
- **Pengetahuan**: Menjelaskan tingkatan pengujian API & 5 jenis test double (dummy, stub, fake, mock, spy); menganalisis penyebab *flaky test* dan cara menghilangkannya; membandingkan contract testing berbasis spesifikasi (OpenAPI) vs berbasis konsumen (Pact).
- **Keterampilan**: Merancang minimal 15 kasus uji dengan teknik desain kasus uji yang tepat; menyusun Postman collection dengan minimal 25 assertion yang lulus dijalankan Newman dari environment bersih; menulis feature test lanjutan (data provider, `Http::fake`, mock, struktur respons); mengotomatiskan pengujian API di GitHub Actions dengan laporan yang dapat diunduh; melakukan peer testing & laporan bug yang dapat direproduksi.
- **Sikap**: Jujur terhadap hasil uji (perbaiki penyebab kegagalan, bukan menghapus test atau mengubah harapannya agar hijau); konstruktif dalam peer testing; menjaga kerahasiaan kredensial (tidak ada token/password di collection, environment, atau repository).

---

## b. Konsep Kunci yang Harus Muncul di Kode & Artefak

1. **Tiga Sudut Pengujian API & Piramida Pengujian**:
   - **Uji dari dalam (PHPUnit)**: Banyak feature/integration test yang cepat memakai `RefreshDatabase`, data provider, test double, dan pemeriksaan kontrak respons.
   - **Uji dari luar (Postman + Newman)**: Pengujian kotak hitam melalui HTTP nyata (melewati routing, serialisasi JSON, header, auth, middleware) dengan environment bersih, auto-login, chaining, JSON Schema, dan data-driven testing.
   - **Uji kontrak (Redocly + `assertExactJsonStructure` + Stoplight Prism proxy)**: Mencegah *contract drift* di tiga lapis (lint dokumen OpenAPI, struktur JSON eksak di PHPUnit, dan validasi proxy pada respons nyata).
2. **Desain Kasus Uji Terstruktur**:
   - **Partisi Ekuivalen (EP)**, **Analisis Nilai Batas (BVA)**, **Transisi Status** (sah dan terlarang).
   - Minimal **2 kasus negatif** (validasi `422` dan hak akses `401`/`403`/`404`) untuk setiap skenario sukses.
   - Dirangkum dalam **Matriks Cakupan `Endpoint × Status Code`** (`P` = Postman/Newman, `F` = Feature test PHPUnit, `–` = tidak dijanjikan kontrak).
3. **Postman Collection & Newman yang Repeatable**:
   - Lingkup variabel (`local` → `data` → `environment` → `collection` → `global`).
   - Collection-level `Bearer {{token}}` + script `Pre-request` **auto-login** via `pm.sendRequest` (dilewati pada request login, cek kedaluwarsa token).
   - Script `Post-response` global (waktu respons, `Content-Type: application/json`), chaining variabel (`pm.collectionVariables.set(...)`), **validasi JSON Schema** (`pm.response.to.have.jsonSchema(schema)` dengan `additionalProperties: false`), dan **data uji dinamis** agar tidak basi.
   - Folder **data-driven** (`pm.iterationData`) dengan file data JSON/CSV terpisah.
   - Dieksekusi otomatis via `npx newman@6 run ...` dengan output `cli,junit`.
4. **Test Double & Determinisme di PHPUnit**:
   - `Http::preventStrayRequests()` untuk melarang request keluar sungguhan.
   - `Http::sequence()` + `Sleep::fake()` + `Sleep::assertSleptTimes()` untuk menguji logika retry tanpa jeda waktu nyata.
   - `Http::failedConnection()` + `Log::shouldReceive('warning')` untuk menguji fallback & pencatatan error jaringan.
   - `Http::assertSent(...)` sebagai spy kontrak request keluar (URL, method, header).
   - Uji cache (dua panggilan pada periode sama hanya memicu 1 request HTTP).
   - `$this->mock(...)` untuk mengisolasi logika bisnis dari adapter eksternal, serta `$this->travelTo(...)` untuk membekukan waktu agar aturan waktu/kedaluwarsa deterministik.
5. **Feature Test Data Provider & Contract Test**:
   - PHPUnit `#[DataProvider]` pada method validasi dengan `Closure` mutator payload + `assertUnprocessable()` + `assertJsonValidationErrorFor()` + `assertDatabaseCount(...)` / tidak ada efek samping.
   - `assertExactJsonStructure([...])` + `AssertableJson` (`whereAllType`, `where`, validasi ISO 8601) untuk resource inti dan error body (`401`/`403`/`404`/`422`/`429`).
6. **Automation CI (`.github/workflows/api-tests.yml`)**:
   - Tiga job: `contract-lint` → `phpunit` (`--coverage --min=70` via PCOV) → `newman` (`needs: [contract-lint, phpunit]`, `HOLIDAY_API_URL=http://127.0.0.1:9`, `DEMO_PASSWORD` dari Secrets, `migrate:fresh --seed --force`, Prism proxy `--errors` untuk alur bisnis, Newman langsung ke server untuk validasi & keamanan, unggah artefak JUnit + log dengan `if: always()`).

---

## c. Daftar Persyaratan Wajib (Diambil dari Aktivitas Praktikum, Tugas Minimum, Rubrik & Kesalahan Umum)

| ID | Sumber Modul | Persyaratan Wajib |
|---|---|---|
| **R1** | Catatan, Sec. 10.2, 19, 20, 21 | Bekerja di branch `feature/api-testing` (dari baseline Modul 08 yang sudah ter-merge); tidak ada token/password/`.env` di repo/collection/environment; seeder membaca password demo dari `.env` (`DEMO_PASSWORD`). |
| **R2** | Sec. 9.4, 20.1, 21, 22 | Rancangan kasus uji menggunakan EP, BVA, dan transisi status dengan kasus negatif seimbang (>= 2 negatif per skenario sukses); menyusun Matriks Cakupan `Endpoint × Status Code` (`P`/`F`/`–`) untuk minimal 3 endpoint inti di `README.md`. |
| **R3** | Sec. 10, 20.2, 21, 22 | Postman collection terstruktur di `postman/` berisi **>= 15 request** dalam **>= 4 folder** (Auth, Alur Bisnis Inti dengan chaining & data dinamis, Validasi data-driven, Keamanan), **>= 25 assertion**, collection-level `Bearer {{token}}`, script pre-request auto-login, assertion global, **>= 1 validasi JSON Schema**, dan **>= 1 folder data-driven** dengan file data JSON. |
| **R4** | Sec. 11, 20.2, 21, 22 | Menyediakan environment `local` dan `ci` tanpa password/token tersimpan (`password` kosong tipe `secret`, diisi via `--env-var password=...`), serta lulus dijalankan `npx newman@6` dari database yang baru di-seed (`migrate:fresh --seed`) dengan exit code `0` dan laporan JUnit XML. |
| **R5** | Sec. 14, 20.3, 21 | Menulis minimal 1 feature test berbasis `#[DataProvider]` yang menguji **>= 5 aturan validasi** pada endpoint utama (memakai closure mutator payload), memeriksa `422`, `errors.<field>`, dan tidak ada efek samping database. |
| **R6** | Sec. 12, 20.3, 21, 22 | Menulis test ketahanan adapter API eksternal (`Http::preventStrayRequests()`, `Http::sequence()`, `Sleep::fake()` + `Sleep::assertSleptTimes()`, `Http::failedConnection()` + `Log::shouldReceive()`, `Http::assertSent()`, dan cache hit) serta test logika bisnis dengan `$this->mock(...)` dan `$this->travelTo(...)`. |
| **R7** | Sec. 13, 20.3, 20.4, 21, 22 | Contract testing 3 lapis: (1) `docs/openapi.yaml` diperbarui (versi terbaru, `securitySchemes`, respons `401/403/404/409/422/429` lengkap, `additionalProperties: false` pada schema resource inti) dan lolos `redocly lint`; (2) feature contract test memakai `assertExactJsonStructure` + `AssertableJson` untuk resource utama & error body; (3) Newman alur bisnis dijalankan via Stoplight **Prism proxy (`--errors`)** tanpa `sl-violations`. |
| **R8** | Sec. 16, 20.3, 21, 22 | Total **>= 30 test PHPUnit lulus 100%** (seluruh test lama tetap lulus tanpa menghapus/melemahkan assertion), dan menjalankan/menegakkan `--coverage --min=70` (durasi PHPUnit < 1 menit, Newman < 30 detik). |
| **R9** | Sec. 15, 20.4, 21, 22 | Menambahkan `.github/workflows/api-tests.yml` (pada `push`/`pull_request` ke `main`) dengan 3 job berurutan (`contract-lint`, `phpunit --coverage --min=70`, `newman` dengan `needs: [contract-lint, phpunit]`, Prism proxy, 3 langkah Newman, laporan JUnit, dan `upload-artifact` `if: always()`). |
| **R10** | Sec. 16, 18, 21, 22 | Memperbarui `README.md` bagian Testing (perintah PHPUnit/Redocly/Newman/Prism, daftar variabel env wajib, Matriks Cakupan, dan Tabel Metrik Terakhir dari keluaran alat nyata) serta membuat/memperbarui `CHANGELOG.md`. |
| **R11** | Sec. 17, 20.5, 21, 22 | Menyiapkan & mendokumentasikan kebutuhan **Peer Testing** (minimal 8 skenario, template bug issue, tindak lanjut regression test), serta prasyarat rilis (PR review `feature/api-testing`, CI hijau, tag rilis). |

### Anti-Pattern ("Kesalahan Umum" Bagian 19 yang Wajib Dihindari)
- Hanya menguji skenario sukses (wajib >= 2 kasus negatif per skenario sukses).
- Token ditempel manual atau password/token disimpan di collection/environment yang di-commit.
- Tanggal uji ditulis tetap (*hardcoded*) sehingga basi di masa depan.
- Test memanggil API eksternal sungguhan (wajib `Http::fake()` + `Http::preventStrayRequests()`).
- Test bergantung pada urutan atau data test lain (wajib `RefreshDatabase` & `migrate:fresh --seed`).
- Hanya `assertStatus(200)` tanpa validasi struktur (wajib `assertExactJsonStructure`, JSON Schema, Prism proxy).
- Mengubah ekspektasi test agar hijau saat ada bug.
- Menguji validasi Laravel (`422`) atau keamanan middleware Laravel (`401`) melalui Prism proxy (Prism akan menjawab lebih dulu dengan formatnya sendiri).
- Menguji retry dengan `sleep()` sungguhan (wajib `Sleep::fake()` + `Sleep::assertSleptTimes()`).
- Mengejar coverage 100% dengan test tanpa assertion bermakna.

---

## d. Daftar Perangkap (Gotcha) yang Disebut Modul

1. **Perilaku Prism Proxy pada Request Tidak Valid & Tanpa Token**:
   - Dalam mode proxy (`--errors`), Prism memvalidasi request masuk terlebih dahulu. Jika body melanggar schema OpenAPI (mis. tipe salah atau field wajib hilang), Prism membalas `422 application/problem+json` tanpa meneruskan ke Laravel. Jika tidak ada Bearer token pada endpoint ber-security, Prism membalas `401` sendiri. Oleh karena itu, **hanya folder Auth & Alur Bisnis valid** yang dijalankan via Prism proxy, sedangkan **folder Validasi & Keamanan dijalankan langsung ke server Laravel**.
2. **Method `#[DataProvider]` PHPUnit Bersifat Static & Pra-Boot**:
   - Method data provider dijalankan sebelum aplikasi Laravel di-boot (`setUp()` belum jalan), sehingga tidak boleh memanggil `now()`, factory, atau database. Solusinya: provider mengembalikan `Closure` yang memodifikasi `$valid` payload di dalam body test.
3. **`assertJsonStructure` vs `assertExactJsonStructure`**:
   - `assertJsonStructure` hanya memeriksa keberadaan key yang disebut, sehingga field tambahan (*contract drift*) tetap lolos. Gunakan `assertExactJsonStructure` di PHPUnit dan `additionalProperties: false` pada JSON Schema Postman & OpenAPI.
4. **Cache pada `HolidayClient` Saat Pengujian**:
   - Karena `HolidayClient` meng-cache respons sukses di `Cache`, pengujian multiple skenario di PHPUnit harus memakai `Cache::flush()` di `setUp()` atau `CACHE_STORE=array`, sedangkan pengujian cache hit harus memanggil dua tanggal berbeda di tahun yang sama dan memeriksa `Http::assertSentCount(1)`.
5. **Isolasi Data & Urutan Newman**:
   - Newman harus selalu berjalan dari database bersih (`migrate:fresh --seed`) dengan data dinamis (atau seeder yang dapat dijalankan ulang) agar repeatable.
6. **Coverage Membutuhkan PCOV atau Xdebug**:
   - Perintah `php artisan test --coverage --min=70` gagal jika ekstensi `pcov` atau `xdebug` tidak aktif di PHP. Di CI (`api-tests.yml`), wajib pasang `coverage: pcov` pada `shivammathur/setup-php@v2`.

---

## e. Artefak Non-Kode yang Diminta Modul

1. `postman/` berisi:
   - File Postman Collection v2.1 (tanpa rahasia).
   - `local.postman_environment.json` & `ci.postman_environment.json` (tanpa password/token hardcoded).
   - File data iterasi validasi data-driven (JSON).
2. `docs/openapi.yaml` (diperbarui lengkap, lolos `redocly lint`, `additionalProperties: false` pada resource inti) & `docs/api.json`.
3. `.github/workflows/api-tests.yml` (workflow CI 3 job + upload artefak laporan JUnit XML & log).
4. `README.md` bagian Testing (perintah PHPUnit/Redocly/Newman/Prism, daftar variabel wajib, Matriks Cakupan `Endpoint × Status Code`, Tabel Metrik Terakhir).
5. `CHANGELOG.md` (entri rilis terbaru).
6. Artefak dokumentasi modul di `docs/modul-09/` (`EKSTRAK.md`, `ANALISIS.md`, `RENCANA.md`, `LAPORAN.md`) termasuk panduan/checklist Peer Testing dan draf PR.
