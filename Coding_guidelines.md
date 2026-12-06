# Coding Guidelines — SIGMA (Sistem Tanda Tangan Digital Kampus)

Dokumen ini menjadi pedoman standar penulisan kode bagi seluruh anggota tim pengembang **SIGMA** agar kode tetap konsisten, mudah dibaca, aman, dan mudah dipelihara bersama.

---

## 1. Ruang Lingkup & Tech Stack

Pedoman ini berlaku untuk seluruh kode aplikasi di direktori `MVC_example/`.

| Komponen | Standar Resmi SIGMA |
|---|---|
| Bahasa Backend | Native PHP 8.x (pola MVC tanpa framework eksternal) |
| Basis Data | PostgreSQL 14+ / 18.x melalui PDO (`pgsql`), role non-superuser (`sigma_app`) |
| Frontend | HTML5, Bootstrap 5 + Bootstrap Icons (CDN), CSS kustom (`assets/css/style.css`), Vanilla JavaScript, PDF.js lokal (`assets/js/pdf.min.js`) |
| Pustaka Composer | `ramsey/uuid` (`^4.9`), `setasign/fpdi` (`^2.6`), `setasign/fpdf` (`^1.9`), `chillerlan/php-qrcode` (`^5.0`), `drainerlight/php-pdf-decompressor` (`^0.1.0`) |
| Bahasa Dokumentasi & UI | Bahasa Indonesia (komentar kode, docblock, pesan validasi/flash, dokumen proyek) |

---

## 2. Struktur Direktori & Arsitektur MVC

Setiap file harus ditempatkan sesuai tanggung jawabnya:

```text
MVC_example/
├── index.php          # Front Controller, routing allowlist, session & CSRF guard global
├── config/            # Konfigurasi koneksi DB (database.php) & lokal (local.php, di-ignore Git)
├── controllers/       # Alur HTTP, validasi input, otorisasi peran/kepemilikan, panggil model & view
├── models/            # Akses basis data PostgreSQL (PDO prepared statements & transaksi)
├── views/             # Template HTML/PHP per modul + layout/header.php & layout/footer.php
├── core/              # Utilitas lintas modul (Loader, Csrf, HttpError, RateLimiter, StoragePath, PdfStamper, VerificationQrCode, SignatureImageValidator)
├── database/          # Skema kanonik (schema.sql), seeder SQL, dokumentasi fungsi DB
├── assets/            # Berkas statis publik (css/, js/, img/) — satu-satunya direktori aset publik
├── storage/           # Berkas privat (PDF dokumen, PNG tanda tangan, DOCX template) — DILARANG diakses langsung
└── tools/             # Skrip CLI pemeliharaan (migrate.php, seed.php, make-mvc.php)
```

### Aturan Arsitektur Wajib
1. **Tanpa Autoload Class Aplikasi:** Hanya pustaka Composer (`vendor/autoload.php`) yang dimuat otomatis. Setiap controller, model, dan core helper **wajib** memuat dependensinya secara eksplisit dengan `require_once __DIR__ . '/...'`.
2. **Pemisahan Tanggung Jawab (MVC):**
   - **Controller** tidak boleh menulis query SQL mentah (kecuali penandaan ringan yang tidak dimiliki model lain — usahakan seluruh SQL berada di Model).
   - **Model** tidak boleh mengakses `$_POST`, `$_GET`, `$_SESSION`, atau mengirim `header('Location: ...')`.
   - **View** hanya bertanggung jawab untuk tampilan; tidak boleh menjalankan query database atau logika mutasi bisnis.
3. **Daftar Putih Rute (*Route Allowlist*):** Modul resmi SIGMA wajib didaftarkan pada `$allowedRoutes` di `index.php`.
4. **Modul Arsip UTS:** Folder/file contoh `accounts/`, `account_types/`, `actions/` (`Accounts.php`, `AccountTypes.php`, `Actions.php`) merupakan arsip skeleton awal dan **dilarang** diubah atau dijadikan acuan fitur SIGMA.

---

## 3. Konvensi Penamaan (*Naming Conventions*)

