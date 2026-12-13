# Coding Guidelines — SIGMA (Sistem Tanda Tangan Digital Kampus)

Dokumen ini merupakan pedoman resmi standar penulisan kode bagi seluruh anggota tim pengembang **SIGMA** (*Politeknik Negeri Jakarta*). Pedoman ini disusun berdasarkan materi perkuliahan **Menerapkan Coding Guidelines dan Best Practices dalam Penulisan Program**, standar **PSR-12**, serta praktik implementasi nyata pada basis kode `MVC_example/`.

---

## 1. Definisi, Tujuan, & Ruang Lingkup

**Coding Guidelines** adalah acuan baku bagi developer untuk menulis kode program yang konsisten, mudah dibaca, aman, dan mudah dipelihara bersama.

### 1.1 Tujuan Coding Guidelines di SIGMA
Mengacu pada dasar teori rekayasa perangkat lunak, penerapan pedoman ini bertujuan untuk:
1. **Menyeragamkan gaya kode** yang ditulis oleh seluruh anggota tim (5 developer) agar terasa seperti ditulis oleh satu orang.
2. **Mempermudah pemahaman kode dan menekan kompleksitas** program seiring bertambahnya modul.
3. **Mendorong penggunaan kembali kode (*code reuse*)** melalui helper dan komponen terpusat.
4. **Mempermudah pendeteksian kesalahan (*error/bug*)** sejak tahap penulisan maupun pengujian.
5. **Mempercepat *onboarding* developer baru** yang membaca atau melanjutkan proyek.
6. **Menjamin standar keamanan (*secure coding*) dan kepatuhan** terhadap aturan bisnis (ADR) proyek SIGMA.

### 1.2 Ruang Lingkup & Tech Stack
Pedoman ini berlaku untuk seluruh kode aplikasi di direktori `MVC_example/`.

| Komponen | Standar Resmi SIGMA |
|---|---|
| Bahasa Backend | Native PHP 8.x (arsitektur MVC tanpa framework eksternal) |
| Basis Data | PostgreSQL 14+ / 18.x melalui PDO (`pgsql`), role non-superuser (`sigma_app`) |
| Frontend | HTML5, Bootstrap 5 + Bootstrap Icons (CDN), CSS kustom (`assets/css/style.css`), Vanilla JavaScript, PDF.js lokal (`assets/js/pdf.min.js`) |
| Pustaka Composer | `ramsey/uuid` (`^4.9`), `setasign/fpdi` (`^2.6`), `setasign/fpdf` (`^1.9`), `chillerlan/php-qrcode` (`^5.0`), `drainerlight/php-pdf-decompressor` (`^0.1.0`) |
| Bahasa Dokumentasi & UI | Bahasa Indonesia (komentar kode, docblock, pesan validasi/flash, dokumen proyek) |

> Seluruh 8 elemen utama *Coding Guidelines* tercakup dalam dokumen ini: **Prinsip Desain & Paradigma**, **Struktur File & Proyek**, **Konvensi Penamaan**, **Style & Formatting**, **Error Handling & Pencegahan Galat**, **Security Practices**, **Komentar & Dokumentasi**, serta **Dependency Management & Testing**.

---

## 2. Paradigma Pemrograman pada Struktur Program SIGMA

Paradigma pemrograman adalah cara mengklasifikasikan struktur program berdasarkan pendekatan penyelesaian masalahnya (Procedural, Logical, Functional, dan Object-Oriented Programming). Aplikasi SIGMA menerapkan **Object-Oriented Programming (OOP)** sebagai paradigma utama dengan dukungan **Procedural** dan **Functional** secara terukur sesuai kebutuhan tiap lapisan:

### 2.1 Object-Oriented Programming (OOP — Paradigma Utama)
Seluruh inti aplikasi SIGMA (Controller, Model, dan Core Helper) direpresentasikan dalam bentuk `class` yang membungkus data dan perilaku:
- **Encapsulation (Enkapsulasi):** Detail internal disembunyikan menggunakan modifier akses `private` untuk properti koneksi DB, konstanta internal, dan helper validasi (contoh: `private $db` pada setiap Model, `private const CAPTCHA_TTL_SECONDS` pada `Auth`, `private static function applyFailureToBucket()` pada `RateLimiter`, serta `private static function sanitizeConfiguredBaseUrl()` pada `VerificationQrCode`).
- **Data Abstraction (Abstraksi Data):** Lapisan Model (`DocumentsModel`, `CivitasModel`, `UsersModel`, `DepartmentsModel`) menyembunyikan kompleksitas query PostgreSQL, transaksi, dan penguncian baris (`FOR NO KEY UPDATE`) di balik method semantik tingkat tinggi seperti `approveDocument()` atau `signDocument()`.
- **Composition & Inheritance:** SIGMA mengutamakan **komposisi objek** (`$this->model`, `$this->auditModel`, `$this->load`) dibandingkan hierarki pewarisan (*inheritance*) yang dalam agar ketergantungan antarkelas tetap longgar dan sesuai dengan skeleton MVC proyek. Pewarisan dimanfaatkan saat memperluas kelas pustaka atau pengecualian standar PHP (mis. `extends \DomainException` / `Fpdi` dari `FPDF`).
- **Polymorphism (Polimorfisme):** Diterapkan melalui antarmuka dan kontrak bersama seperti PDO (`PDOStatement`), penanganan hierarki `Throwable` (`\DomainException` vs `\PDOException` vs `\Throwable`), serta opsi output generator QR (`QRMarkupSVG`).

