<div align="center">

# SIGMA
### Sistem Tanda Tangan Digital Kampus — Politeknik Negeri Jakarta

<img src="assets/img/logo.png" alt="SIGMA Logo" width="160"/>

<br>
<br>

[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-14%2B%20%2F%2018.x-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)](https://www.postgresql.org/)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952B3?style=for-the-badge&logo=bootstrap&logoColor=white)](https://getbootstrap.com/)
[![Architecture](https://img.shields.io/badge/Architecture-Native_PHP_MVC-2d2b4b?style=for-the-badge)](#%EF%B8%8F-arsitektur-sistem)
[![GitHub](https://img.shields.io/badge/GitHub-Repository-181717?style=for-the-badge&logo=github)](https://github.com/RajaaryaDP/Sigma-Digital-Signer)
[![Database Schema](https://img.shields.io/badge/PostgreSQL-Schema_SQL-78629e?style=for-the-badge)](database/schema.sql)

**Project Based Learning (PBL) — Semester 3 · D4 Teknik Informatika · Jurusan TIK, Politeknik Negeri Jakarta**

**Oleh Kelompok 3 (DPR) — TI 3C**

</div>

---

## 📋 Daftar Isi

- [Tim Developer](#-tim-developer)
- [Tentang Proyek](#-tentang-proyek)
- [Fitur Unggulan](#-fitur-unggulan)
- [Screenshot Aplikasi](#-screenshot-aplikasi)
- [Teknologi](#-teknologi)
- [Arsitektur Sistem](#-arsitektur-sistem)
- [Arsitektur Keamanan](#-arsitektur-keamanan)
- [Instalasi & Setup](#-instalasi--setup)
- [Penggunaan](#-penggunaan)
- [Dokumentasi Rute Aplikasi](#-dokumentasi-rute-aplikasi)
- [Pengujian & Standar Kode](#-pengujian--standar-kode)
- [Dokumentasi Terkait](#-dokumentasi-terkait)

---

## 👥 Tim Developer

| Nama | NIM | Peran Utama | GitHub |
|------|-----|-------------|--------|
| **Raja Arya Darma Putra** | `2507411029` | Project Manager | [@RajaaryaDP](https://github.com/RajaaryaDP) |
| **Deni Dwi Prasetya** | `2507411026` | System Analyst | — |
| **Arya Dwi Prasetyo** | `2507411027` | UI/UX Designer | — |
| **Fadhillah Ravid Baladewa** | `2507411023` | Programmer | — |
| **Arraya Andhika** | `2507411086` | System Testing & Documentation | — |

---

## 🎯 Tentang Proyek

### Latar Belakang

Proses pengesahan dokumen resmi di lingkungan kampus (seperti lembar pengesahan, surat izin penelitian, surat tugas, maupun berkas akademik lintas jabatan) masih banyak dilakukan secara manual berbasis kertas. Mahasiswa dan civitas harus mencetak berkas, mengantre secara fisik dari satu pejabat ke pejabat lain secara berurutan, menghadapi risiko dokumen terselip, serta belum adanya mekanisme cepat bagi pihak luar untuk memverifikasi keaslian tanda tangan maupun keutuhan isi dokumen PDF yang beredar.

### Solusi yang Ditawarkan

**SIGMA (Sistem Tanda Tangan Digital Kampus)** mendigitalisasi seluruh siklus pengesahan dokumen akademik Politeknik Negeri Jakarta dalam satu platform web terpadu dari **Pengaju → Admin Verifikator → Penandatangan Berjenjang → Verifikator Publik**:

1. **Pengajuan & Penataan Slot Visual** — Pengaju mengunggah PDF, memilih alur *Tanda Tangan Mandiri* atau *Berjenjang (Sequential)*, lalu menyeret kotak slot tanda tangan langsung di atas pratinjau PDF (koordinat berbasis persentase halaman).
2. **Verifikasi Administratif** — Untuk dokumen berjenjang, Administrator meninjau kelengkapan berkas sebelum mengaktifkan giliran tanda tangan tahap pertama (atau menolak dengan catatan alasan).
3. **Penandatanganan Berjenjang & Stamping PDF Final** — Setiap pejabat menandatangani sesuai urutan gilirannya (`step_order == current_step`) menggunakan format `QR + Tanda Tangan + Nama` (template/kanvas digital/upload PNG transparan) atau `Hanya Kode QR`. Setelah semua tahap selesai, server otomatis menerbitkan PDF final berstempel lengkap dengan QR Code unik, footer resmi, dan sidik jari **SHA-256**.
4. **Verifikasi Publik & Uji Keutuhan Anti-Modifikasi** — Siapa pun dapat memindai QR Code atau memasukkan token UUID di halaman `/verify` untuk memeriksa profil resmi penandatangan, rantai pengesahan, serta mengunggah berkas PDF untuk diuji keutuhannya secara otomatis (*client-side SHA-256*).

### Tujuan Proyek

- 🎯 **Tujuan Utama**: Mempercepat, menertibkan, dan mengamankan proses penandatanganan dokumen resmi kampus secara berjenjang dan terdokumentasi.
- 👥 **Target Pengguna**: Mahasiswa, Dosen, Ketua Jurusan (Kajur), Tenaga Kependidikan (Tendik), Administrator Jurusan, serta Verifikator Publik eksternal.
- 💡 **Value Proposition**: Menggabungkan alur *sequential signing* ketat, penataan slot visual multi-halaman berbasis PDF.js, stempel QR + SHA-256 otomatis, *immutable snapshot* biodata penandatangan, dan pengecekan anti-modifikasi PDF langsung di browser dalam arsitektur Native PHP MVC + PostgreSQL tanpa ketergantungan framework eksternal.

---

## ✨ Fitur Unggulan

### Fitur Utama

| Fitur | Deskripsi | Keunggulan |
|-------|-----------|------------|
| **Alur Penandatanganan Berjenjang (*Sequential*) & Mandiri (*Single*)** | Mendukung tanda tangan mandiri langsung selesai maupun berjenjang hingga 20 penandatangan non-self dengan penguncian urutan (`step_order == current_step`) | Penandatangan tahap berikutnya otomatis aktif setelah tahap sebelumnya selesai; penolakan 1 pihak langsung mengarsipkan batal dokumen |
| **Penataan Slot Visual Berbasis PDF.js** | Pratinjau PDF langsung di browser dengan kotak slot *drag-and-drop*, navigasi multi-halaman, dan koordinat persentase (`x_percent`, `y_percent`, `width_percent`, `height_percent`) | Posisi tanda tangan akurat di berbagai ukuran kertas (A4, F4, Letter) tanpa distorsi piksel |
| **Stamping PDF Final Otomatis (FPDI + QR + SHA-256)** | Menempelkan gambar TTD (*fit-contain*), nama, garis bawah, NIP/NIM, QR Code `SIGMA Verified`, dan watermark footer secara atomik, lengkap dengan dukungan dekompresi PDF 1.5+ | Menghasilkan PDF siap cetak & edar beserta nilai integritas `file_hash` (awal) dan `final_file_hash` (final) |
| **Verifikasi Publik QR & Uji Keutuhan PDF (*Anti-Tampering*)** | Halaman `/verify?token={UUID}` menampilkan snapshot biodata penandatangan, rantai jenjang, hash SHA-256, serta fitur **Uji Keutuhan Berkas PDF** berbasis WebCrypto SHA-256 di browser | Perubahan 1 karakter/coretan pada PDF langsung terdeteksi sebagai berkas termodifikasi tanpa perlu unggah berkas ke server |
| **Template Tanda Tangan Pribadi** | Pengguna dapat menggambar tanda tangan di kanvas HiDPI (pilihan warna tinta & ketebalan) atau mengunggah PNG transparan, lengkap dengan opsi template *default* | Saat menandatangani, sistem membuat *isolated copy* fisik sehingga dokumen lama tetap aman meski template dihapus |
| **Manajemen Master Data Kampus & Bank Template Surat** | CRUD Admin untuk Master Civitas (Dosen multi-prodi, Mahasiswa, Tendik), Master Jurusan & Program Studi, serta Bank Template Dokumen `.docx` | Registrasi mandiri civitas otomatis dicocokkan dengan whitelist Master Civitas PNJ (anti-impersonasi) |

### Fitur Tambahan & Tata Kelola

- **Review & Pembatalan oleh Administrator** — Admin dapat menyetujui (*approve*), menolak (*reject*) dengan alasan wajib, maupun membatalkan proses penandatanganan yang sedang berjalan via Stored Procedure PostgreSQL `sp_cancel_signing_document`.
- **Tarik Pengajuan (*Withdraw*)** — Pengaju dapat menarik kembali dokumen berstatus `pending_review` ke `draft` untuk penyesuaian ulang sebelum direview Admin.
- **Jejak Audit Lengkap (*Audit Trail*)** — Pencatatan *append-only* setiap aksi (`document.create`, `document.approve`, `signature.sign`, `document.cancel`, `document.download`, dll.) lengkap dengan timestamp, IP, User-Agent, dan detail JSON.
- **Desain Responsif Identitas SIGMA** — Antarmuka konsisten berbasis design token SIGMA Navy & Purple (Bootstrap 5 + custom CSS) yang nyaman digunakan di desktop maupun ponsel.

---

## 📸 Screenshot Aplikasi

### Halaman Publik & Autentikasi

<div align="center">
  <img src="docs/screenshots/homepage.png" alt="Landing Page SIGMA" width="820"/>
  <p><em>Landing Page — Halaman beranda publik SIGMA</em></p>

  <img src="docs/screenshots/login.png" alt="Halaman Login SIGMA" width="820"/>
  <p><em>Autentikasi — Halaman masuk dengan proteksi CAPTCHA sekali pakai & Rate Limiter</em></p>

  <img src="docs/screenshots/verify-valid.png" alt="Verifikasi Publik Scan QR dan Uji Keutuhan PDF" width="820"/>
  <p><em>Verifikasi Publik (/verify) — Profil resmi penandatangan, stempel TTD, Hash SHA-256, dan Uji Keutuhan Berkas PDF anti-modifikasi</em></p>
</div>

### Ruang Kerja Pengaju & Penandatangan (User)

<div align="center">
  <img src="docs/screenshots/dashboard-user.png" alt="Dashboard Dokumen Pengguna" width="820"/>
  <p><em>Dashboard Pengguna — Ringkasan antrean tanda tangan, pengajuan berjalan, dan daftar dokumen</em></p>

  <img src="docs/screenshots/create-document.png" alt="Form Pengajuan Dokumen Baru" width="820"/>
  <p><em>Ajukan Dokumen Baru — Unggah PDF, pilih alur tunggal/berjenjang, dan filter penandatangan civitas</em></p>

  <img src="docs/screenshots/arrange-slot.png" alt="Penataan Slot Tanda Tangan Visual" width="820"/>
  <p><em>Tata Letak Slot Visual — Penempatan slot tanda tangan drag-and-drop di atas pratinjau PDF.js</em></p>

  <img src="docs/screenshots/user-signatures.png" alt="Kanvas Template Tanda Tangan Pribadi" width="820"/>
  <p><em>Template Tanda Tangan — Kanvas digital HiDPI & opsi unggah gambar PNG transparan</em></p>

  <img src="docs/screenshots/detail-document.png" alt="Detail Dokumen dan Pratinjau PDF Final Berstempel" width="820"/>
  <p><em>Detail & Pratinjau Dokumen — Stepper alur, pratinjau PDF final berstempel QR+TTD, Hash SHA-256, dan Jejak Audit</em></p>
</div>

### Panel Administrator Kampus

<div align="center">
  <img src="docs/screenshots/dashboard-admin.png" alt="Dashboard Administrator" width="820"/>
  <p><em>Dashboard Administrator — Statistik dokumen kampus, antrean review berkas, dan manajemen arsip</em></p>

  <img src="docs/screenshots/admin-civitas.png" alt="Master Data Civitas Kampus" width="820"/>
  <p><em>Master Data Civitas — Pengelolaan biodata Dosen, Mahasiswa, dan Tenaga Kependidikan PNJ</em></p>

  <img src="docs/screenshots/admin-departments.png" alt="Master Jurusan dan Program Studi" width="820"/>
  <p><em>Master Jurusan & Program Studi — Relasi hierarki Jurusan TIK dan 4 Program Studi D4</em></p>

  <img src="docs/screenshots/document-templates.png" alt="Bank Template Dokumen Surat" width="820"/>
  <p><em>Bank Template Dokumen — Repositori templat surat resmi berformat .docx</em></p>
</div>

---

## 🛠️ Teknologi

### Tech Stack

#### Frontend
```text
Markup & Styling : HTML5, Bootstrap 5 + Bootstrap Icons (CDN), Custom CSS (assets/css/style.css)
Scripting        : Vanilla JavaScript (ES6+), HTML5 Canvas HiDPI (Signature Pad)
PDF Preview      : PDF.js lokal (assets/js/pdf.min.js & pdf.worker.min.js)
Integrity Check  : WebCrypto API (crypto.subtle SHA-256) + Pure-JS FIPS 180-4 Fallback
```

#### Backend
```text
Runtime          : Native PHP 8.1+ / 8.4 (Arsitektur MVC murni tanpa framework eksternal)
Database         : PostgreSQL 14+ / 18.x melalui PDO (pgsql), non-superuser role `sigma_app`
DB Logic         : PL/pgSQL Triggers, Stored Functions (fn_*), Stored Procedures (sp_*)
PDF & QR Engine  : setasign/fpdi + setasign/fpdf + drainerlight/php-pdf-decompressor + chillerlan/php-qrcode
Identifiers      : ramsey/uuid (UUID v4 CHAR(36))
```

#### Server & Tools Lokal
```text
Web Server       : Laragon Apache 2.4 (mod_rewrite + VirtualHost) / PHP Built-in CLI Server (`composer serve`)
Dependency Mgmt  : Composer (composer.json + composer.lock)
Public Tunneling : Cloudflare Tunnel (`cloudflared --protocol http2`) untuk demo & uji scan QR dari HP
```

### Alasan Pemilihan Teknologi

| Teknologi | Alasan Pemilihan |
|-----------|------------------|
| **Native PHP 8.x MVC** | Memenuhi kerangka arsitektur perkuliahan Pemrograman Web Lanjut tanpa overhead framework besar, transparan, dan mudah diaudit per lapisan. |
| **PostgreSQL + PL/pgSQL** | Mendukung integritas referensial ketat, `CHECK` constraint, penguncian baris `FOR NO KEY UPDATE` (anti-deadlock), serta fungsi/prosedur atomik di sisi basis data. |
| **PDO Prepared Statements** | Mencegah *SQL Injection* secara konsisten di seluruh lapisan Model. |
| **FPDI + FPDF + PDF Decompressor** | Menempelkan tanda tangan dan QR Code langsung ke file PDF asli di server PHP, termasuk mendukung berkas PDF 1.5+ terkompresi (*XRef stream / ObjStm*). |
| **PDF.js + Vanilla JS** | Merender pratinjau dokumen multi-halaman secara interaktif di browser untuk penataan slot *drag-and-drop* berbasis persentase. |
| **WebCrypto SHA-256 (Client-Side)** | Memungkinkan verifikator publik mengecek keutuhan berkas PDF secara instan di perangkatnya sendiri tanpa membebani bandwidth upload server. |

### Dependencies Utama (`composer.json`)

```json
{
  "require": {
    "ramsey/uuid": "^4.9",
    "setasign/fpdi": "^2.6",
    "setasign/fpdf": "^1.9",
    "chillerlan/php-qrcode": "^5.0",
    "drainerlight/php-pdf-decompressor": "^0.1.0"
  }
}
```

---

## 🏗️ Arsitektur Sistem

### System Architecture

```text
┌─────────────────────────────  CLIENT (Browser / HP)  ─────────────────────────────┐
│  Landing & Guide · Login/Register (CAPTCHA) · Verifikasi Publik (/verify + SHA256)│
│  ┌──────────────────────────────┐     ┌────────────────────────────────────────┐  │
│  │  PENGAJU & PENANDATANGAN     │     │  ADMINISTRATOR                         │  │
│  │  Dashboard · Ajukan Dokumen  │     │  Dashboard · Antrean Review & Cancel   │  │
│  │  Atur Slot Visual (PDF.js)   │     │  Master Data Civitas                   │  │
│  │  Visual Signing (Kanvas/PNG) │     │  Master Jurusan & Program Studi        │  │
│  │  Template TTD · Template Doc │     │  Kelola Bank Template Surat (.docx)    │  │
│  └──────────────────────────────┘     └────────────────────────────────────────┘  │
└─────────────────────────────────────────┬─────────────────────────────────────────┘
                                          │ HTTP/HTTPS (GET/POST + CSRF Token)
                     ┌────────────────────▼────────────────────┐
                     │     Front Controller (index.php)        │
                     │  UTF-8 Sanitizer · Route Allowlist (10) │
                     │  Session & Active-Civitas Guard · CSRF  │
                     └────────────────────┬────────────────────┘
                                          │
          ┌───────────────────────────────┼───────────────────────────────┐
          ▼                               ▼                               ▼
┌───────────────────┐          ┌─────────────────────┐          ┌───────────────────┐
│   Controllers/    │─────────▶│       Core/         │          │      Views/       │
│  Auth, Documents, │          │  PdfStamper, Csrf,  │          │  Layout + Modul   │
│  Verify, Civitas, │          │  StoragePath,       │          │  (HTML5/BS5/JS)   │
│  Departments, dll │          │  RateLimiter, QR,   │          └───────────────────┘
└─────────┬─────────┘          │  SigImageValidator  │
          │                    └──────────┬──────────┘
          ▼                               ▼
┌───────────────────┐          ┌─────────────────────┐
│     Models/       │          │   Private Storage   │
│  PDO Prepared +   │          │   (storage/ — 403)  │
│  Transactions     │          │  PDF · PNG · DOCX   │
└─────────┬─────────┘          └─────────────────────┘
          │ PDO (pgsql, role `sigma_app`)
┌─────────▼──────────────────────────────────────────┐
│           PostgreSQL (pbl_ti_2025_a_raja)          │
│  11 Tabel + Triggers + fn_* + sp_cancel_signing    │
└────────────────────────────────────────────────────┘
```

### Siklus Status Dokumen (*Sequential Signing*)

```text
  [Upload & Arrange]        [Ajukan]              [Admin Approve]          [Semua Step Selesai]
        draft ──────────▶ pending_review ──────────▶ approved/signing ──────────▶ completed
          ▲                     │                           │                     (PDF Final +
          └─── [Withdraw] ──────┤                           │                      SHA-256 + QR)
                                │ [Admin Reject]            │ [Signer Decline /
                                ▼                           │  Admin Cancel SP]
                            rejected ◀──────────────────────┘
                       (Arsip Batal Permanen)

  * Dokumen Mandiri (`single`): draft ──▶ signing (pengaju sendiri) ──▶ completed (tanpa review Admin)
```

### Database Schema (PostgreSQL — 11 Tabel + 3 Rutin PL/pgSQL)

```text
departments            -> id, name, code, deleted_at, created_at, updated_at
study_programs         -> id, department_id, name, degree(D3|D4|S2), code, deleted_at
civitas                -> id, department_id, study_program_id, identifier(NIM/NIP), name, email,
                          type(mahasiswa|dosen|tendik), position, department, is_active, deleted_at
civitas_study_programs -> civitas_id, study_program_id (relasi M:N dosen multi-prodi)
users                  -> id, civitas_id, name, email, password(bcrypt), role(admin|user), deleted_at
user_signatures        -> id, user_id, label, image_path, is_default, deleted_at
document_templates     -> id, title, description, category, file_path, file_name_original, file_size, uploaded_by
documents              -> id, uploader_id, title, description, file_path, final_file_path, file_name_original,
                          file_size, file_hash, final_file_hash, signature_type(single|sequential),
                          status(draft|pending_review|approved|signing|completed|rejected),
                          current_step, reviewed_by, reviewed_at, rejection_reason, deleted_at
document_signers       -> id, document_id, user_id, step_order, role_title, status(waiting|pending|signed|declined),
                          page_number, x_percent, y_percent, width_percent, height_percent, signed_at, decline_reason
signatures             -> id, document_id, document_signer_id, user_id, verification_token(UUID),
                          signature_format(qr_and_signature|qr_only), signature_method(template|canvas|upload|qr_only),
                          signature_image_path, signer_name_snapshot, signer_identifier_snapshot,
                          signer_type_snapshot, signer_position_snapshot, signer_department_snapshot,
                          signer_email_snapshot, signed_at, ip_address, user_agent
audit_logs             -> id, user_id, document_id, action, details(JSON), ip_address, user_agent, created_at

PL/pgSQL Routines:
- fn_document_status_counts(p_uploader_id)          : Agregasi statistik status dokumen dashboard
- fn_count_active_signing_assignments(p_civitas_id) : Guard larangan hapus civitas dengan tugas TTD aktif
- sp_cancel_signing_document(...)                   : Pembatalan atomik dokumen signing oleh Admin + audit_logs
```

### Folder Structure

```text
MVC_example/
├── index.php                     # Front Controller, route allowlist, session & CSRF guard
├── .htaccess                     # Proteksi Apache (blokir direktori internal, dotfiles, .sql/.md)
├── composer.json / composer.lock # Dependensi resmi Composer & skrip CLI
├── config/
│   ├── database.php              # Koneksi PDO PostgreSQL (role non-superuser sigma_app)
│   └── local.example.php         # Templat konfigurasi URL publik verifikasi QR (salin ke local.php)
├── controllers/                  # 10 Controller aktif SIGMA
│   ├── Auth.php                  # Login, Registrasi 4-pintu, CAPTCHA, Logout
│   ├── Home.php                  # Landing page, panduan, & tab verifikasi publik
│   ├── Documents.php             # Upload, arrange slot, review, sign, decline, cancel, preview, download
│   ├── Verify.php                # Halaman verifikasi publik scan QR & pencarian token UUID
│   ├── UserSignatures.php        # CRUD template tanda tangan pribadi (kanvas & PNG)
│   ├── Signatures.php            # Streaming pratinjau salinan gambar TTD terisolasi
│   ├── DocumentTemplates.php     # Bank template dokumen surat (.docx)
│   ├── Civitas.php               # CRUD Master Data Civitas (Admin)
│   ├── Departments.php           # CRUD Master Jurusan (Admin)
│   └── Prodi.php                 # CRUD Master Program Studi (Admin)
├── models/                       # Lapisan akses basis data PostgreSQL (PDO Prepared + Transaksi)
├── core/                         # Loader, Csrf, HttpError, RateLimiter, StoragePath,
│                                 # PdfStamper, VerificationQrCode, SignatureImageValidator
├── views/                        # Template HTML/PHP per modul + layout/(header, sidebar, footer)
├── database/
│   └── schema.sql                # Skema kanonik PostgreSQL (11 tabel, triggers, fn_*, sp_*, seed civitas)
├── assets/                       # Satu-satunya direktori aset statis publik (css/, js/, img/)
├── storage/                      # Berkas privat (documents/, document_templates/, signatures/) — 403 HTTP
├── docs/
│   └── screenshots/              # Screenshot dokumentasi aplikasi untuk README
└── tools/                        # CLI pemeliharaan: migrate.php, seed.php, make-mvc.php
```

---

## 🔒 Arsitektur Keamanan

SIGMA menerapkan pertahanan berlapis (*defense in depth*) pada lapisan web, berkas, dan basis data:

| Lapisan | Mekanisme yang Diterapkan |
|---------|---------------------------|
| **Autentikasi & Sesi** | Hash password `PASSWORD_BCRYPT`, cookie sesi `HttpOnly` + `SameSite=Lax` + `use_strict_mode`, CAPTCHA *one-time use* (TTL 5 menit), serta `RateLimiter` dua lapis (sesi & IP). |
| **Registrasi Anti-Impersonasi** | 4 lapis validasi: domain email resmi kampus, pencocokan NIM/NIP + email ke Master Civitas, penguncian profil & role dari Master Civitas, serta pencegahan akun ganda. |
| **Proteksi Serangan Web** | CSRF Synchronizer Token 256-bit (`hash_equals`) terpusat di `index.php`, sanitasi rekursif UTF-8 & null-byte (`sigma_sanitize_utf8`), escaping output XSS `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`, serta PDO Prepared Statements di seluruh query. |
| **Isolasi & Validasi Berkas** | Seluruh berkas PDF/PNG/DOCX disimpan di `storage/` privat (diblokir `.htaccess` & guard CLI) dan hanya disajikan lewat controller streaming memakai kanonikalisasi `StoragePath::resolve()`. Validasi mencakup magic bytes, MIME `finfo`, anti PNG decompression bomb (maks 2 MB / 16 MP + cek alpha channel), anti OOXML ZIP-bomb (`.docx`), dan penolakan PDF terenkripsi. |
| **Integritas & Anti-Deadlock** | Transaksi atomik dengan `FOR NO KEY UPDATE` berurutan (`documents` → `document_signers`), *immutable snapshot* biodata penandatangan, *isolated copy* gambar TTD per dokumen, Host Header Injection guard di `VerificationQrCode`, serta verifikasi SHA-256 berkas PDF secara lokal di browser. |
| **Least-Privilege Database** | Runtime web menggunakan role PostgreSQL non-superuser `sigma_app`; kredensial superuser dipisahkan khusus ke CLI `tools/migrate.php`. |

---

## ⚙️ Instalasi & Setup

### Prerequisites

Pastikan lingkungan Anda telah terpasang:
- **PHP** `8.1+` (teruji di PHP `8.4`) dengan ekstensi aktif: `pdo_pgsql`, `gd`, `fileinfo`, `zip`, `mbstring`, `openssl`
- **PostgreSQL** `14+` (atau `18.x`)
- **Composer**
- **Web Server** (Laragon Apache dengan `mod_rewrite` aktif, atau PHP Built-in Server CLI)
- **Git**

### Langkah Instalasi

#### 1. Clone Repository

```bash
git clone https://github.com/RajaaryaDP/Sigma-Digital-Signer.git
cd Sigma-Digital-Signer
```

#### 2. Pasang Dependensi Composer

```bash
composer install
```

#### 3. Konfigurasi Database & URL Verifikasi QR

- Sesuaikan kredensial koneksi PostgreSQL di `config/database.php` (default: `host=localhost`, `port=5432`, `dbname=pbl_ti_2025_a_raja`, `user=sigma_app`).
- *(Opsional untuk demo publik / scan QR dari HP)* Salin `config/local.example.php` menjadi `config/local.php` (di-ignore Git), lalu isi URL publik Anda:

```php
if (!defined('SIGMA_VERIFY_BASE_URL')) {
    define('SIGMA_VERIFY_BASE_URL', 'https://domain-atau-tunnel-anda.trycloudflare.com');
}
```

#### 4. Migrasi Skema & Seeding Data Awal

```bash
# Buat database, role sigma_app, 11 tabel, triggers, fungsi & prosedur PL/pgSQL
composer migrate

# Isi akun uji coba awal (idempoten, aman dijalankan ulang)
composer seed
```

*(Untuk reset total seluruh tabel dari awal: `php tools/migrate.php --fresh` lalu `composer seed`.)*

#### 5. Jalankan Aplikasi

- **Cara 1 — Development Server Cepat (CLI):**
  ```bash
  composer serve
  ```
  Aplikasi berjalan di `http://localhost:5000`.

- **Cara 2 — Laragon Apache Multi-Thread (Disarankan untuk Demo Multi-Perangkat):**
  Buat VirtualHost (mis. `sigma.conf`) dengan `DocumentRoot` mengarah langsung ke folder aplikasi dan `ServerName sigma.test`, reload Apache, lalu bila ingin diakses publik dari HP jalankan Cloudflare Tunnel:
  ```powershell
  cloudflared tunnel --protocol http2 --url http://127.0.0.1:80 --http-host-header=sigma.test
  ```

---

## 🚀 Penggunaan

### Perintah CLI Tersedia

```bash
composer install                 # Pasang pustaka Composer sesuai composer.lock
composer migrate                 # Jalankan migrasi skema PostgreSQL (non-destruktif)
php tools/migrate.php --fresh    # Drop seluruh tabel SIGMA & migrasi ulang bersih
composer seed                    # Isi data civitas & akun uji coba awal (idempoten)
composer serve                   # Jalankan server lokal di http://localhost:5000
composer makeMVC <NamaModul>     # Scaffold kerangka model, controller, & views baru
```

### Akun Uji Coba Default (Password semua: `password`)

| Peran | Email | NIM / NIP | Hak Akses Utama |
|-------|-------|-----------|-----------------|
| **Administrator** | `admin@sigma.local` | `ADM-001` | Review berkas (Approve/Reject/Cancel), CRUD Master Civitas, Jurusan, Prodi, & Template Dokumen |
| **Mahasiswa (Pengaju)** | `mahasiswa@sigma.local` | `220101001` | Unggah PDF, penataan slot visual, pengajuan berjenjang/mandiri, Template TTD |
| **Dosen** | `dosen@sigma.local` | `198001012005011001` | Penandatangan tahap berjenjang & pengajuan dokumen |
| **Ketua Jurusan (Kajur)** | `kajur@sigma.local` | `197503152000032001` | Penandatangan tahap akhir berjenjang & pengajuan dokumen |
| **Tenaga Kependidikan** | `tendik@sigma.local` | `198805202010122002` | Penandatangan administratif & pengajuan dokumen |

*(Civitas lain yang terdaftar di Master Civitas juga dapat mendaftar akun sendiri melalui `/auth/register`.)*

### Panduan Singkat per Peran

#### Untuk Pengaju (Mahasiswa / Dosen / Tendik)
1. Login di `/auth` (lengkapi kode CAPTCHA), lalu buka **Template TTD** (`/user-signatures`) bila ingin menyiapkan tanda tangan *default*.
2. Buka **Ajukan Dokumen** (`/documents/create`), unggah PDF (maks. 10 MB), pilih alur *Tunggal* atau *Berjenjang*, dan susun urutan penandatangan.
3. Atur posisi kotak tanda tangan secara visual di halaman **Atur Slot** (`/documents/{id}/arrange`), lalu klik **Ajukan ke Admin** (atau langsung tanda tangan untuk dokumen mandiri).
4. Pantau progres di **Dashboard** dan unduh **PDF Final Berstempel** setelah berstatus *Selesai (Sah)*.

#### Untuk Penandatangan (Dosen / Kajur / Tendik)
1. Buka menu **Tanda Tangan** (`/documents?view=queue`) untuk melihat dokumen yang sedang berada pada giliran Anda.
2. Klik **Tanda Tangani**, pilih format (`QR + TTD + Nama` atau `Hanya Kode QR`) dan sumber tanda tangan (`Template`, `Kanvas`, atau `Upload PNG`), lalu konfirmasi pengesahan (atau **Tolak Berkas** dengan alasan minimal 10 karakter).

#### Untuk Administrator
1. Buka **Antrean Review** (`/documents?status=pending_review`) untuk meninjau dokumen berjenjang, lalu pilih **Setujui** agar giliran penandatangan tahap 1 aktif, atau **Tolak** dengan alasan.
2. Jika dokumen yang sedang di tahap `signing` perlu dihentikan, gunakan aksi **Batalkan Proses Penandatanganan** di halaman detail dokumen.
3. Kelola **Master Data Civitas** (`/civitas`), **Jurusan & Prodi** (`/departments`), serta **Template Dokumen** (`/document-templates`).

#### Untuk Verifikator Publik (Tanpa Login)
1. Pindai **QR Code** pada PDF final (atau buka `/verify` lalu masukkan token UUID 36-karakter).
2. Periksa profil resmi penandatangan, waktu pengesahan, dan status dokumen.
3. Pada kartu **Uji Keutuhan Berkas PDF**, pilih file PDF yang diterima untuk memastikan hash SHA-256-nya 100% cocok (tidak ada coretan/modifikasi).

---

## 🧭 Dokumentasi Rute Aplikasi

SIGMA adalah aplikasi web Native PHP MVC dengan pola front controller `/{resource}/{id?}/{action?}` (seluruh rute `POST` dilindungi token CSRF terpusat di `index.php`).

### Halaman Publik & Verifikasi

```http
GET    /                                 # Halaman utama (Landing Page)
GET    /guide                            # Panduan penggunaan publik
GET    /verifikasi                       # Tab verifikasi publik pada beranda
GET    /verify                           # Pencarian manual token UUID verifikasi
GET    /verify?token={UUID}              # Hasil verifikasi keabsahan, profil penandatangan, & uji SHA-256 PDF
```

### Autentikasi

```http
GET    /auth                             # Halaman login (alias: /login)
POST   /auth                             # Proses login + validasi CAPTCHA & RateLimiter
GET    /auth/register                    # Halaman registrasi akun civitas (alias: /register)
POST   /auth/register                    # Proses registrasi 4-pintu whitelist civitas
GET    /auth/captcha?scope={login|reg}   # Generate gambar PNG CAPTCHA sekali pakai
GET    /auth/logout                      # Hapus sesi & rotasi token CSRF (alias: /logout)
```

### Dokumen & Penandatanganan Berjenjang

```http
GET    /documents                        # Dashboard dokumen (Admin: semua; User: pengajuan & ?view=queue)
GET    /documents/create                 # Form unggah PDF & susun penandatangan
POST   /documents/store                  # Simpan draft dokumen & hitung file_hash SHA-256
GET    /documents/{id}                   # Detail dokumen, pratinjau PDF, hash SHA-256, & jejak audit
GET    /documents/{id}/arrange           # Editor penataan slot tanda tangan visual (PDF.js)
POST   /documents/{id}/update            # Simpan koordinat slot / ajukan ke review Admin
POST   /documents/{id}/withdraw          # Tarik pengajuan pending_review kembali ke draft (Pengaju)
POST   /documents/{id}/approve           # Setujui dokumen & aktifkan penandatangan tahap 1 (Admin)
POST   /documents/{id}/reject            # Tolak dokumen pada tahap review dengan alasan (Admin)
POST   /documents/{id}/cancel            # Batalkan dokumen signing/approved via sp_cancel_signing_document (Admin)
GET    /documents/{id}/sign              # Halaman penandatanganan visual (sesuai giliran step_order)
POST   /documents/{id}/sign              # Bubuhkan tanda tangan, buat isolated copy, & cetak PDF final saat lengkap
POST   /documents/{id}/decline           # Tolak penandatanganan oleh signer dengan alasan (min. 10 karakter)
POST   /documents/{id}/delete            # Soft delete dokumen draft (Pengaju / Admin)
GET    /documents/{id}/preview           # Streaming PDF aman untuk pratinjau PDF.js
GET    /documents/{id}/download          # Unduh aman berkas PDF asli (?type=original) atau PDF final berstempel
```

### Template Tanda Tangan, Template Dokumen, & Salinan TTD

```http
GET    /user-signatures                  # Daftar template tanda tangan pribadi pengguna
GET    /user-signatures/create           # Form buat template TTD (Kanvas HiDPI / Upload PNG)
POST   /user-signatures/store            # Simpan template TTD baru
POST   /user-signatures/{id}/update      # Perbarui label / status default template TTD
POST   /user-signatures/{id}/delete      # Soft delete template TTD
GET    /user-signatures/{id}/preview     # Streaming gambar PNG template TTD
GET    /signatures/{id}/preview          # Streaming gambar salinan terisolasi TTD pada dokumen
GET    /document-templates               # Daftar bank template surat (.docx)
GET    /document-templates/{id}          # Detail template surat
GET    /document-templates/{id}/download # Unduh berkas template surat (.docx)
GET    /document-templates/create        # Form tambah template surat (Admin)
POST   /document-templates/store         # Unggah & validasi OOXML .docx (Admin)
GET    /document-templates/{id}/edit     # Form edit metadata template surat (Admin)
POST   /document-templates/{id}/update   # Perbarui template surat (Admin)
POST   /document-templates/{id}/delete   # Hapus template surat & berkas fisik (Admin)
```

### Master Data Kampus (Admin Only)

```http
GET    /civitas                          # Daftar Master Data Civitas (pencarian & filter kategori)
GET    /civitas/create                   # Form tambah civitas baru
POST   /civitas/store                    # Simpan civitas & relasi prodi
GET    /civitas/{id}/edit                # Form ubah biodata civitas
POST   /civitas/{id}/update              # Perbarui biodata civitas
POST   /civitas/{id}/delete              # Soft delete civitas (tervalidasi fn_count_active_signing_assignments)
GET    /departments                      # Daftar Master Jurusan & Program Studi
GET    /departments/create               # Form tambah jurusan
POST   /departments/store                # Simpan jurusan baru
GET    /departments/{id}/edit            # Form ubah jurusan
POST   /departments/{id}/update          # Perbarui jurusan
POST   /departments/{id}/delete          # Soft delete jurusan
GET    /prodi/create                     # Form tambah program studi
POST   /prodi/store                      # Simpan program studi baru
GET    /prodi/{id}/edit                  # Form ubah program studi
POST   /prodi/{id}/update                # Perbarui program studi (tervalidasi civitas aktif)
POST   /prodi/{id}/delete                # Soft delete program studi
```

---

## 🧪 Pengujian & Standar Kode

SIGMA menerapkan standar penulisan kode berbasis **PSR-12** (*naming conventions*, indentasi 4 spasi, pemisahan `\DomainException` vs `\Throwable`, PDO Prepared Statements, dan pencegahan 4 klasifikasi galat PHP) dengan 3 lapis verifikasi terstruktur:

### 1. Verifikasi Statis / Sintaks

```powershell
# Periksa sintaks seluruh file PHP aplikasi (bebas Parse Error)
Get-ChildItem -Recurse -Filter "*.php" | Where-Object { $_.FullName -notmatch "\\vendor\\" } | ForEach-Object { php -l $_.FullName }

# Periksa audit keamanan dependensi Composer
composer audit
```

### 2. Cakupan Pengujian Fungsional & Keamanan Manual End-to-End

```text
Autentikasi & Registrasi     : Login CAPTCHA, RateLimiter sesi/IP, registrasi 4-pintu whitelist civitas
Alur Dokumen Tunggal         : Upload PDF -> Arrange slot -> Sign mandiri -> PDF final + QR + SHA-256
Alur Dokumen Berjenjang      : Upload -> Arrange multi-halaman -> Review Admin (Approve/Reject) ->
                               Sign berurutan (step_order guard) -> Advance step -> Completed / Decline / Cancel SP
Template TTD & Dokumen       : Kanvas HiDPI, validasi PNG alpha & anti-bomb, validasi arsip .docx OOXML
Verifikasi Publik & Integritas: Scan QR / token UUID, profil snapshot, uji keutuhan PDF asli vs termodifikasi (SHA-256)
Keamanan Akses               : Blokir 403 file internal/storage, CSRF POST guard, otorisasi lintas-role (admin vs user)
```

---

## 📚 Dokumentasi Terkait

- **[database/schema.sql](database/schema.sql)** — Skema DDL/DML kanonik PostgreSQL SIGMA (11 tabel, triggers, fungsi & prosedur PL/pgSQL).
- **[config/local.example.php](config/local.example.php)** — Templat konfigurasi URL publik verifikasi QR Code.
- **[composer.json](composer.json)** — Daftar dependensi resmi dan skrip CLI Composer (`migrate`, `seed`, `serve`, `makeMVC`).

---

<div align="center">

**SIGMA — Sistem Tanda Tangan Digital Kampus**  
**Dibuat oleh Kelompok 3 (DPR) — TI 3C · D4 Teknik Informatika · Politeknik Negeri Jakarta (2026)**

</div>