| Elemen | Konvensi | Contoh Benar | Contoh Salah |
|---|---|---|---|
| File & Class Controller | `PascalCase` (jamak sesuai resource) | `Documents.php` → `class Documents`, `UserSignatures.php` | `document.php`, `user_signatures.php` |
| File & Class Model | `PascalCase` + akhiran `Model` | `DocumentsModel.php` → `class DocumentsModel` | `Document_model.php` |
| File & Class Core Helper | `PascalCase` | `PdfStamper.php`, `StoragePath.php`, `HttpError.php` | `pdf_stamper.php` |
| Folder View & URL Resource | `kebab-case` | `/user-signatures`, `views/document-templates/form.php` | `/userSignatures`, `views/DocumentTemplates/` |
| Method & Variabel PHP / JS | `camelCase` | `getById()`, `$activeCivitasCount`, `renderPdfPage()` | `get_by_id()`, `$ActiveCount` |
| Konstanta Class / Global | `UPPER_SNAKE_CASE` | `BASE_URL`, `MAX_TEMPLATES_PER_USER`, `ALLOWED_DEGREES` | `baseUrl`, `maxTemplates` |
| Fungsi Global Helper | `snake_case` berprefiks `sigma_` | `sigma_render_404()`, `sigma_render_403()`, `sigma_sanitize_utf8()` | `render404()` (di global scope) |
| Tabel & Kolom PostgreSQL | `snake_case` | `document_signers`, `final_file_hash`, `deleted_at` | `DocumentSigners`, `finalFileHash` |
| Stored Function / Procedure | `fn_*` / `sp_*` (`snake_case`) | `fn_document_status_counts`, `sp_cancel_signing_document` | `getDocCount`, `CancelDoc` |
| Constraint & Index SQL | `fk_*`, `chk_*`, `uq_*`, `idx_*` | `fk_study_programs_department`, `idx_documents_status` | `constraint1` |
| CSS Variable & Class SIGMA | `--sigma-*`, `.btn-sigma-*`, `.card-sigma` | `--sigma-navy`, `--sigma-purple-600`, `.btn-sigma-navy` | `--primaryColor`, `.MyBtn` |

---

## 4. Standar Penulisan Kode PHP

Mengacu pada **PSR-12** yang disesuaikan dengan struktur skeleton proyek:

### 4.1 Format & Tipografi Kode
- Gunakan **4 spasi** untuk indentasi (bukan tab).
- Gunakan encoding **UTF-8** tanpa BOM, tag pembuka `<?php` penuh (hindari `<?`), dan **hilangkan tag penutup `?>`** pada file PHP murni (controller, model, core).
- Kurung kurawal `{` untuk **class** dan **method** berada di baris baru; untuk **struktur kontrol** (`if`, `elseif`, `else`, `foreach`, `try`, `catch`) berada di baris yang sama dengan satu spasi.
- Gunakan perbandingan ketat (`===`, `!==`, `in_array(..., true)`) kecuali ada alasan jelas.
- Deklarasikan *type hint* parameter dan *return type* (`string`, `?string`, `int`, `bool`, `array`, `void`) pada method baru maupun hasil refactoring.

```php
// BAIK
public function getStudyProgramById(string $id): ?array
{
    if (!$this->isValidUuid($id)) {
        return null;
    }
    // ...
}

// KURANG BAIK
public function get_prodi($id) {
    if ($id == '') return null;
    // ...
}
```

### 4.2 Routing, Metode HTTP, & Pola PRG (*Post-Redirect-Get*)
- Aksi mutasi (`store`, `update`, `delete`, `approve`, `reject`, `decline`, `withdraw`, `cancel`) **hanya menerima `POST`** (dikunci terpusat di `index.php`).
- Aksi pembacaan (`index`, `detail`, `create`, `edit`, `arrange`, `preview`, `download`) **hanya menerima `GET`** (pengecualian resmi `GET + POST`: `Auth::login`, `Auth::register`, `Documents::sign`).
- Setiap link dan redirect **wajib** memakai konstanta `BASE_URL` agar aplikasi berjalan seragam baik di `composer serve` maupun subdirektori Laragon/Apache.
- Setiap aksi `POST` yang selesai bermutasi wajib melakukan redirect + `exit;` disertai umpan balik `$_SESSION['flash']` (pola **PRG** untuk mencegah *double submit* saat refresh):