### 2.2 Structured / Procedural Programming
Digunakan pada titik masuk aplikasi dan skrip utilitas yang berurutan (*top-down*):
- Front controller `index.php` (inisialisasi sesi → sanitasi input → routing → guard autentikasi & CSRF → pemanggilan controller).
- Skrip CLI pemeliharaan (`tools/migrate.php`, `tools/seed.php`, `tools/make-mvc.php`) serta fungsi helper global berprefiks `sigma_` (`sigma_render_404()`, `sigma_render_403()`).

### 2.3 Functional Programming (*Pure Function* & *Recursion*)
Konsep *pure function* (keluaran hanya bergantung pada argumen masukan, tanpa efek samping ke state luar) dan *recursion* diterapkan pada fungsi utilitas transformasi & validasi:
- **Recursion + Pure Function:** `sigma_sanitize_utf8($value)` di `index.php` memanggil dirinya sendiri secara rekursif untuk membersihkan array bersarang dari byte NUL (`\0`) dan urutan non-UTF-8.
- **Pure Validation Function:** `CivitasModel::validateEmailDomain()`, `VerificationQrCode::sanitizeConfiguredBaseUrl()`, dan `isValidUuid()` menghasilkan keluaran deterministik hanya dari input yang diberikan.

*(Paradigma **Logical Programming** berbasis fakta/aturan deklaratif seperti Prolog tidak digunakan dalam stack PHP/PostgreSQL SIGMA, meskipun aturan bisnis validasi tetap ditulis secara deklaratif dan terpusat di Model serta `CHECK` constraint basis data.)*

---

## 3. Prinsip Desain & Best Practices

Seluruh perubahan dan penambahan kode pada SIGMA wajib mengikuti prinsip desain berikut:

1. **SRP (*Single Responsibility Principle*):** Satu kelas/modul hanya memiliki satu tanggung jawab dan satu alasan untuk berubah.
   - Contoh di SIGMA: `PdfStamper` khusus menempelkan TTD/QR ke PDF, `SignatureImageValidator` khusus memvalidasi PNG transparan, `StoragePath` khusus resolusi jalur aman, `HttpError` khusus merender halaman error `403`/`404`.
