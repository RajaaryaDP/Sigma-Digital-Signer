-- =============================================================================
-- SIGMA — Sistem Tanda Tangan Digital
-- Schema Database  :  PostgreSQL (14+ / 18.x)
-- Versi            :  3.0.0 (Migrasi PostgreSQL Resmi - Task 12 & ADR-10)
-- Tanggal          :  2026-11-09
-- =============================================================================
-- Konvensi:
--   • Primary Key  : CHAR(36) UUID v4, digenerate di layer PHP (Ramsey\Uuid)
--   • Soft Delete  : kolom deleted_at TIMESTAMP NULL (NULL = aktif)
--   • Timestamp    : created_at, updated_at wajib di setiap tabel entitas
--   • Auto-Update  : trigger PL/pgSQL update_timestamp_trigger() pada updated_at
--   • Keamanan SQL : gunakan Prepared Statements di semua query PHP
--   • Tipe Status  : VARCHAR(50) + CHECK Constraint (kompatibel penuh dengan PDO)
-- =============================================================================

-- ============================================================
-- 0. FUNGSI TRIGGER OTOMASI UPDATED_AT (PL/pgSQL)
-- ============================================================
CREATE OR REPLACE FUNCTION update_timestamp_trigger()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- ============================================================
-- 1. DEPARTMENTS (Master Data Jurusan)
-- ============================================================
CREATE TABLE IF NOT EXISTS departments (
    id             CHAR(36)      NOT NULL,
    code           VARCHAR(30)   DEFAULT NULL,
    name           VARCHAR(150)  NOT NULL,
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at     TIMESTAMP     DEFAULT NULL,
    CONSTRAINT pk_departments PRIMARY KEY (id)
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_departments_name_lower
    ON departments (LOWER(name)) WHERE deleted_at IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS uq_departments_code_lower
    ON departments (LOWER(code)) WHERE deleted_at IS NULL AND code IS NOT NULL AND code <> '';
CREATE INDEX IF NOT EXISTS idx_departments_deleted_at ON departments (deleted_at);

DROP TRIGGER IF EXISTS trg_departments_updated_at ON departments;
CREATE TRIGGER trg_departments_updated_at
BEFORE UPDATE ON departments
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 1b. STUDY_PROGRAMS (Master Data Program Studi / Prodi)
--     Setiap Prodi berada di bawah satu Jurusan (department_id).
-- ============================================================
CREATE TABLE IF NOT EXISTS study_programs (
    id             CHAR(36)      NOT NULL,
    department_id  CHAR(36)      NOT NULL,
    code           VARCHAR(30)   DEFAULT NULL,
    degree         VARCHAR(30)   DEFAULT NULL,
    name           VARCHAR(150)  NOT NULL,
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at     TIMESTAMP     DEFAULT NULL,
    CONSTRAINT pk_study_programs PRIMARY KEY (id),
    CONSTRAINT fk_study_programs_department
        FOREIGN KEY (department_id) REFERENCES departments (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_study_programs_dept_name_lower
    ON study_programs (department_id, LOWER(name)) WHERE deleted_at IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS uq_study_programs_code_lower
    ON study_programs (LOWER(code)) WHERE deleted_at IS NULL AND code IS NOT NULL AND code <> '';
CREATE INDEX IF NOT EXISTS idx_study_programs_department ON study_programs (department_id);
CREATE INDEX IF NOT EXISTS idx_study_programs_deleted_at ON study_programs (deleted_at);

DROP TRIGGER IF EXISTS trg_study_programs_updated_at ON study_programs;
CREATE TRIGGER trg_study_programs_updated_at
BEFORE UPDATE ON study_programs
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 1c. CIVITAS (Master Data Biodata Civitas Kampus)
--    Menyimpan profil resmi civitas akademika kampus
--    (Mahasiswa, Dosen, Tenaga Kependidikan).
-- ============================================================
CREATE TABLE IF NOT EXISTS civitas (
    id             CHAR(36)      NOT NULL,
    department_id  CHAR(36)      DEFAULT NULL,
    identifier     VARCHAR(64)   NOT NULL,
    name           VARCHAR(255)  NOT NULL,
    type           VARCHAR(50)   NOT NULL DEFAULT 'mahasiswa'
                       CHECK (type IN ('dosen', 'mahasiswa', 'tendik')),
    department     VARCHAR(150)  NOT NULL,
    position       VARCHAR(150)  NOT NULL,
    email          VARCHAR(255)  NOT NULL,
    phone          VARCHAR(32)   DEFAULT NULL,
    avatar_path    VARCHAR(500)  DEFAULT NULL,
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at     TIMESTAMP     DEFAULT NULL,
    CONSTRAINT pk_civitas PRIMARY KEY (id),
    CONSTRAINT fk_civitas_department
        FOREIGN KEY (department_id) REFERENCES departments (id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

ALTER TABLE civitas ADD COLUMN IF NOT EXISTS department_id CHAR(36) DEFAULT NULL;
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'fk_civitas_department'
    ) THEN
        ALTER TABLE civitas
            ADD CONSTRAINT fk_civitas_department
            FOREIGN KEY (department_id) REFERENCES departments (id)
            ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END $$;

CREATE UNIQUE INDEX IF NOT EXISTS uq_civitas_identifier_lower ON civitas (LOWER(identifier)) WHERE deleted_at IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS uq_civitas_email_lower ON civitas (LOWER(email)) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS idx_civitas_type ON civitas (type);
CREATE INDEX IF NOT EXISTS idx_civitas_department ON civitas (department);
CREATE INDEX IF NOT EXISTS idx_civitas_department_id ON civitas (department_id);
CREATE INDEX IF NOT EXISTS idx_civitas_deleted_at ON civitas (deleted_at);

DROP TRIGGER IF EXISTS trg_civitas_updated_at ON civitas;
CREATE TRIGGER trg_civitas_updated_at
BEFORE UPDATE ON civitas
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 1d. CIVITAS_STUDY_PROGRAMS (Pivot Civitas/Dosen <-> Prodi)
--     Mendukung satu dosen mengajar di lebih dari 1 prodi.
-- ============================================================
CREATE TABLE IF NOT EXISTS civitas_study_programs (
    id                CHAR(36)   NOT NULL,
    civitas_id        CHAR(36)   NOT NULL,
    study_program_id  CHAR(36)   NOT NULL,
    created_at        TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_civitas_study_programs PRIMARY KEY (id),
    CONSTRAINT fk_csp_civitas
        FOREIGN KEY (civitas_id) REFERENCES civitas (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_csp_study_program
        FOREIGN KEY (study_program_id) REFERENCES study_programs (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_civitas_study_program
    ON civitas_study_programs (civitas_id, study_program_id);
CREATE INDEX IF NOT EXISTS idx_csp_civitas ON civitas_study_programs (civitas_id);
CREATE INDEX IF NOT EXISTS idx_csp_study_program ON civitas_study_programs (study_program_id);


-- ============================================================
-- 2. USERS
--    Akun login pengguna sistem (Admin & User/Pengaju/Penandatangan).
--    Terhubung ke tabel civitas melalui civitas_id.
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id             CHAR(36)      NOT NULL,
    civitas_id     CHAR(36)      DEFAULT NULL,
    name           VARCHAR(255)  NOT NULL,
    email          VARCHAR(255)  NOT NULL,
    password       VARCHAR(255)  NOT NULL,
    role           VARCHAR(50)   NOT NULL DEFAULT 'user'
                       CHECK (role IN ('admin', 'user')),
    avatar_path    VARCHAR(500)  DEFAULT NULL,
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at     TIMESTAMP     DEFAULT NULL,
    CONSTRAINT pk_users PRIMARY KEY (id),
    CONSTRAINT fk_users_civitas
        FOREIGN KEY (civitas_id) REFERENCES civitas (id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_users_email_lower ON users (LOWER(email)) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS idx_users_role ON users (role);
CREATE INDEX IF NOT EXISTS idx_users_civitas_id ON users (civitas_id);
CREATE INDEX IF NOT EXISTS idx_users_deleted_at ON users (deleted_at);

DROP TRIGGER IF EXISTS trg_users_updated_at ON users;
CREATE TRIGGER trg_users_updated_at
BEFORE UPDATE ON users
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 3. DOCUMENTS
--    Metadata dokumen PDF yang diunggah pengaju.
-- ============================================================
CREATE TABLE IF NOT EXISTS documents (
    id                   CHAR(36)      NOT NULL,
    uploader_id          CHAR(36)      NOT NULL,
    title                VARCHAR(500)  NOT NULL,
    description          TEXT          DEFAULT NULL,
    file_path            VARCHAR(500)  NOT NULL,
    file_name_original   VARCHAR(255)  NOT NULL,
    file_size            BIGINT        NOT NULL CHECK (file_size >= 0),
    file_hash            CHAR(64)      NOT NULL,
    signature_type       VARCHAR(50)   NOT NULL DEFAULT 'sequential'
                             CHECK (signature_type IN ('single', 'sequential')),
    current_step         INTEGER       NOT NULL DEFAULT 1 CHECK (current_step >= 0),
    status               VARCHAR(50)   NOT NULL DEFAULT 'draft'
                             CHECK (status IN ('draft', 'pending_review', 'approved', 'rejected', 'signing', 'completed')),
    rejection_reason     TEXT          DEFAULT NULL,
    final_file_path      VARCHAR(500)  DEFAULT NULL,
    final_file_hash      CHAR(64)      DEFAULT NULL,
    reviewed_by          CHAR(36)      DEFAULT NULL,
    reviewed_at          TIMESTAMP     DEFAULT NULL,
    completed_at         TIMESTAMP     DEFAULT NULL,
    created_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at           TIMESTAMP     DEFAULT NULL,
    CONSTRAINT pk_documents PRIMARY KEY (id),
    CONSTRAINT fk_documents_uploader
        FOREIGN KEY (uploader_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_documents_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_documents_uploader ON documents (uploader_id);
CREATE INDEX IF NOT EXISTS idx_documents_status ON documents (status);
CREATE INDEX IF NOT EXISTS idx_documents_sig_type ON documents (signature_type);
CREATE INDEX IF NOT EXISTS idx_documents_reviewed_by ON documents (reviewed_by);
CREATE INDEX IF NOT EXISTS idx_documents_deleted_at ON documents (deleted_at);

DROP TRIGGER IF EXISTS trg_documents_updated_at ON documents;
CREATE TRIGGER trg_documents_updated_at
BEFORE UPDATE ON documents
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 4. DOCUMENT_SIGNERS
--    Tabel pivot antrean jenjang dan slot tanda tangan per-dokumen.
-- ============================================================
CREATE TABLE IF NOT EXISTS document_signers (
    id             CHAR(36)      NOT NULL,
    document_id    CHAR(36)      NOT NULL,
    user_id        CHAR(36)      NOT NULL,
    invited_by     CHAR(36)      DEFAULT NULL,
    step_order     INTEGER       NOT NULL DEFAULT 1 CHECK (step_order >= 0),
    role_title     VARCHAR(150)  DEFAULT NULL,
    status         VARCHAR(50)   NOT NULL DEFAULT 'waiting'
                       CHECK (status IN ('waiting', 'pending', 'signed', 'declined')),
    decline_reason TEXT          DEFAULT NULL,
    page_number    INTEGER       NOT NULL DEFAULT 1 CHECK (page_number >= 1),
    x_percent      DECIMAL(6,3)  NOT NULL DEFAULT 0.000,
    y_percent      DECIMAL(6,3)  NOT NULL DEFAULT 0.000,
    width_percent  DECIMAL(6,3)  NOT NULL DEFAULT 20.000,
    height_percent DECIMAL(6,3)  NOT NULL DEFAULT 10.000,
    read_at        TIMESTAMP     DEFAULT NULL,
    signed_at      TIMESTAMP     DEFAULT NULL,
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at     TIMESTAMP     DEFAULT NULL,
    CONSTRAINT pk_document_signers PRIMARY KEY (id),
    CONSTRAINT fk_doc_signers_document
        FOREIGN KEY (document_id) REFERENCES documents (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_doc_signers_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_doc_signers_inviter
        FOREIGN KEY (invited_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_doc_signer ON document_signers (document_id, user_id) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS idx_doc_signers_document ON document_signers (document_id);
CREATE INDEX IF NOT EXISTS idx_doc_signers_user ON document_signers (user_id);
CREATE INDEX IF NOT EXISTS idx_doc_signers_status ON document_signers (status);
CREATE INDEX IF NOT EXISTS idx_doc_signers_step ON document_signers (document_id, step_order);
CREATE INDEX IF NOT EXISTS idx_doc_signers_deleted_at ON document_signers (deleted_at);

DROP TRIGGER IF EXISTS trg_document_signers_updated_at ON document_signers;
CREATE TRIGGER trg_document_signers_updated_at
BEFORE UPDATE ON document_signers
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 5. SIGNATURES
--    Tanda tangan visual yang sudah dikonfirmasi dan ditempatkan
--    di halaman PDF beserta QR Code verifikasi biodata (ADR-03 & ADR-10).
-- ============================================================
CREATE TABLE IF NOT EXISTS signatures (
    id                         CHAR(36)      NOT NULL,
    document_id                CHAR(36)      NOT NULL,
    signer_id                  CHAR(36)      NOT NULL,
    civitas_id                 CHAR(36)      DEFAULT NULL,
    document_signer_id         CHAR(36)      NOT NULL,
    signature_format           VARCHAR(50)   NOT NULL DEFAULT 'qr_and_signature'
                                   CHECK (signature_format IN ('qr_and_signature', 'qr_only')),
    signature_image_path       VARCHAR(500)  DEFAULT NULL,
    verification_token         VARCHAR(128)  NOT NULL,
    qr_code_path               VARCHAR(500)  DEFAULT NULL,
    page_number                INTEGER       NOT NULL CHECK (page_number >= 1),
    x_percent                  DECIMAL(6,3)  NOT NULL,
    y_percent                  DECIMAL(6,3)  NOT NULL,
    width_percent              DECIMAL(6,3)  NOT NULL,
    height_percent             DECIMAL(6,3)  NOT NULL,
    signer_name_snapshot       VARCHAR(255)  NOT NULL,
    signer_identifier_snapshot VARCHAR(64)   DEFAULT NULL,
    signer_type_snapshot       VARCHAR(50)   DEFAULT NULL,
    signer_department_snapshot VARCHAR(150)  DEFAULT NULL,
    signer_position_snapshot   VARCHAR(150)  DEFAULT NULL,
    signer_email_snapshot      VARCHAR(255)  NOT NULL,
    signed_at                  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip_address                 VARCHAR(45)   DEFAULT NULL,
    created_at                 TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                 TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at                 TIMESTAMP     DEFAULT NULL,
    CONSTRAINT pk_signatures PRIMARY KEY (id),
    CONSTRAINT uq_signatures_token UNIQUE (verification_token),
    CONSTRAINT fk_signatures_document
        FOREIGN KEY (document_id) REFERENCES documents (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_signatures_signer
        FOREIGN KEY (signer_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_signatures_civitas
        FOREIGN KEY (civitas_id) REFERENCES civitas (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_signatures_doc_signer
        FOREIGN KEY (document_signer_id) REFERENCES document_signers (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_signatures_doc_signer ON signatures (document_id, signer_id) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS idx_signatures_document ON signatures (document_id);
CREATE INDEX IF NOT EXISTS idx_signatures_signer ON signatures (signer_id);
CREATE INDEX IF NOT EXISTS idx_signatures_civitas ON signatures (civitas_id);
CREATE INDEX IF NOT EXISTS idx_signatures_doc_signer_id ON signatures (document_signer_id);
CREATE INDEX IF NOT EXISTS idx_signatures_deleted_at ON signatures (deleted_at);

DROP TRIGGER IF EXISTS trg_signatures_updated_at ON signatures;
CREATE TRIGGER trg_signatures_updated_at
BEFORE UPDATE ON signatures
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 6. USER_SIGNATURES (Template Tanda Tangan Pribadi)
--    Menyimpan template tanda tangan milik user.
--    is_default bertipe SMALLINT (0 atau 1) agar kompatibel penuh
--    dengan kueri integer pada UserSignaturesModel.
-- ============================================================
CREATE TABLE IF NOT EXISTS user_signatures (
    id           CHAR(36)     NOT NULL,
    user_id      CHAR(36)     NOT NULL,
    label        VARCHAR(100) DEFAULT NULL,
    image_path   VARCHAR(500) NOT NULL,
    is_default   SMALLINT     NOT NULL DEFAULT 0 CHECK (is_default IN (0, 1)),
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at   TIMESTAMP    DEFAULT NULL,
    CONSTRAINT pk_user_signatures PRIMARY KEY (id),
    CONSTRAINT fk_user_signatures_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_user_signatures_user ON user_signatures (user_id);
CREATE INDEX IF NOT EXISTS idx_user_signatures_deleted_at ON user_signatures (deleted_at);

DROP TRIGGER IF EXISTS trg_user_signatures_updated_at ON user_signatures;
CREATE TRIGGER trg_user_signatures_updated_at
BEFORE UPDATE ON user_signatures
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 7. AUDIT_LOGS
--    Jejak audit dan riwayat seluruh aktivitas penting di sistem
--    (append-only).
-- ============================================================
CREATE TABLE IF NOT EXISTS audit_logs (
    id           CHAR(36)     NOT NULL,
    user_id      CHAR(36)     DEFAULT NULL,
    document_id  CHAR(36)     DEFAULT NULL,
    action       VARCHAR(100) NOT NULL,
    details      JSONB        DEFAULT NULL,
    ip_address   VARCHAR(45)  DEFAULT NULL,
    user_agent   TEXT         DEFAULT NULL,
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_audit_logs PRIMARY KEY (id),
    CONSTRAINT fk_audit_logs_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_audit_logs_document
        FOREIGN KEY (document_id) REFERENCES documents (id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_audit_logs_user ON audit_logs (user_id);
CREATE INDEX IF NOT EXISTS idx_audit_logs_document ON audit_logs (document_id);
CREATE INDEX IF NOT EXISTS idx_audit_logs_action ON audit_logs (action);
CREATE INDEX IF NOT EXISTS idx_audit_logs_created_at ON audit_logs (created_at);


-- ============================================================
-- 8. DOCUMENT_TEMPLATES (Template Dokumen Resmi Kampus)
--    Menyimpan berkas contoh dokumen Word (.docx) yang dikelola
--    Admin dan dapat diunduh seluruh pengguna terautentikasi.
--    Kebijakan penghapusan: Hard Delete (tanpa deleted_at).
-- ============================================================
CREATE TABLE IF NOT EXISTS document_templates (
    id                 CHAR(36)      NOT NULL,
    name               VARCHAR(200)  NOT NULL,
    category           VARCHAR(50)   NOT NULL DEFAULT 'lainnya'
                           CONSTRAINT chk_document_templates_category
                           CHECK (category IN ('surat', 'akademik', 'lainnya')),
    description        TEXT          DEFAULT NULL,
    file_name_original VARCHAR(255)  NOT NULL,
    file_path          VARCHAR(500)  NOT NULL,
    file_size          BIGINT        NOT NULL CHECK (file_size >= 0),
    created_by         CHAR(36)      DEFAULT NULL,
    updated_by         CHAR(36)      DEFAULT NULL,
    created_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_document_templates PRIMARY KEY (id),
    CONSTRAINT fk_document_templates_created_by
        FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_document_templates_updated_by
        FOREIGN KEY (updated_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- Migrasi idempoten kolom category untuk tabel document_templates yang sudah ada
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = 'public'
          AND table_name = 'document_templates'
          AND column_name = 'category'
    ) THEN
        ALTER TABLE document_templates
            ADD COLUMN category VARCHAR(50) NOT NULL DEFAULT 'lainnya';

        -- Klasifikasi awal satu kali bagi template eksisting sebelum fitur kategori tersedia
        -- (setelah migrasi, Admin bebas mengubah kategori masing-masing melalui form Ubah)
        UPDATE document_templates
        SET category = CASE
            WHEN LOWER(COALESCE(name, '') || ' ' || COALESCE(description, '')) ~ '(skripsi|tugas akhir|\mta\M|\mkrs\M|akademik|magang|\mpkl\M|seminar|wisuda|yudisium|transkrip|nilai)'
                THEN 'akademik'
            WHEN LOWER(COALESCE(name, '') || ' ' || COALESCE(description, '')) ~ '(surat|izin|permohonan|pengantar|keterangan|rekomendasi|edaran|undangan)'
                THEN 'surat'
            ELSE 'lainnya'
        END;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'chk_document_templates_category'
    ) THEN
        ALTER TABLE document_templates
            ADD CONSTRAINT chk_document_templates_category
            CHECK (category IN ('surat', 'akademik', 'lainnya'));
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_document_templates_name_lower ON document_templates (LOWER(name));
CREATE INDEX IF NOT EXISTS idx_document_templates_category ON document_templates (category);
CREATE INDEX IF NOT EXISTS idx_document_templates_updated_at ON document_templates (updated_at);

DROP TRIGGER IF EXISTS trg_document_templates_updated_at ON document_templates;
CREATE TRIGGER trg_document_templates_updated_at
BEFORE UPDATE ON document_templates
FOR EACH ROW EXECUTE FUNCTION update_timestamp_trigger();


-- ============================================================
-- 9. STORED FUNCTIONS & STORED PROCEDURES (LOGIKA BISNIS DB — ADR-11)
--    Seluruh rutin berjalan dengan hak akses pemanggil (SECURITY INVOKER /
--    default) milik role aplikasi non-superuser `sigma_app` (VULN-05).
-- ============================================================

-- 9a. Stored Function (Skalar): fn_count_active_signing_assignments
--     Menghitung jumlah dokumen aktif (pending_review / approved / signing)
--     di mana akun users tertaut pada civitas ini masih memegang tugas
--     penandatanganan berstatus 'pending' atau 'waiting' (Guard BUG-30).
--     Dokumen berstatus 'draft' sengaja tidak dihitung karena belum diajukan.
CREATE OR REPLACE FUNCTION fn_count_active_signing_assignments(
    p_civitas_id CHAR(36)
)
RETURNS INTEGER
LANGUAGE plpgsql
STABLE
AS $$
DECLARE
    v_count INTEGER := 0;
BEGIN
    IF p_civitas_id IS NULL OR BTRIM(p_civitas_id) = '' THEN
        RETURN 0;
    END IF;

    SELECT COUNT(*)::INTEGER
    INTO v_count
    FROM documents d
    WHERE d.deleted_at IS NULL
      AND d.status IN ('pending_review', 'approved', 'signing')
      AND EXISTS (
          SELECT 1
          FROM document_signers ds
          INNER JOIN users u
              ON u.id = ds.user_id
             AND u.deleted_at IS NULL
          WHERE ds.document_id = d.id
            AND ds.deleted_at IS NULL
            AND ds.status IN ('pending', 'waiting')
            AND u.civitas_id = p_civitas_id
      );

    RETURN COALESCE(v_count, 0);
END;
$$;

-- 9b. Stored Function (Table-Valued): fn_document_status_counts
--     Mengembalikan ringkasan jumlah dokumen aktif per status untuk
--     Stat Card & Badge Tab Dashboard Admin (p_uploader_id = NULL) maupun
--     Dashboard Pengguna (p_uploader_id = UUID user).
CREATE OR REPLACE FUNCTION fn_document_status_counts(
    p_uploader_id CHAR(36) DEFAULT NULL33333333333333333333333333333333333333333333333333333333
)
RETURNS TABLE (
    status VARCHAR(50),
    total  BIGINT
)
LANGUAGE plpgsql
STABLE
AS $$
BEGIN
    IF p_uploader_id IS NULL OR BTRIM(p_uploader_id) = '' THEN
        RETURN QUERY
        SELECT d.status, COUNT(*)::BIGINT AS total
        FROM documents d
        WHERE d.deleted_at IS NULL
        GROUP BY d.status;
    ELSE
        RETURN QUERY
        SELECT d.status, COUNT(*)::BIGINT AS total
        FROM documents d
        WHERE d.uploader_id = p_uploader_id
          AND d.deleted_at IS NULL
        GROUP BY d.status;
    END IF;
END;
$$;

-- 9c. Stored Procedure (Mutasi Atomik): sp_cancel_signing_document
--     Membatalkan dokumen yang sedang berada pada tahap penandatanganan
--     ('approved' / 'signing') oleh Administrator secara atomik:
--       1. Memvalidasi parameter & keaktifan akun Administrator.
--       2. Mengunci baris `documents` (FOR NO KEY UPDATE, anti-deadlock SE-01).
--       3. Mengubah status menjadi 'rejected' tanpa menimpa reviewed_by/reviewed_at
--          maupun memalsukan document_signers.status (BUG-30).
--       4. Mencatat jejak audit 'document.cancel' ke `audit_logs` dalam transaksi yang sama.
CREATE OR REPLACE PROCEDURE sp_cancel_signing_document(
    p_document_id         CHAR(36),
    p_admin_id            CHAR(36),
    p_reason              TEXT,
    p_audit_id            CHAR(36),
    p_ip_address          VARCHAR(45) DEFAULT NULL,
    p_user_agent          TEXT DEFAULT NULL,
    INOUT p_prev_status   VARCHAR(50) DEFAULT NULL,
    INOUT p_current_step  INTEGER DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_reason      TEXT;
    v_doc_title   VARCHAR(500);
    v_prev_status VARCHAR(50);
    v_cur_step    INTEGER;
    v_is_admin    BOOLEAN := FALSE;
BEGIN
    v_reason := LEFT(BTRIM(COALESCE(p_reason, '')), 2000);

    IF p_document_id IS NULL OR BTRIM(p_document_id) = ''
       OR p_admin_id IS NULL OR BTRIM(p_admin_id) = ''
       OR p_audit_id IS NULL OR BTRIM(p_audit_id) = '' THEN
        RAISE EXCEPTION USING
            ERRCODE = 'P0001',
            MESSAGE = 'Parameter pembatalan dokumen tidak valid.';
    END IF;

    IF CHAR_LENGTH(v_reason) < 10 THEN
        RAISE EXCEPTION USING
            ERRCODE = 'P0001',
            MESSAGE = 'Alasan pembatalan proses penandatanganan wajib diisi minimal 10 karakter.';
    END IF;

    SELECT EXISTS (
        SELECT 1
        FROM users u
        WHERE u.id = p_admin_id
          AND u.role = 'admin'
          AND u.deleted_at IS NULL
    ) INTO v_is_admin;

    IF NOT v_is_admin THEN
        RAISE EXCEPTION USING
            ERRCODE = 'P0001',
            MESSAGE = 'Hanya Administrator aktif yang berwenang membatalkan proses penandatanganan.';
    END IF;

    -- Kunci baris dokumen lebih dulu (urutan kunci identik signDocument & declineDocument)
    SELECT d.title, d.status, d.current_step
    INTO v_doc_title, v_prev_status, v_cur_step
    FROM documents d
    WHERE d.id = p_document_id
      AND d.status IN ('approved', 'signing')
      AND d.deleted_at IS NULL
    FOR NO KEY UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION USING
            ERRCODE = 'P0001',
            MESSAGE = 'Dokumen tidak ditemukan atau sudah tidak berada pada tahap penandatanganan.';
    END IF;

    UPDATE documents
    SET status = 'rejected',
        rejection_reason = v_reason,
        updated_at = NOW()
    WHERE id = p_document_id
      AND status IN ('approved', 'signing')
      AND deleted_at IS NULL;

    INSERT INTO audit_logs (
        id, user_id, document_id, action, details, ip_address, user_agent, created_at
    ) VALUES (
        p_audit_id,
        p_admin_id,
        p_document_id,
        'document.cancel',
        jsonb_build_object(
            'document_id', BTRIM(p_document_id),
            'title',       v_doc_title,
            'admin_id',    BTRIM(p_admin_id),
            'reason',      v_reason,
            'status_from', v_prev_status,
            'status_to',   'rejected',
            'at_step',     COALESCE(v_cur_step, 1)
        ),
        NULLIF(LEFT(BTRIM(COALESCE(p_ip_address, '')), 45), ''),
        NULLIF(BTRIM(COALESCE(p_user_agent, '')), ''),
        NOW()
    );

    p_prev_status  := v_prev_status;
    p_current_step := COALESCE(v_cur_step, 1);
END;
$$;

-- ============================================================
-- 10. DML SEED DATA CIVITAS ASLI JURUSAN TIK PNJ
--     1 Jurusan TIK, 4 Prodi (TI/TMD/TMJ/RKS), 38 Dosen (+ relasi Prodi
--     & akun users role='user'), dan 6 Administrator (role='admin',
--     civitas_id=NULL tanpa NIP). Password default seluruh akun: password.
--     Idempoten — aman dijalankan berulang via composer migrate / pgAdmin.
-- ============================================================

-- 1. Pastikan Master Jurusan TIK & 4 Program Studi tersedia
INSERT INTO departments (id, code, name)
SELECT gen_random_uuid()::text, 'TIK', 'Teknik Informatika dan Komputer'
WHERE NOT EXISTS (
    SELECT 1 FROM departments
    WHERE deleted_at IS NULL
      AND (LOWER(code) = 'tik' OR LOWER(name) = LOWER('Teknik Informatika dan Komputer'))
);

INSERT INTO study_programs (id, department_id, code, degree, name)
SELECT gen_random_uuid()::text, d.id, 'TI', 'D4', 'Teknik Informatika'
FROM departments d
WHERE d.deleted_at IS NULL AND LOWER(d.code) = 'tik'
  AND NOT EXISTS (
      SELECT 1 FROM study_programs sp
      WHERE sp.deleted_at IS NULL
        AND (LOWER(sp.code) = LOWER('TI') OR (sp.department_id = d.id AND LOWER(sp.name) = LOWER('Teknik Informatika')))
  );
INSERT INTO study_programs (id, department_id, code, degree, name)
SELECT gen_random_uuid()::text, d.id, 'TMD', 'D4', 'Teknik Multimedia dan Digital'
FROM departments d
WHERE d.deleted_at IS NULL AND LOWER(d.code) = 'tik'
  AND NOT EXISTS (
      SELECT 1 FROM study_programs sp
      WHERE sp.deleted_at IS NULL
        AND (LOWER(sp.code) = LOWER('TMD') OR (sp.department_id = d.id AND LOWER(sp.name) = LOWER('Teknik Multimedia dan Digital')))
  );
INSERT INTO study_programs (id, department_id, code, degree, name)
SELECT gen_random_uuid()::text, d.id, 'TMJ', 'D4', 'Teknik Multimedia dan Jaringan'
FROM departments d
WHERE d.deleted_at IS NULL AND LOWER(d.code) = 'tik'
  AND NOT EXISTS (
      SELECT 1 FROM study_programs sp
      WHERE sp.deleted_at IS NULL
        AND (LOWER(sp.code) = LOWER('TMJ') OR (sp.department_id = d.id AND LOWER(sp.name) = LOWER('Teknik Multimedia dan Jaringan')))
  );
INSERT INTO study_programs (id, department_id, code, degree, name)
SELECT gen_random_uuid()::text, d.id, 'RKS', 'D4', 'Rekayasa Keamanan Siber'
FROM departments d
WHERE d.deleted_at IS NULL AND LOWER(d.code) = 'tik'
  AND NOT EXISTS (
      SELECT 1 FROM study_programs sp
      WHERE sp.deleted_at IS NULL
        AND (LOWER(sp.code) = LOWER('RKS') OR (sp.department_id = d.id AND LOWER(sp.name) = LOWER('Rekayasa Keamanan Siber')))
  );

-- 2. Insert 38 Data Dosen Asli TIK ke tabel `civitas`
WITH dosen_seed(identifier, name, position, email) AS (
    VALUES
        ('198410232014041001', 'Dr. Hata Maulana, S.Si., M.T.', 'Kajur dan Dosen', 'hata.maulana@pnj.ac.id'),
        ('198010272023212008', 'Euis Oktavianti, S.Si., M.T.I.', 'Dosen', 'euis.oktavianti@pnj.ac.id'),
        ('198411292020121002', 'Bambang Warsuta, S.Kom., M.T.I.', 'Dosen', 'bambang.warsuta@pnj.ac.id'),
        ('198605222023212032', 'Susana Dwi Yulianti, M.Kom.', 'Dosen', 'susana.dwi.yulianti@pnj.ac.id'),
        ('198701072022032004', 'Mira Rosalina, S.Pd., M.T.', 'Dosen', 'mira.rosalina@pnj.ac.id'),
        ('199408202022031009', 'Iik Muhamad Malik Matin, S.Kom., M.T.', 'Dosen', 'iik.muhamad.malik.matin@pnj.ac.id'),
        ('199201302019032018', 'Rizki Elisa Nalawati, S.T., M.T.', 'Dosen', 'rizki.elisa.nalawati@pnj.ac.id'),
        ('197509152003122003', 'Maria Agustin, S.Kom., M.Kom.', 'Dosen', 'maria.agustin@pnj.ac.id'),
        ('197908032003122003', 'Dr. Anita Hidayati, S.Kom., M.Kom.', 'Dosen', 'anita.hidayati@pnj.ac.id'),
        ('198111162005012004', 'Dr. Dewi Yanti Liliana, S.Kom., M.Kom.', 'Dosen', 'dewi.yanti.liliana@pnj.ac.id'),
        ('197904282005012002', 'Mera Kartika Delimayanti, S.Si., M.T., Ph.D', 'Dosen', 'mera.kartika.delimayanti@pnj.ac.id'),
        ('198502272015042001', 'Risna Sari, S.Kom., M.T.I.', 'Dosen', 'risna.sari@pnj.ac.id'),
        ('198606072019031011', 'Anggi Mardiyono, S.Kom., M.Kom.', 'Dosen', 'anggi.mardiyono@pnj.ac.id'),
        ('198410282019031005', 'Asep Taufik Muharram, S.Kom., M.Kom.', 'Dosen', 'asep.taufik.muharram@pnj.ac.id'),
        ('198807122018032001', 'Iklima Ermis Ismail, S.Kom., M.Kom.', 'Dosen', 'iklima.ermis.ismail@pnj.ac.id'),
        ('198709122022032005', 'Ayres Pradiptyas, S.S.T., M.M.', 'Dosen', 'ayres.pradiptyas@pnj.ac.id'),
        ('199209092025061007', 'Dr. Mauli Denil, M.Hum.', 'Dosen', 'mauli.denil@pnj.ac.id'),
        ('198909092025061002', 'Fajar Septian, M.Kom.', 'Dosen', 'fajar.septian@pnj.ac.id'),
        ('199708172025061006', 'Chairul Fikri, M.Kom', 'Dosen', 'chairul.fikri@pnj.ac.id'),
        ('197910062003122001', 'Dr. Prihatin Oktivasari, S.Si., M.Si', 'Dosen', 'prihatin.oktivasari@pnj.ac.id'),
        ('198112012015041001', 'Defiana Arnaldy, S.Tp., M.Si.', 'Dosen', 'defiana.arnaldy@pnj.ac.id'),
        ('198910112018032002', 'Ayu Rosyida Zain, S.ST., M.T.', 'Dosen', 'ayu.rosyida.zain@pnj.ac.id'),
        ('198703132019031012', 'Dr. Indra Hermawan, S.Kom., M.Kom.', 'Dosen', 'indra.hermawan@pnj.ac.id'),
        ('199109262019031012', 'Asep Kurniawan, S.Pd., M.Kom.', 'Dosen', 'asep.kurniawan@pnj.ac.id'),
        ('198501292010121003', 'Ariawan Andi Suhandana, S.Kom., M.T.I.', 'Dosen', 'ariawan.andi.suhandana@pnj.ac.id'),
        ('198211282024211009', 'Chandra Wirawan, S.Kom, M.Kom.', 'Dosen', 'chandra.wirawan@pnj.ac.id'),
        ('199106202025062002', 'Dwi Ermawati, MT.', 'Dosen', 'dwi.ermawati@pnj.ac.id'),
        ('199206052022032008', 'Ratna Widya Iswara, S.Pd., M.Pd.', 'Dosen', 'ratna.widya.iswara@pnj.ac.id'),
        ('199403102022032016', 'Dinda Kadarwati, M.Pd.', 'Dosen', 'dinda.kadarwati@pnj.ac.id'),
        ('197605302008121002', 'Iwan Sonjaya, S.T., M.T.', 'Dosen', 'iwan.sonjaya@pnj.ac.id'),
        ('199303022019032022', 'Noorlela Marcheta, S.Kom., M.Kom.', 'Dosen', 'noorlela.marcheta@pnj.ac.id'),
        ('199007252020122012', 'Ade Rahma Yuly, S.Kom., M.Ds.', 'Dosen', 'ade.rahma.yuly@pnj.ac.id'),
        ('199110042019032024', 'Malisa Huzaifa, S.Kom., M.T.', 'Dosen', 'malisa.huzaifa@pnj.ac.id'),
        ('197011061998021001', 'Yoyok Sabar Waluyo, S.S., M.Hum.', 'Dosen', 'yoyok.sabar.waluyo@pnj.ac.id'),
        ('198905102022032006', 'Fitria Nugrahani, S.Pd., M.Si.', 'Dosen', 'fitria.nugrahani@pnj.ac.id'),
        ('199302012022032010', 'Sinantya Feranti Anindya, S.T., M.T.', 'Dosen', 'sinantya.feranti.anindya@pnj.ac.id'),
        ('9202017012019840513', 'Fachroni Arbi Murad, S.Kom., M.Kom.', 'Dosen', 'fachroni.arbi.murad@pnj.ac.id'),
        ('199108142025061008', 'Andika Riyadi Jasril, S.Pd., M.Pd.T.', 'Dosen', 'andika.riyadi.jasril@pnj.ac.id')
)
INSERT INTO civitas (id, department_id, identifier, name, type, department, position, email)
SELECT gen_random_uuid()::text, d.id, s.identifier, s.name, 'dosen', d.name, s.position, s.email
FROM dosen_seed s
JOIN departments d ON d.deleted_at IS NULL AND LOWER(d.code) = 'tik'
WHERE NOT EXISTS (
    SELECT 1 FROM civitas c
    WHERE c.deleted_at IS NULL
      AND (LOWER(c.identifier) = LOWER(s.identifier) OR LOWER(c.email) = LOWER(s.email))
);

-- 3. Tautkan 73 Relasi Dosen <-> Program Studi pada `civitas_study_programs`
WITH dosen_prodi_seed(identifier, prodi_code) AS (
    VALUES
        ('198410232014041001', 'TI'),
        ('198410232014041001', 'TMD'),
        ('198410232014041001', 'TMJ'),
        ('198410232014041001', 'RKS'),
        ('198010272023212008', 'TI'),
        ('198411292020121002', 'TI'),
        ('198411292020121002', 'TMD'),
        ('198605222023212032', 'TMJ'),
        ('198605222023212032', 'RKS'),
        ('198701072022032004', 'TMD'),
        ('199408202022031009', 'TMJ'),
        ('199408202022031009', 'RKS'),
        ('199201302019032018', 'TI'),
        ('197509152003122003', 'TI'),
        ('197509152003122003', 'TMJ'),
        ('197908032003122003', 'TI'),
        ('197908032003122003', 'TMJ'),
        ('198111162005012004', 'TI'),
        ('198111162005012004', 'TMJ'),
        ('197904282005012002', 'TI'),
        ('198502272015042001', 'TI'),
        ('198606072019031011', 'TI'),
        ('198606072019031011', 'TMD'),
        ('198606072019031011', 'TMJ'),
        ('198410282019031005', 'TI'),
        ('198807122018032001', 'TI'),
        ('198807122018032001', 'TMD'),
        ('198807122018032001', 'TMJ'),
        ('198709122022032005', 'TI'),
        ('198709122022032005', 'TMD'),
        ('199209092025061007', 'TI'),
        ('199209092025061007', 'TMD'),
        ('198909092025061002', 'TI'),
        ('198909092025061002', 'TMD'),
        ('199708172025061006', 'TI'),
        ('199708172025061006', 'TMJ'),
        ('197910062003122001', 'TMJ'),
        ('197910062003122001', 'RKS'),
        ('198112012015041001', 'TI'),
        ('198112012015041001', 'TMJ'),
        ('198112012015041001', 'RKS'),
        ('198910112018032002', 'TI'),
        ('198910112018032002', 'TMJ'),
        ('198910112018032002', 'RKS'),
        ('198703132019031012', 'TMD'),
        ('198703132019031012', 'TMJ'),
        ('199109262019031012', 'TMJ'),
        ('199109262019031012', 'RKS'),
        ('198501292010121003', 'TI'),
        ('198501292010121003', 'TMJ'),
        ('198501292010121003', 'RKS'),
        ('198211282024211009', 'TMJ'),
        ('199106202025062002', 'TMJ'),
        ('199206052022032008', 'TI'),
        ('199206052022032008', 'TMD'),
        ('199206052022032008', 'TMJ'),
        ('199403102022032016', 'TMD'),
        ('199403102022032016', 'TMJ'),
        ('199403102022032016', 'RKS'),
        ('197605302008121002', 'TI'),
        ('197605302008121002', 'TMD'),
        ('199303022019032022', 'TMD'),
        ('199007252020122012', 'TMD'),
        ('199110042019032024', 'TMD'),
        ('197011061998021001', 'TMD'),
        ('198905102022032006', 'TMD'),
        ('198905102022032006', 'TMJ'),
        ('199302012022032010', 'TMD'),
        ('9202017012019840513', 'TI'),
        ('9202017012019840513', 'TMJ'),
        ('9202017012019840513', 'RKS'),
        ('199108142025061008', 'TMJ'),
        ('199108142025061008', 'RKS')
)
INSERT INTO civitas_study_programs (id, civitas_id, study_program_id)
SELECT gen_random_uuid()::text, c.id, sp.id
FROM dosen_prodi_seed dp
JOIN civitas c ON LOWER(c.identifier) = LOWER(dp.identifier) AND c.deleted_at IS NULL
JOIN study_programs sp ON LOWER(sp.code) = LOWER(dp.prodi_code) AND sp.deleted_at IS NULL
ON CONFLICT (civitas_id, study_program_id) DO NOTHING;

-- 4. Buat Akun Login `users` (role = 'user', password = 'password') untuk 38 Dosen
WITH dosen_user_seed(identifier, name, email) AS (
    VALUES
        ('198410232014041001', 'Dr. Hata Maulana, S.Si., M.T.', 'hata.maulana@pnj.ac.id'),
        ('198010272023212008', 'Euis Oktavianti, S.Si., M.T.I.', 'euis.oktavianti@pnj.ac.id'),
        ('198411292020121002', 'Bambang Warsuta, S.Kom., M.T.I.', 'bambang.warsuta@pnj.ac.id'),
        ('198605222023212032', 'Susana Dwi Yulianti, M.Kom.', 'susana.dwi.yulianti@pnj.ac.id'),
        ('198701072022032004', 'Mira Rosalina, S.Pd., M.T.', 'mira.rosalina@pnj.ac.id'),
        ('199408202022031009', 'Iik Muhamad Malik Matin, S.Kom., M.T.', 'iik.muhamad.malik.matin@pnj.ac.id'),
        ('199201302019032018', 'Rizki Elisa Nalawati, S.T., M.T.', 'rizki.elisa.nalawati@pnj.ac.id'),
        ('197509152003122003', 'Maria Agustin, S.Kom., M.Kom.', 'maria.agustin@pnj.ac.id'),
        ('197908032003122003', 'Dr. Anita Hidayati, S.Kom., M.Kom.', 'anita.hidayati@pnj.ac.id'),
        ('198111162005012004', 'Dr. Dewi Yanti Liliana, S.Kom., M.Kom.', 'dewi.yanti.liliana@pnj.ac.id'),
        ('197904282005012002', 'Mera Kartika Delimayanti, S.Si., M.T., Ph.D', 'mera.kartika.delimayanti@pnj.ac.id'),
        ('198502272015042001', 'Risna Sari, S.Kom., M.T.I.', 'risna.sari@pnj.ac.id'),
        ('198606072019031011', 'Anggi Mardiyono, S.Kom., M.Kom.', 'anggi.mardiyono@pnj.ac.id'),
        ('198410282019031005', 'Asep Taufik Muharram, S.Kom., M.Kom.', 'asep.taufik.muharram@pnj.ac.id'),
        ('198807122018032001', 'Iklima Ermis Ismail, S.Kom., M.Kom.', 'iklima.ermis.ismail@pnj.ac.id'),
        ('198709122022032005', 'Ayres Pradiptyas, S.S.T., M.M.', 'ayres.pradiptyas@pnj.ac.id'),
        ('199209092025061007', 'Dr. Mauli Denil, M.Hum.', 'mauli.denil@pnj.ac.id'),
        ('198909092025061002', 'Fajar Septian, M.Kom.', 'fajar.septian@pnj.ac.id'),
        ('199708172025061006', 'Chairul Fikri, M.Kom', 'chairul.fikri@pnj.ac.id'),
        ('197910062003122001', 'Dr. Prihatin Oktivasari, S.Si., M.Si', 'prihatin.oktivasari@pnj.ac.id'),
        ('198112012015041001', 'Defiana Arnaldy, S.Tp., M.Si.', 'defiana.arnaldy@pnj.ac.id'),
        ('198910112018032002', 'Ayu Rosyida Zain, S.ST., M.T.', 'ayu.rosyida.zain@pnj.ac.id'),
        ('198703132019031012', 'Dr. Indra Hermawan, S.Kom., M.Kom.', 'indra.hermawan@pnj.ac.id'),
        ('199109262019031012', 'Asep Kurniawan, S.Pd., M.Kom.', 'asep.kurniawan@pnj.ac.id'),
        ('198501292010121003', 'Ariawan Andi Suhandana, S.Kom., M.T.I.', 'ariawan.andi.suhandana@pnj.ac.id'),
        ('198211282024211009', 'Chandra Wirawan, S.Kom, M.Kom.', 'chandra.wirawan@pnj.ac.id'),
        ('199106202025062002', 'Dwi Ermawati, MT.', 'dwi.ermawati@pnj.ac.id'),
        ('199206052022032008', 'Ratna Widya Iswara, S.Pd., M.Pd.', 'ratna.widya.iswara@pnj.ac.id'),
        ('199403102022032016', 'Dinda Kadarwati, M.Pd.', 'dinda.kadarwati@pnj.ac.id'),
        ('197605302008121002', 'Iwan Sonjaya, S.T., M.T.', 'iwan.sonjaya@pnj.ac.id'),
        ('199303022019032022', 'Noorlela Marcheta, S.Kom., M.Kom.', 'noorlela.marcheta@pnj.ac.id'),
        ('199007252020122012', 'Ade Rahma Yuly, S.Kom., M.Ds.', 'ade.rahma.yuly@pnj.ac.id'),
        ('199110042019032024', 'Malisa Huzaifa, S.Kom., M.T.', 'malisa.huzaifa@pnj.ac.id'),
        ('197011061998021001', 'Yoyok Sabar Waluyo, S.S., M.Hum.', 'yoyok.sabar.waluyo@pnj.ac.id'),
        ('198905102022032006', 'Fitria Nugrahani, S.Pd., M.Si.', 'fitria.nugrahani@pnj.ac.id'),
        ('199302012022032010', 'Sinantya Feranti Anindya, S.T., M.T.', 'sinantya.feranti.anindya@pnj.ac.id'),
        ('9202017012019840513', 'Fachroni Arbi Murad, S.Kom., M.Kom.', 'fachroni.arbi.murad@pnj.ac.id'),
        ('199108142025061008', 'Andika Riyadi Jasril, S.Pd., M.Pd.T.', 'andika.riyadi.jasril@pnj.ac.id')
)
INSERT INTO users (id, civitas_id, name, email, password, role)
SELECT gen_random_uuid()::text, c.id, s.name, s.email, '$2y$12$FBbHiny52k60v9yqx8g4zOR8U/oWp7M6TlIt0xnGawuWPplEFKuYG', 'user'
FROM dosen_user_seed s
JOIN civitas c ON LOWER(c.identifier) = LOWER(s.identifier) AND c.deleted_at IS NULL
WHERE NOT EXISTS (
    SELECT 1 FROM users u
    WHERE u.deleted_at IS NULL AND (LOWER(u.email) = LOWER(s.email) OR u.civitas_id = c.id)
);

-- 5. Buat Akun Login `users` untuk 6 Administrator (role = 'admin', civitas_id = NULL, password = 'password')
WITH admin_seed(name, email) AS (
    VALUES
        ('Rini Maharani A.Md', 'rini.maharani@pnj.ac.id'), -- Admin TI
        ('Nur Sakinah Nasution, S.M.', 'nur.sakinah.nasution@pnj.ac.id'), -- Admin TMJ RKS
        ('Farrasita Dian Nurannisa, S.M.', 'farrasita.dian.nurannisa@pnj.ac.id'), -- Admin TMD
        ('Olivia Emilda Mamahit, S.E.', 'olivia.emilda.mamahit@pnj.ac.id'), -- Admin Jurusan
        ('Putri Dwi Julianti, S.E.', 'putri.dwi.julianti@pnj.ac.id'), -- Admin Jurusan
        ('Jamhari, S.Kom.', 'jamhari@pnj.ac.id') -- Admin Jurusan
)
INSERT INTO users (id, civitas_id, name, email, password, role)
SELECT gen_random_uuid()::text, NULL, a.name, a.email, '$2y$12$FBbHiny52k60v9yqx8g4zOR8U/oWp7M6TlIt0xnGawuWPplEFKuYG', 'admin'
FROM admin_seed a
WHERE NOT EXISTS (
    SELECT 1 FROM users u
    WHERE u.deleted_at IS NULL AND LOWER(u.email) = LOWER(a.email)
);
