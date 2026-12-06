<?php

require_once __DIR__ . '/../config/database.php';

use Ramsey\Uuid\Uuid;

/**
 * SignaturesModel
 * Model untuk mengelola tabel `signatures` — rekam tanda tangan visual resmi
 * yang telah dikonfirmasi beserta token verifikasi QR (Task 7).
 *
 * Transaksi `signDocument()` dan `declineDocument()` menjalankan guard
 * ADR-01 (giliran jenjang) dan pola guard rowCount anti double-submit
 * (mitigasi BUG-13).
 */
class SignaturesModel
{
    private $db;

    public function __construct()
    {
        global $conn;
        $this->db = $conn;
    }

    /**
     * Memvalidasi format UUID agar aman untuk kolom CHAR(36) (BUG-35).
     */
    private function isValidUuid(?string $id): bool
    {
        if (!is_string($id) || $id === '') {
            return false;
        }
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', trim($id));
    }

    // ─────────────────────────────────────────────────────────────
    // SIGNATURES — Query
    // ─────────────────────────────────────────────────────────────

    /**
     * Ambil seluruh tanda tangan aktif untuk sebuah dokumen.
     */
    public function getByDocumentId(string $documentId): array
    {
        if (!$this->isValidUuid($documentId)) {
            return [];
        }
        $stmt = $this->db->prepare(
            "SELECT s.*, u.name AS signer_name, u.email AS signer_email,
                    ds.step_order, ds.role_title
             FROM signatures s
             JOIN users u ON s.signer_id = u.id
             LEFT JOIN document_signers ds ON s.document_signer_id = ds.id AND ds.deleted_at IS NULL
             WHERE s.document_id = ? AND s.deleted_at IS NULL
             ORDER BY COALESCE(ds.step_order, 999) ASC, s.signed_at ASC"
        );
        $stmt->execute([trim($documentId)]);
        return $stmt->fetchAll();
    }