2. **DRY (*Don't Repeat Yourself*):** Hindari duplikasi logika yang sama di banyak tempat. Ekstrak logika berulang ke `core/` atau method private di Model/Controller (contoh: sentralisasi `Csrf::verify()` di `index.php`, `sigma_render_404()` di `core/HttpError.php`, serta satu `form.php` bersama untuk *create* dan *edit*).
3. **KISS (*Keep It Simple, Stupid*):** Pilih solusi yang paling sederhana, langsung terbaca, dan mudah di-debug. Hindari abstraksi berlebihan atau arsitektur rumit jika struktur MVC standar sudah memadai.
4. **YAGNI (*You Aren't Gonna Need It*):** Jangan menulis tabel, kolom, endpoint, atau fitur yang tidak dibutuhkan oleh cakupan dan ADR proyek (misalnya: tidak menambahkan sistem notifikasi terpisah, e-Meterai, atau SSO sebelum benar-benar dibutuhkan dan disetujui).
5. **Law of Demeter (*Principle of Least Knowledge*):** Hindari ketergantungan berantai antar-objek (seperti `$a->getB()->getC()->doSomething()`). Controller cukup berkomunikasi langsung dengan Model atau Core Helper yang dimilikinya, bukan membongkar struktur internal objek lain.
6. **Immutability (Minimalkan Mutasi State):** Hindari memodifikasi variabel input, argumen, atau state global secara tidak perlu. Untuk data historis krusial di SIGMA, terapkan pola *immutable snapshot*: biodata penandatangan disalin permanen ke kolom `signer_*_snapshot` di tabel `signatures`, dan berkas gambar TTD disalin secara fisik (*isolated copy*) ke `storage/signatures/documents/{signature_id}.png` agar riwayat tanda tangan tidak pernah berubah walau profil/template diedit atau dihapus di kemudian hari.
7. **Structured & Modular Programming (Tanpa `goto` & Tanpa Reuse Variabel Multiguna):**
   - Pecah alur panjang menjadi method/fungsi modular yang fokus.
   - **Dilarang menggunakan statement `goto`** karena merusak keterbacaan alur eksekusi.
   - **Satu variabel hanya untuk satu tujuan:** Dilarang memakai ulang satu nama variabel yang sama (mis. `$data` atau `$tmp`) untuk menyimpan entitas atau makna berbeda dalam satu blok fungsi.

---

## 4. Struktur Direktori & Arsitektur MVC

Setiap file harus ditempatkan sesuai tanggung jawabnya:

```text
MVC_example/
├── index.php          # Front Controller, routing allowlist, session & CSRF guard global
├── config/            # Konfigurasi koneksi DB (database.php) & lokal (local.php, di-ignore Git)
├── controllers/       # Alur HTTP, validasi input, otorisasi peran/kepemilikan, panggil model & view
├── models/            # Akses basis data PostgreSQL (PDO prepared statements & transaksi)
├── views/             # Template HTML/PHP per modul + layout/header.php, sidebar.php, footer.php
├── core/              # Utilitas lintas modul (Loader, Csrf, HttpError, RateLimiter, StoragePath, PdfStamper, VerificationQrCode, SignatureImageValidator)
├── database/          # Skema kanonik (schema.sql), seeder SQL, dokumentasi fungsi DB
├── assets/            # Berkas statis publik (css/, js/, img/) — satu-satunya direktori aset publik
├── storage/           # Berkas privat (PDF dokumen, PNG tanda tangan, DOCX template) — DILARANG diakses langsung
└── tools/             # Skrip CLI pemeliharaan (migrate.php, seed.php, make-mvc.php)
```

### Aturan Arsitektur Wajib
1. **Tanpa Autoload Class Aplikasi:** Hanya pustaka Composer (`vendor/autoload.php`) yang dimuat otomatis. Setiap controller, model, dan core helper **wajib** memuat dependensinya secara eksplisit dengan `require_once __DIR__ . '/...'`.
2. **Pemisahan Layer MVC:**
   - **Controller** tidak boleh menulis query SQL mentah — seluruh akses basis data ditempatkan pada lapisan Model.
   - **Model** tidak boleh mengakses `$_POST`, `$_GET`, `$_SESSION`, atau mengirim `header('Location: ...')`.
   - **View** hanya bertanggung jawab untuk presentasi UI; tidak boleh menjalankan mutasi bisnis atau query kompleks.
3. **Daftar Putih Rute (*Route Allowlist*):** Modul resmi SIGMA wajib didaftarkan pada `$allowedRoutes` di `index.php`.
4. **Modul Arsip UTS:** Folder/file contoh `accounts/`, `account_types/`, `actions/` (`Accounts.php`, `AccountTypes.php`, `Actions.php`) merupakan arsip skeleton awal dan **dilarang** diubah atau dijadikan acuan fitur SIGMA.

---

## 5. Konvensi Penamaan (*Naming Conventions*)

### 5.1 Prinsip Umum Penamaan
Setiap identifier (variabel lokal, variabel global, konstanta, fungsi, method, dan kelas) wajib memenuhi kriteria berikut:
- **Mudah dipahami dan deskriptif:** Nama harus langsung menjelaskan isi atau kegunaannya secara singkat dan jelas (hindari singkatan misterius seperti `$x`, `$d`, `$tmp`).
- **Menghindari penggunaan angka pada nama identifier:** Hindari penamaan seperti `$signer1`, `$data2`, `check3()` kecuali angka tersebut merupakan bagian dari istilah teknis baku (contoh yang diperbolehkan: `sha256`, `uuid4`, `render404`).
- **Konsisten satu makna:** Jangan menggunakan satu nama variabel untuk dua keperluan berbeda di dalam fungsi yang sama.

### 5.2 Tabel Konvensi Penamaan SIGMA

| Elemen | Konvensi | Contoh Benar | Contoh Salah |
|---|---|---|---|
| File & Class Controller | `PascalCase` (jamak sesuai resource) | `Documents.php` → `class Documents`, `UserSignatures.php` | `document.php`, `user_signatures.php` |
| File & Class Model | `PascalCase` + akhiran `Model` | `DocumentsModel.php` → `class DocumentsModel` | `Document_model.php` |
| File & Class Core Helper | `PascalCase` | `PdfStamper.php`, `StoragePath.php`, `HttpError.php` | `pdf_stamper.php` |
| Folder View & URL Resource | `kebab-case` | `/user-signatures`, `views/document-templates/form.php` | `/userSignatures`, `views/DocumentTemplates/` |
| Variabel Lokal & Properti PHP / JS | `camelCase` (diawali huruf kecil) | `$activeCivitasCount`, `$signerEmail`, `currentPage` | `$ActiveCount`, `$data1`, `$x` |
| Variabel Global | Hindari menambah variabel global baru; jika terpaksa (atau bawaan *front controller*), bedakan jelas dan dokumentasikan. Nilai konfigurasi global wajib menggunakan Konstanta. | `global $conn;` (bawaan skeleton), `BASE_URL` | Mengotori global scope dengan `$temp`, `$hasil1` |
| Fungsi & Method PHP / JS | `camelCase` (diawali huruf kecil, diawali kata kerja) | `getById()`, `validateEmailDomain()`, `renderPdfPage()` | `get_by_id()`, `ProsesData()`, `hitung2()` |
| Konstanta Class / Global | `UPPER_SNAKE_CASE` (kapital penuh + garis bawah) | `BASE_URL`, `CAPTCHA_TTL_SECONDS`, `ALLOWED_DEGREES` | `baseUrl`, `maxTemplates` |
| Fungsi Global Helper SIGMA | `snake_case` berprefiks `sigma_` | `sigma_render_404()`, `sigma_render_403()`, `sigma_sanitize_utf8()` | `render404()` (di global scope tanpa prefiks) |
| Tabel & Kolom PostgreSQL | `snake_case` | `document_signers`, `final_file_hash`, `deleted_at` | `DocumentSigners`, `finalFileHash` |
| Stored Function / Procedure | `fn_*` / `sp_*` (`snake_case`) | `fn_document_status_counts`, `sp_cancel_signing_document` | `getDocCount`, `CancelDoc` |
| Constraint & Index SQL | `fk_*`, `chk_*`, `uq_*`, `idx_*` | `fk_study_programs_department`, `idx_documents_status` | `constraint1` |
| CSS Variable & Class SIGMA | `--sigma-*`, `.btn-sigma-*`, `.card-sigma` | `--sigma-navy`, `--sigma-purple-600`, `.btn-sigma-navy` | `--primaryColor`, `.MyBtn` |

---

## 6. Standar Style, Formatting, & Penulisan Kode PHP

Mengacu pada **PSR-12** dan prinsip keterbacaan indentasi/blok:

### 6.1 Indentasi, Spasi, Panjang Baris, & Blok Kurung Kurawal
- **Indentasi 4 spasi** (bukan tab). Setiap *nested block* (`if`, `foreach`, `try`, fungsi, kelas) wajib diindentasi konsisten dari awal hingga akhir blok.
- **Panjang baris:** Usahakan maksimal **120 karakter** per baris agar mudah dibaca tanpa *horizontal scroll* (pecah argumen fungsi atau query SQL panjang ke beberapa baris rapi).
- **Spasi konsisten:**
  - Wajib tambahkan **1 spasi setelah koma** di antara argumen fungsi/elemen array: `hitungTotal($harga, $jumlah)` (bukan `hitungTotal($harga,$jumlah)`).
  - Gunakan spasi di sekitar operator biner (`=`, `===`, `.`, `+`, `&&`) dan setelah kata kunci kontrol (`if (`, `foreach (`, `catch (`).
- **Blok kurung kurawal `{ ... }` wajib:** Setiap blok `if`, `elseif`, `else`, `for`, `foreach`, `while` **wajib** dibungkus `{ ... }`, termasuk bila isinya hanya satu baris.
- **Gaya kurung kurawal:** `{` untuk `class` dan `function`/`method` di baris baru; `{` untuk struktur kontrol di baris yang sama dengan satu spasi.
- **Encoding & Tag PHP:** UTF-8 tanpa BOM, tag pembuka `<?php` penuh, dan **tanpa tag penutup `?>`** pada file PHP murni (controller, model, core) untuk mencegah output spasi tak sengaja yang merusak `header()` atau file biner PDF/PNG.
- **Perbandingan & Tipe Ketat:** Gunakan perbandingan ketat (`===`, `!==`, `in_array(..., true)`) serta deklarasikan *type hint* parameter dan *return type* (`string`, `?array`, `int`, `bool`, `void`).

```php
// BAIK — indentasi 4 spasi, spasi setelah koma, blok kurawal jelas, nama deskriptif tanpa angka
public function getStudyProgramById(string $studyProgramId): ?array
{
    if (!$this->isValidUuid($studyProgramId)) {
        return null;
    }

    $stmt = $this->db->prepare(
        'SELECT id, department_id, name, degree, code
         FROM study_programs
         WHERE id = ? AND deleted_at IS NULL'
    );
    $stmt->execute([$studyProgramId]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

// KURANG BAIK — tanpa kurung kurawal, tanpa spasi setelah koma, angka di nama, perbandingan longgar
public function get_prodi1($id1,$db2) {
    if ($id1=='') return null;
    // ...
}
```

### 6.2 Routing, Metode HTTP, & Pola PRG (*Post-Redirect-Get*)
- Aksi mutasi (`store`, `update`, `delete`, `approve`, `reject`, `decline`, `withdraw`, `cancel`) **hanya menerima `POST`** (dikunci terpusat di `index.php`).
- Aksi pembacaan (`index`, `detail`, `create`, `edit`, `arrange`, `preview`, `download`) **hanya menerima `GET`** (pengecualian resmi `GET + POST`: `Auth::login`, `Auth::register`, `Documents::sign`).
- Setiap tautan dan redirect **wajib** memakai konstanta `BASE_URL` agar aplikasi berjalan seragam baik di `composer serve` maupun subdirektori Laragon/Apache.
- Setiap aksi `POST` yang selesai bermutasi wajib melakukan redirect + `exit;` disertai umpan balik `$_SESSION['flash']` (pola **PRG** untuk mencegah *double submit* saat refresh):

```php
$_SESSION['flash'] = [
    'type'    => 'success', // 'success' | 'danger' | 'warning' | 'info'
    'message' => 'Data jurusan "' . $input['name'] . '" berhasil ditambahkan.',
];
header('Location: ' . BASE_URL . '/departments');
exit;
```

### 6.3 Pola View
- Muat view melalui `$this->load->view('views/<modul>/<file>.php', [...])`.
- Seluruh halaman terautentikasi wajib membungkus konten dengan `views/layout/header.php` dan `views/layout/footer.php`.
- Gunakan satu file `form.php` bersama untuk tambah dan ubah data dengan penanda boolean `$isEdit`.

---

## 7. Penanganan Galat (*Error Handling*), Kontrak Return Value, & Pencegahan 4 Jenis Error PHP

### 7.1 Pencegahan 4 Klasifikasi Galat (Error) PHP
Sesuai klasifikasi galat PHP pada materi perkuliahan, setiap kode SIGMA wajib dirancang untuk mencegah dan menangani keempat jenis error berikut:

| Jenis Galat PHP | Karakteristik | Standar Pencegahan & Penanganan di SIGMA |
|---|---|---|
| **1. Parse Error (*Syntax Error*)** | Kesalahan sintaks (`;`, tanda kutip, kurung kurawal tidak seimbang) yang langsung menghentikan eksekusi skrip. | Wajib jalankan `php -l <file>` pada seluruh berkas PHP yang diubah sebelum commit. Gunakan editor/IDE dengan penyorotan sintaks aktif. |
| **2. Fatal Error** | PHP memahami sintaks, tetapi gagal mengeksekusi (mis. memanggil fungsi/class yang belum didefinisikan atau `require` file yang hilang) dan langsung menghentikan skrip. | Selalu deklarasikan `require_once __DIR__ . '/...'` eksplisit untuk setiap class yang dipakai; di `index.php` cek `file_exists()`, `class_exists()`, dan `method_exists()` sebelum pemanggilan dinamis. |
| **3. Warning Error** | Kesalahan non-fatal yang tidak menghentikan skrip, misalnya berkas tidak ditemukan (`include`, `file_get_contents`) atau ketidaksesuaian tipe/jumlah parameter fungsi (seperti `Array to string conversion`). | Cek `is_file()`/`is_readable()` atau gunakan `StoragePath::resolve()` sebelum membaca berkas; validasi input skalar dengan `is_string()` sebelum `trim()`; gunakan `type hint` argumen yang tepat. |
| **4. Notice Error** | Akses terhadap variabel atau indeks array yang belum didefinisikan (*undefined variable/index*); tidak menghentikan skrip, tetapi memicu bug diam-diam. | Selalu inisialisasi variabel sebelum dipakai dan gunakan operator null-coalescing (`$arr['key'] ?? ''`) atau `isset()` sebelum membaca `$_GET`, `$_POST`, `$_SESSION`, atau kolom opsional DB. |

### 7.2 Kontrak Nilai Kembalian (*Error Return Values*) yang Terstandar
Setiap fungsi/method harus memiliki pola nilai kembalian (*return contract*) yang konsisten dan mudah di-debug:
- **Pencarian 1 data:** kembalikan `?array` (`array` bila ditemukan, `null` bila tidak ditemukan / UUID tidak valid).
- **Pencarian daftar data:** kembalikan `array` (array kosong `[]` bila tidak ada hasil, bukan `null`/`false`).
- **Aksi boolean sederhana:** kembalikan `bool` (`true` berhasil, `false` gagal).
- **Operasi proses/validasi kompleks:** kembalikan array terstruktur yang seragam, misalnya:
  - `['success' => bool, 'message' => string, ...]` (contoh: `PdfStamper::stampDocument()`).
  - `['valid' => bool, 'error' => ?string]` (contoh: `SignatureImageValidator::validate()`).
  - `['allowed' => bool, 'retry_after' => int, 'reason' => ?string]` (contoh: `RateLimiter::check()`).

### 7.3 Pemisahan Exception Bisnis vs Teknis & Halaman Error Seragam
- **Exception Bisnis (`\DomainException`):** Lempar `\DomainException` pada pelanggaran aturan bisnis yang pesannya aman dan memang ditujukan untuk pengguna (contoh: mengubah jurusan induk prodi yang masih dipakai civitas aktif, atau giliran penandatangan tidak sesuai).
- **Exception Teknis (`\Throwable` / `\PDOException`):** Tangkap error teknis, **wajib** catat detail ke `error_log('[Controller::method] ' . $e->getMessage())`, dan tampilkan pesan umum yang aman di `$_SESSION['flash']`. **Dilarang** menampilkan detail SQL, path file server, atau *stack trace* ke pengguna.
- **Global Uncaught Exception Handler:** `index.php` mendaftarkan `set_exception_handler()` yang mencatat error ke log dan menampilkan halaman aman `views/errors/crash.php` (`HTTP 500`).
- **Halaman 401/403/404 Seragam:** Wajib gunakan `sigma_render_404()` atau `sigma_render_403()` dari `core/HttpError.php`. Dilarang mencetak teks mentah seperti `echo '404 Not Found';`.

```php
// BAIK
try {
    $this->model->approveDocument($id, $this->userId);
} catch (\DomainException $e) {
    $_SESSION['flash'] = ['type' => 'danger', 'message' => $e->getMessage()];
} catch (\Throwable $e) {
    error_log('[Documents::approve] ' . $e->getMessage());
    $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Gagal menyetujui dokumen. Silakan coba kembali.'];
}

// BURUK — membocorkan detail SQL/internal ke pengguna
} catch (\Throwable $e) {
    $_SESSION['flash'] = ['type' => 'danger', 'message' => $e->getMessage()];
}
```

---

## 8. Standar Basis Data & SQL (PostgreSQL)

1. **Koneksi & Prepared Statements Wajib:**
   - Ambil koneksi di konstruktor model melalui `global $conn; $this->db = $conn;`.
   - **Wajib** gunakan PDO prepared statements (`prepare()` + `execute([...])`) untuk seluruh parameter dinamis. Dilarang keras menggabungkan variabel langsung ke string SQL.
2. **Primary Key UUID v4 & Guard Format UUID:**
   - Buat ID di PHP memakai `Uuid::uuid4()->toString()` (`CHAR(36)`).
   - Validasi format UUID dengan `isValidUuid()` (`/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i`) di awal method model sebelum menjalankan query ke kolom `CHAR(36)`.
3. **Soft Delete:**
   - Standar penghapusan data adalah soft delete (`UPDATE ... SET deleted_at = NOW(), updated_at = NOW()`), dan seluruh query baca wajib menyertakan `deleted_at IS NULL` (pengecualian terdokumentasi: hard delete `document_templates`).
4. **Transaksi Atomik & Anti-Deadlock:**
   - Operasi multi-tabel (`submitDocument`, `approveDocument`, `signDocument`, `declineDocument`, `CivitasModel::delete`) wajib dibungkus `beginTransaction()` / `commit()` / `rollBack()`.
   - Kunci baris aktif menggunakan `FOR NO KEY UPDATE` (bukan `FOR UPDATE` polos yang memblokir FK `FOR KEY SHARE`) dengan urutan kunci seragam (`documents` terlebih dahulu, baru `document_signers`).
5. **Tipe Status & Sinkronisasi Skema:**
   - Gunakan `VARCHAR(50) + CHECK (...)` (bukan custom `ENUM` PostgreSQL) agar selaras dengan PDO dan mudah diubah.
   - Setiap perubahan skema tabel atau rutin PL/pgSQL (`fn_*`, `sp_*`, trigger) **wajib** disinkronkan di kedua berkas: `MVC_example/database/schema.sql` dan `database/schema.sql` di root repo.

---

## 9. Standar Keamanan Kode (*Secure Coding Practices*)

1. **Pencegahan XSS:** Seluruh output data pengguna atau database di view **wajib** di-escape memakai `htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8')`.
2. **Proteksi CSRF:** Setiap `<form method="POST">` **wajib** menyertakan `<?= Csrf::field() ?>` (diverifikasi terpusat di `index.php` dan dirotasi saat login/logout).
3. **Sanitasi & Validasi Tipe/Panjang Input:**
   - Seluruh input eksternal dibersihkan dari byte NUL (`\0`) dan byte non-UTF-8 oleh `sigma_sanitize_utf8()` di `index.php`.
   - Pembacaan field skalar dari `$_POST` atau `$_GET` **wajib** memeriksa `is_string()` terlebih dahulu agar input array manipulatif (`name[]=x`) tidak memicu *Warning*:

   ```php
   // BAIK
   $name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';

   // BURUK — memicu Warning jika klien mengirim name[]=abc
   $name = trim((string) ($_POST['name'] ?? ''));
   ```

   - Batasi panjang string (`mb_strlen()`) sesuai batas kolom DB dan gunakan whitelist untuk nilai tetap (`type`, `status`, `degree`, `category`).
4. **Otorisasi di Sisi Server:** Jangan mengandalkan penyembunyian tombol di UI. Setiap endpoint mutasi/baca privat wajib memverifikasi peran (`admin` vs `user`), kepemilikan (`uploader_id`, `user_id`), atau status giliran (`step_order == current_step` dan `status === 'pending'`).
5. **Unggahan Berkas & Storage Privat:**
   - Seluruh berkas PDF dokumen, PNG tanda tangan, dan DOCX template disimpan di `storage/` dan hanya boleh disajikan lewat rute streaming controller dengan validasi jalur kanonikal `StoragePath::resolve()`.
   - Validasi unggahan wajib mencakup: kode error upload, batas ukuran file, ekstensi, MIME type via `finfo`, serta integritas konten (PDF non-enkripsi via `PdfStamper`, PNG ber-alpha transparan via `SignatureImageValidator`, arsip OOXML + batas dekompresi pada `.docx`).
   - Buat salinan fisik terisolasi (*isolated copy*) ke `storage/signatures/documents/{signature_id}.png` saat penandatanganan.
6. **Autentikasi, Rate Limiting, & Pengelolaan Rahasia:**
   - Password wajib di-hash dengan `password_hash(..., PASSWORD_BCRYPT)` dan diverifikasi dengan `password_verify()`.
   - Endpoint `/auth/login` dan `/auth/register` dilindungi CAPTCHA *one-time use* (TTL 5 menit) dan `RateLimiter` dua lapis (sesi & IP).
   - Dilarang keras menyimpan kredensial produksi atau meng-commit `config/local.php` ke Git (gunakan `config/local.example.php` sebagai templat).

---

## 10. Standar Frontend (HTML, CSS, & JavaScript)

1. **Konsistensi Design System SIGMA:**
   - Gunakan token CSS di `assets/css/style.css` (`--sigma-navy`, `--sigma-purple-600`, `--sigma-lavender`, `--text-heading`, `--text-muted`, `--border-subtle`) dan komponen siap pakai (`.card-sigma`, `.btn-sigma-navy`, `.btn-sigma-outline`, `.badge-sigma-*`).
   - Warna hijau (`--sigma-success-*`) dikhususkan untuk indikator status valid/selesai, bukan warna tombol aksi utama.
2. **Keamanan Event JavaScript:**
   - **Dilarang** menyisipkan data DB ke inline event handler seperti `onclick="confirmDelete('<?= $row['name'] ?>')"` karena rentan `SyntaxError` (tanda kutip) maupun XSS.
   - Gunakan atribut `data-*` yang di-escape dengan `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` dan tangani lewat `addEventListener` terpusat.

```html
<!-- BAIK -->
<button type="button"
        class="btn-delete-item"
        data-id="<?= htmlspecialchars($row['id'], ENT_QUOTES, 'UTF-8') ?>"
        data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>">
    Hapus
</button>

<!-- BURUK -->
<button onclick="confirmDelete('<?= $row['id'] ?>', '<?= $row['name'] ?>')">Hapus</button>
```

3. **Tata Letak Visual Tanda Tangan & QR:**
   - Posisi dan ukuran slot **wajib** disimpan dalam persentase halaman (`x_percent`, `y_percent`, `width_percent`, `height_percent`, `page_number`), bukan piksel absolut.
   - Tampilan gambar tanda tangan di dalam slot wajib mempertahankan rasio aspek (*fit-contain*) agar tidak melar atau gepeng.

---

## 11. Komentar Kode & Dokumentasi

- **Docblock (`/** ... */`) Wajib:** Tulis docblock di atas setiap `class` dan `method` publik dalam **Bahasa Indonesia** yang menjelaskan tujuan, rute HTTP (untuk controller), parameter/return contract, atau efek transaksi (untuk model).
- **Komentar Inline yang Bermakna:** Tulis komentar inline untuk menjelaskan **alasan bisnis (*why*) atau mitigasi teknis** (mis. referensi `ADR-01`, `BUG-30`, anti-deadlock `FOR NO KEY UPDATE`), bukan mengulang kode yang sudah jelas terbaca.
- **Kebersihan Kode:** Dilarang membiarkan kode mati (*commented-out code*) atau pernyataan debug sementara (`var_dump()`, `print_r()`, `console.log()` uji coba) masuk ke repositori.
- **Dokumentasi Proyek Hidup:** Pastikan `README.md`, `MVC_example/README.md`, `docs/workflow/decisions.md` (ADR), dan `docs/workflow/bugs.md` diperbarui setiap kali ada keputusan arsitektur atau perbaikan bug penting.

---

## 12. Manajemen Dependensi (*Dependency Management*)

1. **Semantic Versioning (SemVer):** Setiap dependensi di `MVC_example/composer.json` wajib mencantumkan batasan versi SemVer yang jelas (mis. `"ramsey/uuid": "^4.9"`), bukan wildcard bebas (`"*"` atau `"dev-main"`).
2. **Lock File Wajib Di-commit:** Berkas `MVC_example/composer.lock` **wajib ikut di-commit** ke repositori agar seluruh anggota tim memasang versi pustaka yang 100% identik, sedangkan direktori `vendor/` tetap di-ignore di `.gitignore`.
3. **Pembaruan & Pemindaian Kerentanan:**
   - Gunakan `composer install` (bukan `composer update`) saat menyiapkan environment dari repositori agar versi tetap terkunci pada `composer.lock`.
   - Jalankan `composer audit` secara berkala sebelum rilis/presentasi untuk memeriksa apakah ada kerentanan keamanan (*security advisory*) pada pustaka pihak ketiga.
   - Jangan menambah pustaka baru tanpa kesepakatan tim (selaras dengan prinsip **KISS** & **YAGNI**).

---

## 13. Strategi Pengujian & Verifikasi (*Testing*)

Pada tahap pengembangan PBL saat ini, SIGMA belum menggunakan framework *automated test* (seperti PHPUnit). Oleh karena itu, standar pengujian wajib proyek diterapkan dalam **3 lapis verifikasi terstruktur**:

1. **Verifikasi Statis / Sintaks (Wajib sebelum commit):**
   - Lulus `php -l` pada seluruh file PHP yang diubah untuk memastikan bebas **Parse Error**.
   - Bebas error konsol browser pada seluruh blok JavaScript (dan lulus `node --check` bila mengubah berkas `.js`).
2. **Pengujian Fungsional & Integrasi Manual End-to-End:**
   - Setiap fitur atau perbaikan bug wajib diuji manual pada server lokal (`composer serve` atau Laragon Apache) terhadap:
     - **Alur normal (*happy path*):** mis. registrasi → login CAPTCHA → ajukan dokumen → atur slot → review admin → tanda tangan berjenjang → unduh PDF final → verifikasi QR `/verify`.
     - **Alur negatif & batas (*edge cases*):** input kosong, tipe input manipulatif (`name[]=x`), unggah file invalid/terenkripsi/non-transparan, pelanggaran urutan tanda tangan, akses lintas role (`user` membuka `/civitas` atau `/departments`), dan penolakan dokumen (*reject* / *decline*).
   - Periksa log error PHP untuk memastikan tidak ada **Warning** atau **Notice** tersembunyi selama alur berjalan.
3. **Rencana Pengembangan Pengujian Otomatis (Tahap Lanjutan):**
   - Jika proyek dilanjutkan ke tahap produksi kampus, pengujian otomatis disarankan dimulai dengan **Unit Test** (PHPUnit) untuk helper *pure function* (`StoragePath`, `RateLimiter`, `SignatureImageValidator`, `CivitasModel::validateEmailDomain`) dan **Integration Test** untuk alur transaksi status dokumen (`DocumentsModel`) dengan target bertahap minimal 70% *coverage* pada lapisan domain/core.

---

## 14. Alur Kerja Git & Checklist Sebelum Commit

### 14.1 Struktur Repo Bersarang
Repositori kode aplikasi berada di dalam `MVC_example/` (gitlink terhadap repo root):
1. Lakukan `git add` dan `git commit` perubahan kode aplikasi terlebih dahulu di dalam `MVC_example/`.
2. Setelah itu, kembali ke root repositori untuk mencatat pembaruan pointer `MVC_example` dan file dokumentasi (`docs/`, `database/schema.sql`).

### 14.2 Format Pesan Commit (*Conventional Commits*)
Gunakan format `<tipe>(<lingkup>): <ringkasan singkat>`:

- `feat(documents): tambah fitur pembatalan tanda tangan oleh admin`
- `fix(prodi): kunci edit jurusan induk saat masih ada civitas aktif`
- `refactor(errors): pusatkan render halaman 403 dan 404 di HttpError`
- `docs(guidelines): selaraskan coding guidelines dengan materi perkuliahan`
- `style(ui): rapikan jarak kartu statistik dashboard`

### 14.3 Checklist Wajib Sebelum Commit
- [ ] Seluruh file PHP yang diubah lulus pemeriksaan sintaks (`php -l <file>`) — bebas **Parse Error**.
- [ ] Seluruh blok JavaScript yang diubah bebas error konsol browser (dan lulus `node --check` bila file `.js`).
- [ ] Seluruh rute yang ditambah/diubah sudah diuji manual (alur normal & kasus gagal) tanpa memunculkan **Fatal**, **Warning**, atau **Notice Error**.
- [ ] Penamaan mengikuti konvensi (`camelCase` variabel/method, `UPPER_SNAKE_CASE` konstanta, tanpa angka acak, satu variabel satu tujuan) serta blok `{ ... }` dan indentasi 4 spasi konsisten.
- [ ] Tidak ada `goto`, `var_dump()`, `die()`, kode mati, kredensial rahasia, `config/local.php`, atau berkas sementara/uji yang ikut ter-stage.
- [ ] Jika menambah/mengubah paket Composer, `composer.lock` ikut diperbarui dan sudah dicek dengan `composer audit`.
- [ ] Jika ada perubahan tabel atau rutin SQL, `MVC_example/database/schema.sql` dan `database/schema.sql` di root sudah 100% sinkron.

---

## 15. Referensi & Dasar Acuan

Pedoman ini disusun berdasarkan sumber perkuliahan dan standar industri berikut:
1. **Materi Perkuliahan:** *Menerapkan Coding Guidelines dan Best Practices dalam Penulisan Program* (`Materi Coding Guidelines.pptx` — Jurusan TIK, Politeknik Negeri Jakarta).
2. **PHP-FIG PSR-12:** *Extended Coding Style Guide* — https://www.php-fig.org/psr/psr-12/
3. **GeeksforGeeks:** *Coding Standards and Guidelines* — https://www.geeksforgeeks.org/coding-standards-and-guidelines/
4. **JavaTpoint:** *Software Engineering — Coding* — https://www.javatpoint.com/software-engineering-coding
5. **Hackr.io:** *Programming Paradigms* — https://hackr.io/blog/programming-paradigms
6. **Dokumen Internal SIGMA:** `docs/workflow/decisions.md` (ADR), `docs/workflow/bugs.md`, dan `docs/workflow/ux-guidelines.md`.
