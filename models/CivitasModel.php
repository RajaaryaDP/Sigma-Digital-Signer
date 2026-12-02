<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/DepartmentsModel.php';

use Ramsey\Uuid\Uuid;

class CivitasModel
{
    /** Daftar domain email yang diizinkan untuk Master Civitas & Registrasi Mandiri */
    public const ALLOWED_EMAIL_DOMAINS = [
        'stu.pnj.ac.id',
        'pnj.ac.id',
        'gmail.com',
        'sigma.local',
    ];

    private $db;

    public function __construct()
    {
        global $conn;
        $this->db = $conn;
    }

    /**
     * Memvalidasi domain email terhadap daftar domain yang diizinkan serta
     * kesesuaian domain kampus dengan kategori civitas (jika `$civitasType` diisi).
     * Mengembalikan pesan error ramah atau `null` bila valid.
     */
    public static function validateEmailDomain(string $email, ?string $civitasType = null): ?string
    {
        $atPos  = strrpos($email, '@');
        $domain = ($atPos !== false) ? strtolower(trim(substr($email, $atPos + 1))) : '';

        if ($domain === '' || !in_array($domain, self::ALLOWED_EMAIL_DOMAINS, true)) {
            return 'Domain email tidak didukung. Gunakan domain @stu.pnj.ac.id (Mahasiswa), @pnj.ac.id (Dosen/Tendik), @gmail.com, atau @sigma.local.';
        }

        if ($civitasType !== null && $civitasType !== '') {
            if ($domain === 'stu.pnj.ac.id' && $civitasType !== 'mahasiswa') {
                return 'Domain @stu.pnj.ac.id hanya diperuntukkan bagi civitas berkategori Mahasiswa.';
            }
            if ($domain === 'pnj.ac.id' && !in_array($civitasType, ['dosen', 'tendik'], true)) {
                return 'Domain @pnj.ac.id hanya diperuntukkan bagi civitas berkategori Dosen atau Tendik.';
            }
        }

        return null;
    }

    /**
     * Mengambil daftar civitas yang aktif (deleted_at IS NULL)
     * Mendukung pencarian keyword dan filter berdasarkan kategori (dosen, mahasiswa, tendik)
     */
    public function getCivitas(?string $search = null, ?string $type = null): array
    {
        $sql = "SELECT c.*,
                       d.name AS department_ref_name,
                       d.code AS department_ref_code
                FROM civitas c
                LEFT JOIN departments d ON c.department_id = d.id AND d.deleted_at IS NULL
                WHERE c.deleted_at IS NULL";
        $params = [];

        if (!empty($type) && in_array($type, ['dosen', 'mahasiswa', 'tendik'], true)) {
            $sql .= " AND c.type = ?";
            $params[] = $type;
        }

        if ($search !== null && $search !== '') {
            $cleanSearch = trim(str_replace("\0", '', mb_scrub($search, 'UTF-8')));
            if ($cleanSearch !== '') {
                $escapedSearch = strtr($cleanSearch, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
                $keyword = '%' . $escapedSearch . '%';
                $sql .= " AND (LOWER(c.identifier) LIKE LOWER(?) ESCAPE '\\'
                               OR LOWER(c.name) LIKE LOWER(?) ESCAPE '\\'
                               OR LOWER(c.department) LIKE LOWER(?) ESCAPE '\\'
                               OR LOWER(COALESCE(d.name, '')) LIKE LOWER(?) ESCAPE '\\'
                               OR LOWER(c.position) LIKE LOWER(?) ESCAPE '\\'
                               OR LOWER(c.email) LIKE LOWER(?) ESCAPE '\\'
                               OR EXISTS (
                                   SELECT 1
                                   FROM civitas_study_programs csp
                                   INNER JOIN study_programs sp ON csp.study_program_id = sp.id AND sp.deleted_at IS NULL
                                   WHERE csp.civitas_id = c.id
                                     AND (LOWER(sp.name) LIKE LOWER(?) ESCAPE '\\' OR LOWER(COALESCE(sp.code, '')) LIKE LOWER(?) ESCAPE '\\')
                               ))";
                for ($i = 0; $i < 8; $i++) {
                    $params[] = $keyword;
                }
            }
        }

        $sql .= " ORDER BY c.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if (!empty($rows)) {
            $deptModel = new DepartmentsModel();
            $prodiMap  = $deptModel->getStudyProgramsByCivitasIds(array_column($rows, 'id'));
            foreach ($rows as &$row) {
                $prodis = $prodiMap[$row['id']] ?? [];
                $row['study_programs']    = $prodis;
                $row['study_program_ids'] = array_values(array_map(fn($p) => $p['id'], $prodis));
            }
            unset($row);
        }