    /**
     * Ambil satu tanda tangan berdasarkan document_id + signer_id.
     * Digunakan sebagai penjaga anti penandatanganan ganda.
     */
    public function getByDocAndSigner(string $documentId, string $signerId): ?array
    {
        if (!$this->isValidUuid($documentId) || !$this->isValidUuid($signerId)) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT * FROM signatures
             WHERE document_id = ? AND signer_id = ? AND deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([trim($documentId), trim($signerId)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Ambil satu tanda tangan berdasarkan UUID (untuk streaming preview).
     * Menyertakan pengaju dokumen untuk pemeriksaan akses.
     */
    public function getById(string $id): ?array
    {
        $id = trim(str_replace("\0", '', mb_scrub($id, 'UTF-8')));
        if (!$this->isValidUuid($id)) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT s.*, d.uploader_id, u.name AS signer_name
             FROM signatures s
             JOIN documents d ON s.document_id = d.id
             JOIN users u ON s.signer_id = u.id
             WHERE s.id = ? AND s.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Ambil data verifikasi lengkap berdasarkan token verifikasi QR (Task 8).
     * Menggabungkan data tanda tangan snapshot, metadata dokumen,
     * profil civitas penandatangan, dan pengaju berkas.
     */
    public function getByVerificationToken(string $token): ?array
    {
        $token = trim(str_replace("\0", '', mb_scrub($token, 'UTF-8')));
        if ($token === '') {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT s.*,
                    d.title AS document_title,
                    d.description AS document_description,
                    d.signature_type AS document_signature_type,
                    d.status AS document_status,
                    d.current_step AS document_current_step,
                    d.file_name_original AS document_file_name,
                    d.file_size AS document_file_size,
                    d.file_hash AS document_file_hash,
                    d.final_file_hash AS document_final_file_hash,
                    d.created_at AS document_created_at,
                    d.completed_at AS document_completed_at,
                    COALESCE(u.name, 'Civitas Kampus') AS uploader_name,
                    ds.step_order,
                    ds.role_title,
                    c.avatar_path AS civitas_avatar_path,
                    c.phone AS civitas_phone
             FROM signatures s
             JOIN documents d ON s.document_id = d.id AND d.deleted_at IS NULL
             LEFT JOIN users u ON d.uploader_id = u.id
             LEFT JOIN document_signers ds ON s.document_signer_id = ds.id AND ds.deleted_at IS NULL
             LEFT JOIN civitas c ON s.civitas_id = c.id AND c.deleted_at IS NULL
             WHERE s.verification_token = ? AND s.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    // ─────────────────────────────────────────────────────────────
    // SIGNATURES — Mutasi (Task 7)
    // ─────────────────────────────────────────────────────────────

    /**
     * Transaksi penandatanganan dokumen berjenjang / mandiri.
     *
     * 1. Insert rekam `signatures` (token verifikasi QR, snapshot biodata
     *    civitas penandatangan, koordinat slot, path salinan terisolasi).
     * 2. Update `document_signers` → `signed` + `signed_at`
     *    (guard: hanya bila status sebelumnya `pending`).
     * 3. Advance step otomatis (ADR-01):
     *    - Ada signer `step_order + 1` → `documents.current_step` naik,
     *      signer berikutnya `waiting → pending`. Mengembalikan 'advanced'.
     *    - Tidak ada → dokumen `completed` + `completed_at`.
     *      Mengembalikan 'completed'.
     *
     * @param array $data Parameter lengkap baris signatures + `id` & `verification_token`
     *                    yang sudah digenerate oleh controller.
     * @return string 'advanced' | 'completed'
     */
    public function signDocument(array $data): string
    {
        $this->db->beginTransaction();
        try {
            $format = in_array($data['signature_format'] ?? '', ['qr_and_signature', 'qr_only'], true)
                ? $data['signature_format']
                : 'qr_and_signature';

            // 0. Kunci baris dokumen aktif lebih dulu tanpa memblokir FK FOR KEY SHARE (anti deadlock SE-01 & anti step-skip VULN-01)
            $stmtDoc = $this->db->prepare(
                "SELECT current_step FROM documents
                 WHERE id = ? AND status = 'signing' AND deleted_at IS NULL
                 FOR NO KEY UPDATE"
            );
            $stmtDoc->execute([$data['document_id']]);
            $currentStep = $stmtDoc->fetchColumn();

            if ($currentStep === false) {
                throw new \DomainException('Dokumen tidak dalam status Proses Penandatanganan.');
            }
            $currentStepInt = (int) $currentStep;

            // 1. Rekam tanda tangan (immutable record, ADR-03)
            $stmt = $this->db->prepare(
                "INSERT INTO signatures
                    (id, document_id, signer_id, civitas_id, document_signer_id, signature_format,
                     signature_image_path, verification_token, qr_code_path,
                     page_number, x_percent, y_percent, width_percent, height_percent,
                     signer_name_snapshot, signer_identifier_snapshot, signer_type_snapshot,
                     signer_department_snapshot, signer_position_snapshot, signer_email_snapshot,
                     signed_at, ip_address, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW(), NOW())"
            );
            $stmt->execute([
                $data['id'],
                $data['document_id'],
                $data['signer_id'],
                $data['civitas_id'] ?? null,
                $data['document_signer_id'],
                $format,
                !empty($data['signature_image_path']) ? mb_substr((string) $data['signature_image_path'], 0, 500) : null,
                mb_substr((string) $data['verification_token'], 0, 128),
                max(1, min(10000, (int) $data['page_number'])),
                max(0.0, min(100.0, (float) $data['x_percent'])),
                max(0.0, min(100.0, (float) $data['y_percent'])),
                max(1.0, min(100.0, (float) $data['width_percent'])),
                max(1.0, min(100.0, (float) $data['height_percent'])),
                mb_substr(str_replace("\0", '', mb_scrub((string) $data['signer_name_snapshot'], 'UTF-8')), 0, 255),
                !empty($data['signer_identifier_snapshot']) ? mb_substr(str_replace("\0", '', mb_scrub((string) $data['signer_identifier_snapshot'], 'UTF-8')), 0, 64) : null,
                !empty($data['signer_type_snapshot']) ? mb_substr(str_replace("\0", '', mb_scrub((string) $data['signer_type_snapshot'], 'UTF-8')), 0, 50) : null,
                !empty($data['signer_department_snapshot']) ? mb_substr(str_replace("\0", '', mb_scrub((string) $data['signer_department_snapshot'], 'UTF-8')), 0, 150) : null,
                !empty($data['signer_position_snapshot']) ? mb_substr(str_replace("\0", '', mb_scrub((string) $data['signer_position_snapshot'], 'UTF-8')), 0, 150) : null,
                mb_substr(str_replace("\0", '', mb_scrub((string) $data['signer_email_snapshot'], 'UTF-8')), 0, 255),
                !empty($data['ip_address']) ? mb_substr(str_replace("\0", '', mb_scrub((string) $data['ip_address'], 'UTF-8')), 0, 45) : null,
            ]);

            // 2. Tandai tiket penandatangan sebagai selesai (guard ketat: status 'pending' DAN step_order == current_step)
            $stmtSigner = $this->db->prepare(
                "UPDATE document_signers
                 SET status = 'signed', signed_at = NOW()
                 WHERE id = ? AND document_id = ? AND step_order = ? AND status = 'pending' AND deleted_at IS NULL"
            );
            $stmtSigner->execute([$data['document_signer_id'], $data['document_id'], $currentStepInt]);

            if ($stmtSigner->rowCount() !== 1) {
                throw new \DomainException('Tiket penandatangan tidak dalam status giliran aktif (pending) atau urutan jenjang tidak sesuai.');
            }

            // 3b. Cari penandatangan giliran berikutnya secara terurut (mencegah lompatan step melewati signer aktif)
            $stmtNext = $this->db->prepare(
                "SELECT step_order FROM document_signers
                 WHERE document_id = ? AND step_order > ? AND status = 'waiting' AND deleted_at IS NULL
                 ORDER BY step_order ASC
                 LIMIT 1"
            );
            $stmtNext->execute([$data['document_id'], $currentStepInt]);
            $nextStepVal = $stmtNext->fetchColumn();

            if ($nextStepVal !== false) {
                $nextStep = (int) $nextStepVal;

                // Advance step: naikkan current_step & aktifkan signer berikutnya
                $stmtAdvance = $this->db->prepare(
                    "UPDATE documents
                     SET current_step = ?
                     WHERE id = ? AND status = 'signing' AND deleted_at IS NULL"
                );
                $stmtAdvance->execute([$nextStep, $data['document_id']]);

                if ($stmtAdvance->rowCount() === 0) {
                    throw new \DomainException('Gagal memperbarui giliran jenjang dokumen.');
                }

                $stmtActivate = $this->db->prepare(
                    "UPDATE document_signers
                     SET status = 'pending'
                     WHERE document_id = ? AND step_order = ? AND status = 'waiting' AND deleted_at IS NULL"
                );
                $stmtActivate->execute([$data['document_id'], $nextStep]);

                if ($stmtActivate->rowCount() !== 1) {
                    throw new \DomainException('Gagal mengaktifkan penandatangan pada jenjang berikutnya.');
                }

                $this->db->commit();
                return 'advanced';
            }

            // 3c. Pastikan 100% penandatangan aktif benar-benar sudah berstatus 'signed' sebelum completed
            $stmtRemaining = $this->db->prepare(
                "SELECT COUNT(*) FROM document_signers
                 WHERE document_id = ? AND status <> 'signed' AND deleted_at IS NULL"
            );
            $stmtRemaining->execute([$data['document_id']]);
            if ((int) $stmtRemaining->fetchColumn() > 0) {
                throw new \DomainException('Dokumen belum dapat diselesaikan karena masih ada penandatangan yang belum menandatangani.');
            }

            // Tidak ada penandatangan tersisa → selesaikan dokumen
            $stmtComplete = $this->db->prepare(
                "UPDATE documents
                 SET status = 'completed', completed_at = NOW()
                 WHERE id = ? AND status = 'signing' AND deleted_at IS NULL"
            );
            $stmtComplete->execute([$data['document_id']]);

            if ($stmtComplete->rowCount() === 0) {
                throw new \DomainException('Gagal menyelesaikan dokumen: status tidak valid.');
            }

            $this->db->commit();

            return 'completed';
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Penolakan dokumen oleh penandatangan (decline policy, ADR-01 & ADR-08).
     *
     * - `document_signers` → `declined` + alasan penolakan
     * - `documents` seketika → `rejected` (arsip batal permanen)
     *
     * Guard rowCount memastikan hanya tiket 'pending' yang dapat menolak,
     * dan hanya dokumen berstatus 'signing' yang dibatalkan (anti double-submit).
     */
    public function declineDocument(string $documentId, string $documentSignerId, string $reason): bool
    {
        if (!$this->isValidUuid($documentId) || !$this->isValidUuid($documentSignerId)) {
            throw new \DomainException('Parameter penolakan tanda tangan tidak valid.');
        }
        $documentId       = trim($documentId);
        $documentSignerId = trim($documentSignerId);
        $this->db->beginTransaction();
        try {
            // Kunci baris dokumen lebih dulu (urutan kunci identik dengan signDocument: documents -> document_signers, anti deadlock SE-01)
            $stmtLockDoc = $this->db->prepare(
                "SELECT current_step FROM documents
                 WHERE id = ? AND status = 'signing' AND deleted_at IS NULL
                 FOR NO KEY UPDATE"
            );
            $stmtLockDoc->execute([$documentId]);
            $currentStep = $stmtLockDoc->fetchColumn();

            if ($currentStep === false) {
                throw new \DomainException('Dokumen tidak dalam status Proses Penandatanganan.');
            }
            $currentStepInt = (int) $currentStep;

            $stmtSigner = $this->db->prepare(
                "UPDATE document_signers
                 SET status = 'declined', decline_reason = ?
                 WHERE id = ? AND document_id = ? AND step_order = ? AND status = 'pending' AND deleted_at IS NULL"
            );
            $stmtSigner->execute([$reason, $documentSignerId, $documentId, $currentStepInt]);

            if ($stmtSigner->rowCount() !== 1) {
                throw new \DomainException('Tiket penandatangan tidak dalam status giliran aktif (pending) atau urutan jenjang tidak sesuai.');
            }

            $stmtDoc = $this->db->prepare(
                "UPDATE documents
                 SET status = 'rejected', rejection_reason = ?
                 WHERE id = ? AND status = 'signing' AND deleted_at IS NULL"
            );
            $stmtDoc->execute([$reason, $documentId]);

            if ($stmtDoc->rowCount() === 0) {
                throw new \DomainException('Dokumen tidak dalam status Proses Penandatanganan.');
            }

            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