```php
$_SESSION['flash'] = [
    'type'    => 'success', // 'success' | 'danger' | 'warning' | 'info'
    'message' => 'Data jurusan "' . $input['name'] . '" berhasil ditambahkan.',
];
header('Location: ' . BASE_URL . '/departments');
exit;
```

### 4.3 Penanganan Error, Exception, & Halaman 403/404
- **Pisahkan Exception Bisnis vs Teknis:**
  - Lempar `\DomainException` pada pelanggaran aturan bisnis yang memang ditujukan untuk dibaca pengguna (contoh: pindah jurusan induk prodi yang masih dipakai civitas, atau giliran penandatangan tidak valid).
  - Tangkap `\Throwable` / `\PDOException` untuk error teknis: **wajib** catat detail `$e->getMessage()` ke `error_log('[Controller::method] ' . $e->getMessage())`, dan tampilkan pesan umum yang aman di `$_SESSION['flash']`. **Dilarang** menampilkan detail SQL, path server, atau pesan exception internal ke antarmuka pengguna.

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

// BURUK — membocorkan pesan internal ke pengguna
} catch (\Throwable $e) {
    $_SESSION['flash'] = ['type' => 'danger', 'message' => $e->getMessage()];
}
```

- **Halaman Error Seragam:** Untuk respon HTTP `401`, `403`, atau `404` di seluruh controller, **wajib** gunakan `sigma_render_404()` atau `sigma_render_403()` dari `core/HttpError.php`. Dilarang mencetak teks mentah seperti `echo '404 Not Found';` atau `exit('Akses ditolak.');`.

### 4.4 Pola View
- Muat view melalui `$this->load->view('views/<modul>/<file>.php', [...])`.
- Seluruh halaman terautentikasi wajib membungkus konten dengan `views/layout/header.php` dan `views/layout/footer.php`.
- Gunakan satu file `form.php` bersama untuk tambah dan ubah data dengan penanda boolean `$isEdit`.

---

## 5. Standar Basis Data & SQL (PostgreSQL)

1. **Koneksi & Prepared Statements Wajib:**
   - Ambil koneksi di konstruktor model melalui `global $conn; $this->db = $conn;`.
   - **Wajib** gunakan PDO prepared statements (`prepare()` + `execute([...])`) untuk seluruh parameter dinamis. Dilarang keras menggabungkan variabel langsung ke string SQL.
2. **Primary Key UUID v4 & Guard Format UUID:**
   - Buat ID di PHP memakai `Uuid::uuid4()->toString()` (`CHAR(36)`).
   - Validasi format UUID dengan `isValidUuid()` (`/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i`) di awal method model sebelum menjalankan query ke kolom `CHAR(36)`.
3. **Soft Delete:**
   - Standar penghapusan data adalah soft delete (`UPDATE ... SET deleted_at = NOW(), updated_at = NOW()`), dan seluruh query baca wajib menyertakan `deleted_at IS NULL` (pengecualian terdokumentasi: hard delete `document_templates`).
4. **Transaksi Atomik & Anti-Deadlock:**
   - Operasi multi-tabel (seperti `submitDocument`, `approveDocument`, `signDocument`, `declineDocument`, `CivitasModel::delete`) wajib dibungkus `beginTransaction()` / `commit()` / `rollBack()`.
   - Kunci baris aktif menggunakan `FOR NO KEY UPDATE` (bukan `FOR UPDATE` polos yang memblokir FK `FOR KEY SHARE`) dengan urutan kunci seragam (`documents` terlebih dahulu, baru `document_signers`).
5. **Tipe Status & Trigger:**
   - Gunakan `VARCHAR(50) + CHECK (...)` (bukan custom `ENUM` PostgreSQL) agar selaras dengan PDO dan mudah diubah.
   - Setiap perubahan skema tabel atau rutin PL/pgSQL (`fn_*`, `sp_*`, trigger) **wajib** disinkronkan di kedua berkas: `MVC_example/database/schema.sql` dan `database/schema.sql` di root repo.

---

## 6. Standar Keamanan Kode (*Secure Coding*)

1. **Pencegahan XSS:** Seluruh output data pengguna atau database di view **wajib** di-escape memakai `htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8')`.
2. **Proteksi CSRF:** Setiap `<form method="POST">` **wajib** menyertakan `<?= Csrf::field() ?>` (diverifikasi terpusat di `index.php`).
3. **Validasi Tipe & Panjang Input:**
   - Pembacaan field skalar dari `$_POST` atau `$_GET` **wajib** memeriksa `is_string()` terlebih dahulu agar input array manipulatif (`name[]=x`) tidak memicu `Warning: Array to string conversion`:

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
   - Validasi berkas unggahan wajib mencakup: kode error upload, batas ukuran file, ekstensi, MIME type via `finfo`, serta integritas konten (PDF non-enkripsi via `PdfStamper`, PNG ber-alpha transparan via `SignatureImageValidator`, arsip OOXML + batas entri/dekompresi pada `.docx`).
   - Buat salinan fisik terisolasi (*isolated copy*) ke `storage/signatures/documents/{signature_id}.png` saat penandatanganan agar dokumen tetap utuh meski template pengguna dihapus.