        return $rows;
    }

    /**
     * Mengambil 1 record civitas berdasarkan UUID aktif
     */
    public function getById(string $id): ?array
    {
        $id = trim(str_replace("\0", '', mb_scrub($id, 'UTF-8')));
        if ($id === '') {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT c.*, d.name AS department_ref_name, d.code AS department_ref_code
             FROM civitas c
             LEFT JOIN departments d ON c.department_id = d.id AND d.deleted_at IS NULL
             WHERE c.id = ? AND c.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $deptModel = new DepartmentsModel();
        $prodis    = $deptModel->getStudyProgramsByCivitasId($row['id']);
        $row['study_programs']    = $prodis;
        $row['study_program_ids'] = array_values(array_map(fn($p) => $p['id'], $prodis));
        return $row;
    }

    /**
     * Memeriksa keunikan NIM/NIP (identifier)
     */
    public function getByIdentifier(string $identifier, ?string $excludeId = null): ?array
    {
        $identifier = trim(str_replace("\0", '', mb_scrub($identifier, 'UTF-8')));
        $sql = "SELECT id, identifier FROM civitas WHERE LOWER(identifier) = LOWER(?) AND deleted_at IS NULL";
        $params = [$identifier];

        if (!empty($excludeId)) {
            $sql .= " AND id != ?";
            $params[] = trim(str_replace("\0", '', mb_scrub($excludeId, 'UTF-8')));
        }

        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Memeriksa keunikan email institusi
     */
    public function getByEmail(string $email, ?string $excludeId = null): ?array
    {
        $email = trim(str_replace("\0", '', mb_scrub($email, 'UTF-8')));
        $sql = "SELECT id, email FROM civitas WHERE LOWER(email) = LOWER(?) AND deleted_at IS NULL";
        $params = [$email];

        if (!empty($excludeId)) {
            $sql .= " AND id != ?";
            $params[] = trim(str_replace("\0", '', mb_scrub($excludeId, 'UTF-8')));
        }

        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Menghitung total data per kategori civitas untuk tab badge
     */
    public function countByType(): array
    {
        $sql = "SELECT 
                    COUNT(*) AS total,
                    SUM(CASE WHEN type = 'dosen' THEN 1 ELSE 0 END) AS dosen_count,
                    SUM(CASE WHEN type = 'mahasiswa' THEN 1 ELSE 0 END) AS mahasiswa_count,
                    SUM(CASE WHEN type = 'tendik' THEN 1 ELSE 0 END) AS tendik_count
                FROM civitas 
                WHERE deleted_at IS NULL";
        $stmt = $this->db->query($sql);
        $counts = $stmt->fetch();

        return [
            'total'     => (int) ($counts['total'] ?? 0),
            'dosen'     => (int) ($counts['dosen_count'] ?? 0),
            'mahasiswa' => (int) ($counts['mahasiswa_count'] ?? 0),
            'tendik'    => (int) ($counts['tendik_count'] ?? 0),
        ];
    }

    /**
     * Menyimpan data civitas baru (UUID v4)
     */
    public function create(array $data): string
    {
        $id = Uuid::uuid4()->toString();
        $departmentId = !empty($data['department_id']) ? trim((string) $data['department_id']) : null;

        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO civitas (
                    id, department_id, identifier, name, type, department, position, email, phone, avatar_path, created_at, updated_at
                 ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
                 )"
            );

            $stmt->execute([
                $id,
                $departmentId,
                mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['identifier'], 'UTF-8'))), 0, 64),
                mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['name'], 'UTF-8'))), 0, 255),
                $data['type'],
                mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['department'], 'UTF-8'))), 0, 150),
                mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['position'], 'UTF-8'))), 0, 150),
                mb_substr(strtolower(trim(str_replace("\0", '', mb_scrub((string) $data['email'], 'UTF-8')))), 0, 255),
                !empty($data['phone']) ? mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['phone'], 'UTF-8'))), 0, 32) : null,
                !empty($data['avatar_path']) ? mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['avatar_path'], 'UTF-8'))), 0, 500) : null,
            ]);

            if (!empty($data['study_program_ids']) && is_array($data['study_program_ids'])) {
                $deptModel = new DepartmentsModel();
                $deptModel->syncCivitasStudyPrograms($id, $data['study_program_ids']);
            }

            if ($ownTx) {
                $this->db->commit();
            }

            return $id;
        } catch (\Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Memeriksa apakah email sudah dipakai akun users aktif lain (di luar civitas_id yang dikecualikan)
     */
    public function isEmailUsedByOtherActiveUser(string $email, ?string $excludeCivitasId = null): bool
    {
        $cleanEmail = strtolower(trim(str_replace("\0", '', mb_scrub($email, 'UTF-8'))));
        if ($cleanEmail === '') {
            return false;
        }

        $sql    = "SELECT 1 FROM users WHERE LOWER(email) = LOWER(?) AND deleted_at IS NULL";
        $params = [$cleanEmail];

        if (!empty($excludeCivitasId)) {
            $sql     .= " AND (civitas_id IS NULL OR civitas_id != ?)";
            $params[] = trim(str_replace("\0", '', mb_scrub($excludeCivitasId, 'UTF-8')));
        }

        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Memeriksa apakah record civitas tertaut pada akun Administrator aktif
     */
    public function hasActiveAdminAccount(string $civitasId): bool
    {
        $cleanId = trim(str_replace("\0", '', mb_scrub($civitasId, 'UTF-8')));
        if ($cleanId === '') {
            return false;
        }
        $stmt = $this->db->prepare(
            "SELECT 1 FROM users
             WHERE civitas_id = ? AND role = 'admin' AND deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([$cleanId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Menghitung jumlah dokumen aktif (pending_review / approved / signing) di mana
     * akun users tertaut pada civitas ini masih memegang tugas penandatanganan
     * berstatus 'pending' atau 'waiting' (BUG-30).
     * Dokumen berstatus 'draft' sengaja tidak dihitung karena belum diajukan.
     */
    public function countActiveSigningAssignments(string $civitasId): int
    {
        $cleanId = trim(str_replace("\0", '', mb_scrub($civitasId, 'UTF-8')));
        if ($cleanId === '') {
            return 0;
        }

        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM documents d
             WHERE d.deleted_at IS NULL
               AND d.status IN ('pending_review', 'approved', 'signing')
               AND EXISTS (
                   SELECT 1
                   FROM document_signers ds
                   INNER JOIN users u ON u.id = ds.user_id AND u.deleted_at IS NULL
                   WHERE ds.document_id = d.id
                     AND ds.deleted_at IS NULL
                     AND ds.status IN ('pending', 'waiting')
                     AND u.civitas_id = ?
               )"
        );
        $stmt->execute([$cleanId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Mengambil ringkasan dokumen aktif yang masih menunggu tanda tangan civitas ini
     * (total jumlah + maksimal $limit contoh judul dokumen untuk pesan peringatan Admin).
     *
     * @return array{count: int, documents: array<int, array<string, mixed>>}
     */
    public function getActiveSigningAssignments(string $civitasId, int $limit = 3): array
    {
        $cleanId = trim(str_replace("\0", '', mb_scrub($civitasId, 'UTF-8')));
        if ($cleanId === '') {
            return ['count' => 0, 'documents' => []];
        }

        $count = $this->countActiveSigningAssignments($cleanId);
        if ($count === 0) {
            return ['count' => 0, 'documents' => []];
        }

        $safeLimit = max(1, min(10, $limit));
        $stmt = $this->db->prepare(
            "SELECT d.id, d.title, d.status
             FROM documents d
             WHERE d.deleted_at IS NULL
               AND d.status IN ('pending_review', 'approved', 'signing')
               AND EXISTS (
                   SELECT 1
                   FROM document_signers ds
                   INNER JOIN users u ON u.id = ds.user_id AND u.deleted_at IS NULL
                   WHERE ds.document_id = d.id
                     AND ds.deleted_at IS NULL
                     AND ds.status IN ('pending', 'waiting')
                     AND u.civitas_id = ?
               )
             ORDER BY d.created_at DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, $cleanId, \PDO::PARAM_STR);
        $stmt->bindValue(2, $safeLimit, \PDO::PARAM_INT);
        $stmt->execute();

        return [
            'count'     => $count,
            'documents' => $stmt->fetchAll(),
        ];
    }

    /**
     * Memperbarui data civitas dan menyinkronkan nama & email ke akun users tertaut (VULN-06)
     */
    public function update(string $id, array $data): bool
    {
        $cleanId      = trim(str_replace("\0", '', mb_scrub($id, 'UTF-8')));
        $departmentId = !empty($data['department_id']) ? trim((string) $data['department_id']) : null;
        $cleanIdent   = mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['identifier'], 'UTF-8'))), 0, 64);
        $cleanName    = mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['name'], 'UTF-8'))), 0, 255);
        $cleanDept    = mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['department'], 'UTF-8'))), 0, 150);
        $cleanPos     = mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['position'], 'UTF-8'))), 0, 150);
        $cleanEmail   = mb_substr(strtolower(trim(str_replace("\0", '', mb_scrub((string) $data['email'], 'UTF-8')))), 0, 255);
        $cleanPhone   = !empty($data['phone']) ? mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['phone'], 'UTF-8'))), 0, 32) : null;
        $cleanAvatar  = !empty($data['avatar_path']) ? mb_substr(trim(str_replace("\0", '', mb_scrub((string) $data['avatar_path'], 'UTF-8'))), 0, 500) : null;

        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }

        try {
            if ($this->isEmailUsedByOtherActiveUser($cleanEmail, $cleanId)) {
                throw new \RuntimeException('Email tersebut sudah digunakan oleh akun pengguna aktif lain.');
            }

            $stmt = $this->db->prepare(
                "UPDATE civitas SET 
                    department_id = ?,
                    identifier    = ?,
                    name          = ?,
                    type          = ?,
                    department    = ?,
                    position      = ?,
                    email         = ?,
                    phone         = ?,
                    avatar_path   = ?,
                    updated_at    = NOW()
                 WHERE id = ? AND deleted_at IS NULL"
            );

            $ok = $stmt->execute([
                $departmentId,
                $cleanIdent,
                $cleanName,
                $data['type'],
                $cleanDept,
                $cleanPos,
                $cleanEmail,
                $cleanPhone,
                $cleanAvatar,
                $cleanId,
            ]);

            // Sinkronkan nama & email ke akun users aktif yang tertaut (VULN-06)
            $stmtSyncUser = $this->db->prepare(
                "UPDATE users
                 SET name = ?, email = ?, updated_at = NOW()
                 WHERE civitas_id = ? AND deleted_at IS NULL"
            );
            $stmtSyncUser->execute([$cleanName, $cleanEmail, $cleanId]);

            if (array_key_exists('study_program_ids', $data) && is_array($data['study_program_ids'])) {
                $deptModel = new DepartmentsModel();
                $deptModel->syncCivitasStudyPrograms($cleanId, $data['study_program_ids']);
            }

            if ($ownTx) {
                $this->db->commit();
            }

            return $ok;
        } catch (\Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Soft delete data civitas beserta penonaktifan atomik akun login non-admin tertaut (VULN-06)
     */
    public function delete(string $id, int &$deactivatedUsers = 0): bool
    {
        $cleanId          = trim(str_replace("\0", '', mb_scrub($id, 'UTF-8')));
        $deactivatedUsers = 0;

        if ($cleanId === '') {
            return false;
        }

        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }

        try {
            // Kunci baris civitas lebih dulu agar pemeriksaan guard bersifat atomik
            $stmtLock = $this->db->prepare(
                "SELECT id FROM civitas WHERE id = ? AND deleted_at IS NULL FOR NO KEY UPDATE"
            );
            $stmtLock->execute([$cleanId]);
            if (!$stmtLock->fetchColumn()) {
                if ($ownTx) {
                    $this->db->rollBack();
                }
                return false;
            }

            if ($this->hasActiveAdminAccount($cleanId)) {
                throw new \RuntimeException('Data civitas milik akun Administrator aktif tidak dapat dihapus.');
            }

            $activeSigningCount = $this->countActiveSigningAssignments($cleanId);
            if ($activeSigningCount > 0) {
                throw new \RuntimeException(
                    'Data civitas tidak dapat dihapus karena masih terdaftar sebagai penandatangan aktif pada '
                    . $activeSigningCount . ' dokumen yang sedang diproses. Selesaikan atau batalkan dokumen terkait terlebih dahulu.'
                );
            }

            $stmt = $this->db->prepare(
                "UPDATE civitas SET deleted_at = NOW(), updated_at = NOW() WHERE id = ? AND deleted_at IS NULL"
            );
            $stmt->execute([$cleanId]);

            if ($stmt->rowCount() === 0) {
                if ($ownTx) {
                    $this->db->rollBack();
                }
                return false;
            }

            // Ikut nonaktifkan (soft-delete) akun login non-admin yang tertaut pada civitas ini
            $stmtUsers = $this->db->prepare(
                "UPDATE users
                 SET deleted_at = NOW(), updated_at = NOW()
                 WHERE civitas_id = ? AND role <> 'admin' AND deleted_at IS NULL"
            );
            $stmtUsers->execute([$cleanId]);
            $deactivatedUsers = $stmtUsers->rowCount();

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
     * Mencocokkan pasangan NIM/NIP (identifier) dan Email secara presisi (case-insensitive)
     * pada data civitas aktif untuk Pintu Filter 2 Registrasi Mandiri (Task 11).
     */
    public function findForRegistration(string $identifier, string $email): ?array
    {
        $cleanIdentifier = trim(str_replace("\0", '', mb_scrub($identifier, 'UTF-8')));
        $cleanEmail      = trim(str_replace("\0", '', mb_scrub($email, 'UTF-8')));

        if ($cleanIdentifier === '' || $cleanEmail === '') {
            return null;
        }

        $stmt = $this->db->prepare(
            "SELECT * FROM civitas
             WHERE LOWER(identifier) = LOWER(?)
               AND LOWER(email) = LOWER(?)
               AND deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([$cleanIdentifier, $cleanEmail]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Mengambil peta seluruh identifier dan email aktif (lowercase) dalam 1 kueri
     * untuk kebutuhan pratinjau cepat Import CSV Massal (Task 10).
     */
    public function getExistingLookupMap(): array
    {
        $stmt = $this->db->query(
            "SELECT LOWER(identifier) AS identifier_key, LOWER(email) AS email_key
             FROM civitas
             WHERE deleted_at IS NULL"
        );
        $rows = $stmt->fetchAll();

        $identifiers = [];
        $emails      = [];
        foreach ($rows as $r) {
            if (!empty($r['identifier_key'])) {
                $identifiers[$r['identifier_key']] = true;
            }
            if (!empty($r['email_key'])) {
                $emails[$r['email_key']] = true;
            }
        }

        return [
            'identifiers' => $identifiers,
            'emails'      => $emails,
        ];
    }

    /**
     * Menyimpan banyak data civitas sekaligus secara atomik di dalam transaksi database (Task 10).
     * Baris yang duplikat (identifier atau email sudah terdaftar) akan dilewati (skip),
     * sedangkan kegagalan sistem/anomali database akan memicu rollBack() menyeluruh.
     *
     * @param array $rows Daftar baris civitas tervalidasi
     * @return array ['inserted' => int, 'skipped' => int, 'inserted_ids' => array]
     */
    public function bulkImport(array $rows): array
    {
        $inserted    = 0;
        $skipped     = 0;
        $insertedIds = [];

        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $lookup          = $this->getExistingLookupMap();
            $seenIdentifiers = $lookup['identifiers'];
            $seenEmails      = $lookup['emails'];

            $deptModel       = new DepartmentsModel();
            $deptCache       = [];

            $stmt = $this->db->prepare(
                "INSERT INTO civitas (
                    id, department_id, identifier, name, type, department, position, email, phone, avatar_path, created_at, updated_at
                 ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NOW(), NOW()
                 ) ON CONFLICT DO NOTHING"
            );

            foreach ($rows as $row) {
                $identifier = mb_substr(trim(str_replace("\0", '', mb_scrub((string) ($row['identifier'] ?? ''), 'UTF-8'))), 0, 64);
                $name       = mb_substr(trim(str_replace("\0", '', mb_scrub((string) ($row['name'] ?? ''), 'UTF-8'))), 0, 255);
                $type       = strtolower(trim(str_replace("\0", '', mb_scrub((string) ($row['type'] ?? ''), 'UTF-8'))));
                $department = mb_substr(trim(str_replace("\0", '', mb_scrub((string) ($row['department'] ?? ''), 'UTF-8'))), 0, 150);
                $position   = mb_substr(trim(str_replace("\0", '', mb_scrub((string) ($row['position'] ?? ''), 'UTF-8'))), 0, 150);
                $email      = mb_substr(strtolower(trim(str_replace("\0", '', mb_scrub((string) ($row['email'] ?? ''), 'UTF-8')))), 0, 255);
                $phoneRaw   = trim(str_replace("\0", '', mb_scrub((string) ($row['phone'] ?? ''), 'UTF-8')));
                $phone      = ($phoneRaw !== '') ? mb_substr($phoneRaw, 0, 32) : null;

                if (
                    $identifier === '' ||
                    $name === '' ||
                    !in_array($type, ['dosen', 'mahasiswa', 'tendik'], true) ||
                    $department === '' ||
                    $position === '' ||
                    $email === '' ||
                    !filter_var($email, FILTER_VALIDATE_EMAIL)
                ) {
                    $skipped++;
                    continue;
                }

                $idKey    = strtolower($identifier);
                $emailKey = strtolower($email);

                if (isset($seenIdentifiers[$idKey]) || isset($seenEmails[$emailKey])) {
                    $skipped++;
                    continue;
                }

                $deptCacheKey = strtolower($department);
                if (!array_key_exists($deptCacheKey, $deptCache)) {
                    $deptCache[$deptCacheKey] = $deptModel->findDepartmentByText($department);
                }
                $matchedDept  = $deptCache[$deptCacheKey];
                $departmentId = $matchedDept['id'] ?? null;

                $newId = Uuid::uuid4()->toString();
                $stmt->execute([
                    $newId,
                    $departmentId,
                    $identifier,
                    $name,
                    $type,
                    $department,
                    $position,
                    $email,
                    $phone,
                ]);

                if ($stmt->rowCount() > 0) {
                    $inserted++;
                    $insertedIds[]           = $newId;
                    $seenIdentifiers[$idKey] = true;
                    $seenEmails[$emailKey]   = true;
                } else {
                    $skipped++;
                }
            }

            if ($ownTransaction) {
                $this->db->commit();
            }

            return [
                'inserted'     => $inserted,
                'skipped'      => $skipped,
                'inserted_ids' => $insertedIds,
            ];
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
