<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/DepartmentsModel.php';

use Ramsey\Uuid\Uuid;

/**
 * DocumentsModel
 * Model untuk mengelola tabel `documents` dan `document_signers`.
 * Mengikuti pola arsitektur Native PHP MVC dengan PDO Prepared Statements,
 * UUID v4, dan Soft Delete (ADR-06).
 */
class DocumentsModel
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
    // DOCUMENTS — Query
    // ─────────────────────────────────────────────────────────────

    /**
     * Ambil semua dokumen aktif milik seorang user (pengaju).
     * Untuk dashboard user/pengaju biasa.
     */
    public function getByUploaderId(string $uploaderId, ?string $status = null): array
    {
        if (!$this->isValidUuid($uploaderId)) {
            return [];
        }
        $uploaderId = trim($uploaderId);
        $sql = "SELECT d.*, u.name AS uploader_name
                FROM documents d
                JOIN users u ON d.uploader_id = u.id
                WHERE d.uploader_id = ? AND d.deleted_at IS NULL";
        $params = [$uploaderId];

        if ($status === 'signing') {
            // Selaras dengan stat card & tab "Sedang TTD" (BUG-14 / BUG-32): mencakup status 'approved' dan 'signing'
            $sql .= " AND d.status IN ('signing', 'approved')";
        } elseif ($status !== null) {
            $sql .= " AND d.status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY d.created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Ambil semua dokumen yang menunggu review admin (status = pending_review).
     * Untuk dashboard admin (antrean verifikasi).
     */
    public function getPendingReview(): array
    {
        $stmt = $this->db->prepare(
            "SELECT d.*, u.name AS uploader_name
             FROM documents d
             JOIN users u ON d.uploader_id = u.id
             WHERE d.status = 'pending_review' AND d.deleted_at IS NULL
             ORDER BY d.created_at ASC"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Ambil semua dokumen aktif (semua status, untuk admin).
     * Opsional filter berdasarkan status.
     */
    public function getAll(?string $status = null): array
    {
        $sql = "SELECT d.*, u.name AS uploader_name, rev.name AS reviewer_name
                FROM documents d
                JOIN users u ON d.uploader_id = u.id
                LEFT JOIN users rev ON d.reviewed_by = rev.id
                WHERE d.deleted_at IS NULL";
        $params = [];

        if ($status === 'signing') {
            // Selaras dengan stat card & tab "Sedang TTD" (BUG-14 / BUG-32): mencakup status 'approved' dan 'signing'
            $sql .= " AND d.status IN ('signing', 'approved')";
        } elseif ($status !== null) {
            $sql .= " AND d.status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY d.created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Ambil satu dokumen berdasarkan ID (aktif, belum dihapus).
     * Menyertakan JOIN ke user pengaju dan reviewer admin.
     */
    public function getById(string $id): ?array
    {
        $id = trim(str_replace("\0", '', mb_scrub($id, 'UTF-8')));
        if (!$this->isValidUuid($id)) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT d.*, 
                    u.name AS uploader_name, 
                    u.email AS uploader_email,
                    rev.name AS reviewer_name,
                    rev.email AS reviewer_email
             FROM documents d
             JOIN users u ON d.uploader_id = u.id
             LEFT JOIN users rev ON d.reviewed_by = rev.id
             WHERE d.id = ? AND d.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Hitung jumlah dokumen per status untuk seorang user.
     * Memanggil Stored Function PostgreSQL `fn_document_status_counts` (ADR-11).
     * Digunakan untuk stat cards & badge tab di dashboard user.
     */
    public function countByStatusForUser(string $userId): array
    {
        $counts = [
            'draft' => 0, 'pending_review' => 0, 'approved' => 0,
            'signing' => 0, 'completed' => 0, 'rejected' => 0, 'total' => 0,
        ];
        if (!$this->isValidUuid($userId)) {
            return $counts;
        }
        $stmt = $this->db->prepare("SELECT status, total FROM fn_document_status_counts(?)");
        $stmt->execute([trim($userId)]);
        $rows = $stmt->fetchAll();

        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['total'];
            $counts['total'] += (int) $row['total'];
        }
        return $counts;
    }

    /**
     * Hitung jumlah dokumen per status (semua dokumen, untuk admin).
     * Memanggil Stored Function PostgreSQL `fn_document_status_counts(NULL)` (ADR-11).
     */
    public function countByStatusAll(): array
    {
        $stmt = $this->db->prepare("SELECT status, total FROM fn_document_status_counts(NULL::CHAR(36))");
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $counts = [
            'draft' => 0, 'pending_review' => 0, 'approved' => 0,
            'signing' => 0, 'completed' => 0, 'rejected' => 0, 'total' => 0,
        ];
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['total'];
            $counts['total'] += (int) $row['total'];
        }
        return $counts;
    }

    /**
     * Hitung jumlah dokumen yang perlu ditandatangani oleh user tertentu.
     * (status signer = 'pending')
     */
    public function countPendingSignForUser(string $userId): int
    {
        if (!$this->isValidUuid($userId)) {
            return 0;
        }
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM document_signers ds
             JOIN documents d ON ds.document_id = d.id
             WHERE ds.user_id = ? AND ds.status = 'pending'
               AND d.status = 'signing' AND d.deleted_at IS NULL
               AND ds.deleted_at IS NULL"
        );
        $stmt->execute([trim($userId)]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Ambil dokumen yang perlu ditandatangani oleh user tertentu.
     */
    public function getPendingSignForUser(string $userId): array
    {
        if (!$this->isValidUuid($userId)) {
            return [];
        }
        $stmt = $this->db->prepare(
            "SELECT d.*, ds.step_order, ds.role_title, ds.status AS signer_status,
                    u.name AS uploader_name
             FROM document_signers ds
             JOIN documents d ON ds.document_id = d.id
             JOIN users u ON d.uploader_id = u.id
             WHERE ds.user_id = ? AND ds.status = 'pending'
               AND d.status = 'signing' AND d.deleted_at IS NULL
               AND ds.deleted_at IS NULL
             ORDER BY d.created_at ASC"
        );
        $stmt->execute([trim($userId)]);
        return $stmt->fetchAll();
    }

    /**
     * Ambil dokumen yang masih menunggu giliran penandatanganan oleh user tertentu
     * (status signer = 'waiting', dokumen sedang 'signing').
     * Menyertakan nama penandatangan yang sedang memegang giliran aktif.
     */
    public function getWaitingSignForUser(string $userId): array
    {
        if (!$this->isValidUuid($userId)) {
            return [];
        }
        $stmt = $this->db->prepare(
            "SELECT d.*, ds.step_order, ds.status AS signer_status,
                    u.name AS uploader_name,
                    (SELECT us.name
                     FROM document_signers dsc
                     JOIN users us ON dsc.user_id = us.id
                     WHERE dsc.document_id = d.id
                       AND dsc.step_order = d.current_step
                       AND dsc.deleted_at IS NULL
                     LIMIT 1) AS current_signer_name
             FROM document_signers ds
             JOIN documents d ON ds.document_id = d.id
             JOIN users u ON d.uploader_id = u.id
             WHERE ds.user_id = ? AND ds.status = 'waiting'
               AND d.status = 'signing' AND d.deleted_at IS NULL
               AND ds.deleted_at IS NULL
             ORDER BY d.created_at ASC"
        );
        $stmt->execute([trim($userId)]);
        return $stmt->fetchAll();
    }

    /**
     * Hitung jumlah dokumen yang masih menunggu giliran user tertentu.
     */
    public function countWaitingSignForUser(string $userId): int
    {
        if (!$this->isValidUuid($userId)) {
            return 0;
        }
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM document_signers ds
             JOIN documents d ON ds.document_id = d.id
             WHERE ds.user_id = ? AND ds.status = 'waiting'
               AND d.status = 'signing' AND d.deleted_at IS NULL
               AND ds.deleted_at IS NULL"
        );
        $stmt->execute([trim($userId)]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Ambil seluruh dokumen di mana user terdaftar sebagai penandatangan
     * (baik penugasan dari sivitas lain maupun dokumen mandiri/single milik sendiri),
     * mencakup giliran aktif (pending), menunggu giliran (waiting),
     * sudah ditandatangani (signed), maupun ditolak (declined).
     * Memungkinkan penandatangan tetap melihat pratinjau dokumen setelah tanda tangan.
     */
    public function getAssignedSignForUser(string $userId, ?string $status = null): array
    {
        if (!$this->isValidUuid($userId)) {
            return [];
        }
        $userId = trim($userId);
        $sql = "SELECT d.*, ds.step_order, ds.role_title,
                       ds.status AS my_signer_status, ds.signed_at AS my_signed_at,
                       u.name AS uploader_name
                FROM document_signers ds
                JOIN documents d ON ds.document_id = d.id
                JOIN users u ON d.uploader_id = u.id
                WHERE ds.user_id = ?
                  AND (d.uploader_id != ? OR d.signature_type = 'single')
                  AND d.status != 'draft'
                  AND d.deleted_at IS NULL AND ds.deleted_at IS NULL";
        $params = [$userId, $userId];

        if ($status !== null) {
            $sql .= " AND d.status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY COALESCE(ds.signed_at, d.updated_at, d.created_at) DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ─────────────────────────────────────────────────────────────
    // DOCUMENTS — Mutasi
    // ─────────────────────────────────────────────────────────────

    /**
     * Buat dokumen baru (status awal: draft).
     * Mengembalikan UUID dokumen yang baru dibuat.
     */
    public function create(array $data): string
    {
        $id = Uuid::uuid4()->toString();
        $stmt = $this->db->prepare(
            "INSERT INTO documents
                (id, uploader_id, title, description, file_path,
                 file_name_original, file_size, file_hash, signature_type)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $id,
            $data['uploader_id'],
            mb_substr(str_replace("\0", '', mb_scrub((string) $data['title'], 'UTF-8')), 0, 500),
            isset($data['description']) && $data['description'] !== null ? str_replace("\0", '', mb_scrub((string) $data['description'], 'UTF-8')) : null,
            mb_substr(str_replace("\0", '', mb_scrub((string) $data['file_path'], 'UTF-8')), 0, 500),
            mb_substr(str_replace("\0", '', mb_scrub((string) $data['file_name_original'], 'UTF-8')), 0, 255),
            max(0, (int) $data['file_size']),
            $data['file_hash'],
            $data['signature_type'],
        ]);
        return $id;
    }

    /**
     * Update status dokumen.
     */
    public function updateStatus(string $id, string $newStatus, ?string $rejectionReason = null): bool
    {
        if (!$this->isValidUuid($id)) {
            return false;
        }
        $id = trim($id);
        $sql = "UPDATE documents SET status = ?";
        $params = [$newStatus];

        if ($rejectionReason !== null) {
            $sql .= ", rejection_reason = ?";
            $params[] = $rejectionReason;
        }

        if ($newStatus === 'completed') {
            $sql .= ", completed_at = NOW()";
        }

        $sql .= " WHERE id = ? AND deleted_at IS NULL";
        $params[] = $id;

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Soft delete dokumen (hanya bisa saat draft) beserta slot penandatangan terkait.
     */
    public function delete(string $id): bool
    {
        if (!$this->isValidUuid($id)) {
            return false;
        }
        $id = trim($id);
        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "UPDATE documents SET deleted_at = NOW(), updated_at = NOW()
                 WHERE id = ? AND status = 'draft' AND deleted_at IS NULL"
            );
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                if ($ownTx) {
                    $this->db->rollBack();
                }
                return false;
            }

            $stmtSigners = $this->db->prepare(
                "UPDATE document_signers SET deleted_at = NOW(), updated_at = NOW()
                 WHERE document_id = ? AND deleted_at IS NULL"
            );
            $stmtSigners->execute([$id]);

            if ($ownTx) {
                $this->db->commit();
            }
            return true;
        } catch (\Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Hitung jumlah dokumen aktif (belum dihapus) yang merujuk ke file_path tertentu.
     */
    public function countActiveByFilePath(string $filePath): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM documents WHERE file_path = ? AND deleted_at IS NULL"
        );
        $stmt->execute([$filePath]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Tarik pengajuan dokumen dari status pending_review kembali ke draft
     * selama Administrator belum menyetujui atau menolak dokumen.
     */
    public function withdrawToDraft(string $documentId): bool
    {
        if (!$this->isValidUuid($documentId)) {
            return false;
        }
        $documentId = trim($documentId);
        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "UPDATE documents
                 SET status = 'draft', updated_at = NOW()
                 WHERE id = ? AND status = 'pending_review' AND deleted_at IS NULL"
            );
            $stmt->execute([$documentId]);

            if ($stmt->rowCount() === 0) {
                if ($ownTx) {
                    $this->db->rollBack();
                }
                return false;
            }

            $stmtSigners = $this->db->prepare(
                "UPDATE document_signers
                 SET status = 'waiting', read_at = NULL, updated_at = NOW()
                 WHERE document_id = ? AND deleted_at IS NULL"
            );
            $stmtSigners->execute([$documentId]);

            if ($ownTx) {
                $this->db->commit();
            }
            return true;
        } catch (\Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // DOCUMENT_SIGNERS — Query & Mutasi
    // ─────────────────────────────────────────────────────────────

    /**
     * Ambil semua penandatangan untuk sebuah dokumen (aktif).
     * Menyertakan JOIN ke users dan civitas untuk data profil.
     */
    public function getSignersByDocumentId(string $documentId): array
    {
        if (!$this->isValidUuid($documentId)) {
            return [];
        }
        $stmt = $this->db->prepare(
            "SELECT ds.*, u.name AS signer_name, u.email AS signer_email,
                    c.identifier AS signer_identifier, c.type AS signer_type,
                    c.position AS signer_position, c.department AS signer_department
             FROM document_signers ds
             JOIN users u ON ds.user_id = u.id
             LEFT JOIN civitas c ON u.civitas_id = c.id AND c.deleted_at IS NULL
             WHERE ds.document_id = ? AND ds.deleted_at IS NULL
             ORDER BY ds.step_order ASC"
        );
        $stmt->execute([trim($documentId)]);
        return $stmt->fetchAll();
    }

    /**
     * Ambil satu signer berdasarkan document_id dan user_id.
     */
    public function getSignerByDocAndUser(string $documentId, string $userId): ?array
    {
        if (!$this->isValidUuid($documentId) || !$this->isValidUuid($userId)) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT ds.*, u.name AS signer_name
             FROM document_signers ds
             JOIN users u ON ds.user_id = u.id
             WHERE ds.document_id = ? AND ds.user_id = ? AND ds.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([trim($documentId), trim($userId)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Tambah penandatangan ke dokumen.
     */
    public function addSigner(array $data): string
    {
        $id = Uuid::uuid4()->toString();
        $stmt = $this->db->prepare(
            "INSERT INTO document_signers
                (id, document_id, user_id, invited_by, step_order, role_title, status)
             VALUES (?, ?, ?, ?, ?, ?, 'waiting')"
        );
        $stmt->execute([
            $id,
            $data['document_id'],
            $data['user_id'],
            $data['invited_by'],
            max(1, min(1000, (int) $data['step_order'])),
            !empty($data['role_title']) ? mb_substr(str_replace("\0", '', mb_scrub((string) $data['role_title'], 'UTF-8')), 0, 150) : null,
        ]);
        return $id;
    }

    /**
     * Hapus semua penandatangan dari sebuah dokumen (hard delete, hanya saat draft).
     * Digunakan saat mengulang penataan penandatangan.
     */
    public function removeAllSigners(string $documentId): bool
    {
        if (!$this->isValidUuid($documentId)) {
            return false;
        }
        $stmt = $this->db->prepare(
            "DELETE FROM document_signers WHERE document_id = ? AND status = 'waiting'"
        );
        return $stmt->execute([trim($documentId)]);
    }

    /**
     * Update posisi slot tanda tangan penandatangan dengan validasi kepemilikan dokumen (anti-IDOR).
     */
    public function updateSignerSlot(string $signerId, string $documentId, array $slot): bool
    {
        if (!$this->isValidUuid($signerId) || !$this->isValidUuid($documentId)) {
            return false;
        }
        $stmt = $this->db->prepare(
            "UPDATE document_signers
             SET page_number = ?, x_percent = ?, y_percent = ?,
                 width_percent = ?, height_percent = ?
             WHERE id = ? AND document_id = ? AND deleted_at IS NULL"
        );
        return $stmt->execute([
            max(1, min(10000, (int) $slot['page_number'])),
            max(0.0, min(100.0, (float) $slot['x_percent'])),
            max(0.0, min(100.0, (float) $slot['y_percent'])),
            max(1.0, min(100.0, (float) $slot['width_percent'])),
            max(1.0, min(100.0, (float) $slot['height_percent'])),
            trim($signerId),
            trim($documentId),
        ]);
    }

    /**
     * Submit dokumen: ubah status draft → pending_review (sequential)
     * atau draft → signing + aktifkan giliran tanda tangan mandiri (single).
     */
    public function submitDocument(string $documentId, string $signatureType): bool
    {
        if (!$this->isValidUuid($documentId)) {
            return false;
        }
        $documentId = trim($documentId);
        $this->db->beginTransaction();
        try {
            if ($signatureType === 'single') {
                // Single: kunci baris dokumen lebih dulu (urutan kunci konsisten documents -> document_signers)
                $stmt = $this->db->prepare(
                    "UPDATE documents SET status = 'signing', current_step = 1
                     WHERE id = ? AND status = 'draft' AND signature_type = 'single' AND deleted_at IS NULL"
                );
                $stmt->execute([$documentId]);

                if ($stmt->rowCount() === 0) {
                    throw new \DomainException('Dokumen tidak ditemukan atau tidak berstatus Draft.');
                }

                // Pastikan tepat 1 penandatangan (pengaju sendiri) yang aktif dengan civitas aktif
                $stmtSingleCheck = $this->db->prepare(
                    "SELECT COUNT(*) AS total_signers,
                            SUM(CASE WHEN ds.status = 'waiting' AND ds.step_order = 1 AND ds.user_id = d.uploader_id AND u.id IS NOT NULL AND c.id IS NOT NULL THEN 1 ELSE 0 END) AS valid_single
                     FROM document_signers ds
                     INNER JOIN documents d ON ds.document_id = d.id
                     LEFT JOIN users u ON ds.user_id = u.id AND u.role = 'user' AND u.deleted_at IS NULL
                     LEFT JOIN civitas c ON u.civitas_id = c.id AND c.deleted_at IS NULL
                     WHERE ds.document_id = ? AND ds.deleted_at IS NULL"
                );
                $stmtSingleCheck->execute([$documentId]);
                $singleMeta = $stmtSingleCheck->fetch();
                if ((int) ($singleMeta['total_signers'] ?? 0) !== 1 || (int) ($singleMeta['valid_single'] ?? 0) !== 1) {
                    throw new \DomainException('Konfigurasi atau status civitas penandatangan dokumen mandiri tidak valid.');
                }

                // Aktifkan penandatangan tunggal (pengaju) sebagai giliran aktif
                $stmtSigner = $this->db->prepare(
                    "UPDATE document_signers
                     SET status = 'pending'
                     WHERE document_id = ? AND step_order = 1 AND status = 'waiting' AND deleted_at IS NULL"
                );
                $stmtSigner->execute([$documentId]);

                if ($stmtSigner->rowCount() !== 1) {
                    throw new \DomainException('Penandatangan dokumen mandiri pada Step 1 tidak ditemukan.');
                }
            } else {
                // Sequential: kunci baris dokumen lebih dulu lalu validasi keutuhan jenjang & keaktifan civitas
                $stmt = $this->db->prepare(
                    "UPDATE documents SET status = 'pending_review'
                     WHERE id = ? AND status = 'draft' AND signature_type = 'sequential' AND deleted_at IS NULL"
                );
                $stmt->execute([$documentId]);

                if ($stmt->rowCount() === 0) {
                    throw new \DomainException('Dokumen tidak ditemukan atau tidak berstatus Draft.');
                }

                $this->assertValidSequentialSigners($documentId);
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

    /**
     * Memverifikasi integritas daftar penandatangan dokumen berjenjang sebelum masuk
     * ke `pending_review` maupun `signing` (VULN-01, SE-03, SE-04):
     * - Minimal 1 penandatangan dan maksimal 20 penandatangan
     * - Seluruh baris aktif berstatus 'waiting' (tidak ada status anomali)
     * - Tidak ada self-signer (pengaju == penandatangan) pada alur sequential
     * - Seluruh penandatangan merujuk pada akun `users` aktif (role='user') & `civitas` aktif
     * - `step_order` rapat tanpa celah dan tanpa duplikat mulai dari 1..N
     */
    private function assertValidSequentialSigners(string $documentId): void
    {
        $stmtCheck = $this->db->prepare(
            "SELECT COUNT(*) AS total_signers,
                    SUM(CASE WHEN ds.status = 'waiting' THEN 1 ELSE 0 END) AS waiting_signers,
                    SUM(CASE WHEN u.id IS NOT NULL AND c.id IS NOT NULL THEN 1 ELSE 0 END) AS active_valid_users,
                    SUM(CASE WHEN ds.user_id = d.uploader_id THEN 1 ELSE 0 END) AS self_signers,
                    COUNT(DISTINCT ds.step_order) AS distinct_steps,
                    MIN(ds.step_order) AS min_step,
                    MAX(ds.step_order) AS max_step
             FROM document_signers ds
             INNER JOIN documents d ON ds.document_id = d.id
             LEFT JOIN users u ON ds.user_id = u.id AND u.role = 'user' AND u.deleted_at IS NULL
             LEFT JOIN civitas c ON u.civitas_id = c.id AND c.deleted_at IS NULL
             WHERE ds.document_id = ? AND ds.deleted_at IS NULL"
        );
        $stmtCheck->execute([$documentId]);
        $meta = $stmtCheck->fetch();

        $totalSigners     = (int) ($meta['total_signers'] ?? 0);
        $waitingSigners   = (int) ($meta['waiting_signers'] ?? 0);
        $activeValidUsers = (int) ($meta['active_valid_users'] ?? 0);
        $selfSigners      = (int) ($meta['self_signers'] ?? 0);
        $distinctSteps    = (int) ($meta['distinct_steps'] ?? 0);
        $minStep          = isset($meta['min_step']) ? (int) $meta['min_step'] : 0;
        $maxStep          = isset($meta['max_step']) ? (int) $meta['max_step'] : 0;

        if ($totalSigners < 1 || $totalSigners > 20) {
            throw new \DomainException('Jumlah penandatangan dokumen berjenjang tidak valid.');
        }
        if ($waitingSigners !== $totalSigners) {
            throw new \DomainException('Status awal penandatangan dokumen tidak valid.');
        }
        if ($selfSigners > 0) {
            throw new \DomainException('Pengaju dokumen tidak diizinkan menjadi penandatangan pada alur berjenjang.');
        }
        if ($activeValidUsers !== $totalSigners) {
            throw new \DomainException('Terdapat penandatangan yang akun atau data civitasnya sudah tidak aktif.');
        }
        if ($distinctSteps !== $totalSigners || $minStep !== 1 || $maxStep !== $totalSigners) {
            throw new \DomainException('Urutan jenjang penandatangan dokumen tidak berurutan atau duplikat.');
        }
    }

    /**
     * Ambil daftar user non-admin yang bisa dipilih sebagai penandatangan.
     * Tidak termasuk user yang sudah menjadi signer di dokumen ini.
     */
    public function getAvailableSigners(?string $excludeDocId = null, ?string $excludeUserId = null): array
    {
        $sql = "SELECT u.id, u.name, u.email,
                       c.id AS civitas_id,
                       c.identifier, c.type AS civitas_type,
                       c.position, c.department, c.department_id,
                       d.name AS department_ref_name,
                       d.code AS department_ref_code
                FROM users u
                INNER JOIN civitas c ON u.civitas_id = c.id AND c.deleted_at IS NULL
                LEFT JOIN departments d ON c.department_id = d.id AND d.deleted_at IS NULL
                WHERE u.role = 'user' AND u.deleted_at IS NULL";
        $params = [];

        if ($excludeUserId !== null) {
            $sql .= " AND u.id != ?";
            $params[] = $excludeUserId;
        }

        if ($excludeDocId !== null) {
            $sql .= " AND u.id NOT IN (
                        SELECT ds.user_id FROM document_signers ds
                        WHERE ds.document_id = ? AND ds.deleted_at IS NULL
                       )";
            $params[] = $excludeDocId;
        }

        $sql .= " ORDER BY c.type ASC, u.name ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if (empty($rows)) {
            return [];
        }

        $civitasIds = array_values(array_filter(array_column($rows, 'civitas_id')));
        $deptModel  = new DepartmentsModel();
        $prodiMap   = !empty($civitasIds) ? $deptModel->getStudyProgramsByCivitasIds($civitasIds) : [];

        foreach ($rows as &$row) {
            $prodis = !empty($row['civitas_id']) ? ($prodiMap[$row['civitas_id']] ?? []) : [];

            $deptIds = [];
            $deptNames = [];
            if (!empty($row['department_id']) && !empty($row['department_ref_name'])) {
                $deptIds[]   = $row['department_id'];
                $deptNames[] = $row['department_ref_name'];
            }

            $prodiIds   = [];
            $prodiNames = [];
            $prodiCodes = [];

            foreach ($prodis as $pr) {
                $prodiIds[]   = $pr['id'];
                $prodiNames[] = $pr['name'];
                $prodiCodes[] = !empty($pr['code']) ? $pr['code'] : $pr['name'];
                if (!empty($pr['department_id']) && !in_array($pr['department_id'], $deptIds, true)) {
                    $deptIds[] = $pr['department_id'];
                }
                if (!empty($pr['department_name']) && !in_array($pr['department_name'], $deptNames, true)) {
                    $deptNames[] = $pr['department_name'];
                }
            }

            if (empty($deptNames) && !empty($row['department'])) {
                $deptNames[] = $row['department'];
            }

            $row['department_ids']      = $deptIds;
            $row['department_names']    = $deptNames;
            $row['study_program_ids']   = $prodiIds;
            $row['study_program_names'] = $prodiNames;
            $row['study_program_codes'] = $prodiCodes;
        }
        unset($row);

        return $rows;
    }

    /**
     * Cek apakah semua slot penandatangan sudah diatur untuk sebuah dokumen.
     * Sebuah slot dianggap sudah diatur jika x_percent > 0 ATAU y_percent > 0.
     */
    public function allSignerSlotsConfigured(string $documentId): bool
    {
        if (!$this->isValidUuid($documentId)) {
            return false;
        }
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM document_signers
             WHERE document_id = ? AND deleted_at IS NULL
               AND (x_percent = 0 AND y_percent = 0)"
        );
        $stmt->execute([trim($documentId)]);
        return (int) $stmt->fetchColumn() === 0;
    }

    /**
     * Hitung jumlah penandatangan aktif untuk sebuah dokumen.
     */
    public function countSigners(string $documentId): int
    {
        if (!$this->isValidUuid($documentId)) {
            return 0;
        }
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM document_signers
             WHERE document_id = ? AND deleted_at IS NULL"
        );
        $stmt->execute([trim($documentId)]);
        return (int) $stmt->fetchColumn();
    }

    // ─────────────────────────────────────────────────────────────
    // ADMIN REVIEW ACTIONS (Task 6)
    // ─────────────────────────────────────────────────────────────

    /**
     * Menyetujui dokumen berjenjang oleh Administrator.
     * Mengubah status dokumen dari pending_review -> signing,
     * mencatat reviewed_by & reviewed_at, serta mengaktifkan
     * penandatangan urutan pertama (step_order = 1) menjadi status 'pending'.
     */
    public function approveDocument(string $documentId, string $adminId): bool
    {
        if (!$this->isValidUuid($documentId) || !$this->isValidUuid($adminId)) {
            throw new \DomainException('Parameter persetujuan dokumen tidak valid.');
        }
        $documentId = trim($documentId);
        $adminId    = trim($adminId);
        $this->db->beginTransaction();
        try {
            // Update status dokumen menjadi signing dan catat reviewer (kunci documents lebih dulu)
            $stmt = $this->db->prepare(
                "UPDATE documents
                 SET status = 'signing',
                     current_step = 1,
                     reviewed_by = ?,
                     reviewed_at = NOW()
                 WHERE id = ? AND status = 'pending_review' AND signature_type = 'sequential' AND deleted_at IS NULL"
            );
            $stmt->execute([$adminId, $documentId]);

            if ($stmt->rowCount() === 0) {
                throw new \DomainException('Dokumen tidak ditemukan atau sudah tidak berstatus Menunggu Review.');
            }

            // Validasi ulang keutuhan jenjang 1..N & keaktifan civitas seluruh penandatangan (SE-03 & SE-04)
            $this->assertValidSequentialSigners($documentId);

            // Aktifkan tepat 1 signer giliran pertama (step_order = 1) menjadi status 'pending'
            $stmtSigner = $this->db->prepare(
                "UPDATE document_signers
                 SET status = 'pending'
                 WHERE document_id = ? AND step_order = 1 AND status = 'waiting' AND deleted_at IS NULL"
            );
            $stmtSigner->execute([$documentId]);

            if ($stmtSigner->rowCount() !== 1) {
                throw new \DomainException('Gagal mengaktifkan penandatangan urutan pertama (Step 1 tidak valid).');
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

    /**
     * Menolak dokumen berjenjang oleh Administrator dengan alasan penolakan resmi.
     * Mengubah status dokumen menjadi 'rejected' (arsip permanen sesuai ADR-08).
     */
    public function rejectDocument(string $documentId, string $adminId, string $rejectionReason): bool
    {
        if (!$this->isValidUuid($documentId) || !$this->isValidUuid($adminId)) {
            throw new \DomainException('Parameter penolakan dokumen tidak valid.');
        }
        $stmt = $this->db->prepare(
            "UPDATE documents
             SET status = 'rejected',
                 rejection_reason = ?,
                 reviewed_by = ?,
                 reviewed_at = NOW()
             WHERE id = ? AND status = 'pending_review' AND deleted_at IS NULL"
        );
        $stmt->execute([$rejectionReason, trim($adminId), trim($documentId)]);

        if ($stmt->rowCount() === 0) {
            throw new \DomainException('Dokumen tidak ditemukan atau sudah tidak berstatus Menunggu Review.');
        }

        return true;
    }

    /**
     * Membatalkan dokumen yang sedang berada pada tahap penandatanganan ('approved' / 'signing')
     * oleh Administrator melalui Stored Procedure PostgreSQL `sp_cancel_signing_document` (BUG-30 & ADR-11).
     *
     * Seluruh proses (validasi Admin aktif, penguncian baris `documents` FOR NO KEY UPDATE anti-deadlock SE-01,
     * pembaruan status ke 'rejected' tanpa menimpa reviewed_by/reviewed_at, serta pencatatan `audit_logs`
     * `document.cancel`) dijalankan secara atomik di dalam satu prosedur basis data.
     *
     * @return array{previous_status: string, current_step: int}
     */
    public function cancelSigningDocument(
        string $documentId,
        string $adminId,
        string $cancelReason,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): array {
        $cleanId     = trim(str_replace("\0", '', mb_scrub($documentId, 'UTF-8')));
        $cleanAdmin  = trim(str_replace("\0", '', mb_scrub($adminId, 'UTF-8')));
        $cleanReason = mb_substr(trim(str_replace("\0", '', mb_scrub($cancelReason, 'UTF-8'))), 0, 2000);
        $cleanIp     = $ipAddress !== null ? mb_substr(trim(str_replace("\0", '', mb_scrub($ipAddress, 'UTF-8'))), 0, 45) : null;
        $cleanUa     = $userAgent !== null ? trim(str_replace("\0", '', mb_scrub($userAgent, 'UTF-8'))) : null;

        if (!$this->isValidUuid($cleanId) || !$this->isValidUuid($cleanAdmin) || $cleanReason === '') {
            throw new \RuntimeException('Parameter pembatalan dokumen tidak valid.');
        }

        $auditId = Uuid::uuid4()->toString();

        try {
            $stmt = $this->db->prepare(
                "CALL sp_cancel_signing_document(?, ?, ?, ?, ?, ?, NULL, NULL)"
            );
            $stmt->execute([
                $cleanId,
                $cleanAdmin,
                $cleanReason,
                $auditId,
                $cleanIp !== '' ? $cleanIp : null,
                $cleanUa !== '' ? $cleanUa : null,
            ]);
            $outRow = $stmt->fetch();

            return [
                'previous_status' => (string) ($outRow['p_prev_status'] ?? 'signing'),
                'current_step'    => (int) ($outRow['p_current_step'] ?? 1),
            ];
        } catch (\PDOException $e) {
            if ($e->getCode() === 'P0001') {
                // Ekstrak pesan bisnis bersih dari RAISE EXCEPTION PostgreSQL tanpa membocorkan konteks internal
                $rawMsg = (string) ($e->errorInfo[2] ?? $e->getMessage());
                $rawMsg = preg_replace('/^ERROR:\s*/i', '', $rawMsg) ?? $rawMsg;
                $lines  = preg_split('/\r?\n/', trim($rawMsg));
                $clean  = trim((string) ($lines[0] ?? 'Gagal membatalkan proses penandatanganan dokumen.'));
                throw new \RuntimeException($clean !== '' ? $clean : 'Gagal membatalkan proses penandatanganan dokumen.');
            }
            throw $e;
        }
    }
}