6. **Autentikasi & Rahasia:**
   - Password wajib di-hash dengan `password_hash(..., PASSWORD_BCRYPT)` dan dicek dengan `password_verify()`.
   - Dilarang keras menyimpan kredensial produksi atau meng-commit `config/local.php` ke Git.

---

## 7. Standar Frontend (HTML, CSS, & JavaScript)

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

## 8. Komentar Kode & Dokumentasi

- Tulis docblock (`/** ... */`) di atas setiap class dan method publik dalam **Bahasa Indonesia** yang menjelaskan tujuan, rute HTTP (untuk controller), atau efek transaksi (untuk model).
- Tulis komentar inline hanya untuk menjelaskan **alasan bisnis atau mitigasi teknis** (mis. referensi `ADR-01`, `BUG-30`, anti-deadlock), bukan mengulang kode yang sudah jelas.
- Hindari membiarkan kode mati (*commented-out code*) atau pernyataan debug (`var_dump`, `print_r`, `console.log` sementara) masuk ke repositori.

---

## 9. Alur Kerja Git & Checklist Sebelum Commit

### 9.1 Struktur Repo Bersarang
Repositori kode aplikasi berada di dalam `MVC_example/` (gitlink terhadap repo root):
1. Lakukan `git add` dan `git commit` perubahan kode aplikasi terlebih dahulu di dalam `MVC_example/`.
2. Setelah itu, kembali ke root repositori untuk mencatat pembaruan pointer `MVC_example` dan file dokumentasi (`docs/`, `database/schema.sql`).

### 9.2 Format Pesan Commit (*Conventional Commits*)
Gunakan format `<tipe>(<lingkup>): <ringkasan singkat>`:

- `feat(documents): tambah fitur pembatalan tanda tangan oleh admin`
- `fix(prodi): kunci edit jurusan induk saat masih ada civitas aktif`
- `refactor(errors): pusatkan render halaman 403 dan 404 di HttpError`
- `docs(workflow): perbarui status penyelesaian BUG-35`
- `style(ui): rapikan jarak kartu statistik dashboard`

### 9.3 Checklist Wajib Sebelum Commit
- [ ] Seluruh file PHP yang diubah lulus pemeriksaan sintaks (`php -l <file>`).
- [ ] Seluruh blok JavaScript yang diubah bebas error konsol browser (dan lulus `node --check` bila file `.js`).
- [ ] Rute yang ditambah/diubah sudah diuji manual di browser (`composer serve` pada `http://localhost:5000`), baik alur normal maupun kasus gagal/validasi.
- [ ] Tidak ada `var_dump()`, `die()`, kredensial rahasia, `config/local.php`, atau berkas sementara/uji yang ikut ter-stage.
- [ ] Jika ada perubahan tabel atau rutin SQL, `MVC_example/database/schema.sql` dan `database/schema.sql` di root sudah 100% sinkron.
