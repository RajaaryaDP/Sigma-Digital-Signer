<?php

require_once __DIR__ . '/../models/CivitasModel.php';
require_once __DIR__ . '/../models/DepartmentsModel.php';
require_once __DIR__ . '/../models/AuditLogModel.php';
require_once __DIR__ . '/../core/Loader.php';
require_once __DIR__ . '/../core/HttpError.php';

class Civitas
{
    private $civitasModel;
    private $departmentsModel;
    private $auditModel;
    private $load;

    public function __construct()
    {
        // Guard ketat khusus peran Admin
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'admin') {
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Akses ditolak: khusus Administrator.'
            ];
            header('Location: ' . BASE_URL . '/documents');
            exit;
        }

        $this->civitasModel     = new CivitasModel();
        $this->departmentsModel = new DepartmentsModel();
        $this->auditModel       = new AuditLogModel();
        $this->load             = new Loader();
    }

    /**
     * Menampilkan daftar civitas kampus (Dosen, Mahasiswa, Tendik)
     * Dilengkapi fitur pencarian dan filter tab kategori
     */
    public function index()
    {
        $search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
        $type   = isset($_GET['type']) && is_string($_GET['type']) ? trim($_GET['type']) : '';

        $civitasList = $this->civitasModel->getCivitas($search, $type);
        $counts      = $this->civitasModel->countByType();

        $this->load->view('views/civitas/index.php', [
            'title'       => 'Master Data Civitas Kampus — SIGMA',
            'civitasList' => $civitasList,
            'counts'      => $counts,
            'search'      => $search,
            'currentType' => $type,
        ]);
    }

    /**
     * Menampilkan formulir tambah data civitas baru
     */
    public function create()
    {
        $departmentsWithProdi = $this->departmentsModel->getDepartmentsWithStudyPrograms();

        $this->load->view('views/civitas/form.php', [
            'title'                => 'Tambah Civitas Kampus — SIGMA',
            'isEdit'               => false,
            'values'               => [
                'type'              => 'mahasiswa', // default
                'department_id'     => '',
                'study_program_ids' => [],
            ],
            'departmentsWithProdi' => $departmentsWithProdi,
            'errors'               => [],
            'id'                   => null,
        ]);
    }

    /**
     * Memproses penyimpanan data civitas baru (POST)
     */
    public function store()
    {
        $departmentsWithProdi = $this->departmentsModel->getDepartmentsWithStudyPrograms();
        $rawDepartmentId      = isset($_POST['department_id']) && is_string($_POST['department_id']) ? trim($_POST['department_id']) : '';
        $rawProdiIds          = is_array($_POST['study_program_ids'] ?? null) ? $_POST['study_program_ids'] : [];
        $validProdiIds        = $this->departmentsModel->filterValidActiveStudyProgramIds($rawProdiIds);

        $departmentId   = null;
        $departmentText = isset($_POST['department']) && is_string($_POST['department']) ? trim($_POST['department']) : '';
        $selectedDept   = null;

        if ($rawDepartmentId !== '') {
            $selectedDept = $this->departmentsModel->getDepartmentById($rawDepartmentId);
            if ($selectedDept) {
                $departmentId   = $selectedDept['id'];
                // Selaraskan nama jurusan dengan Master Jurusan terpilih agar tidak menyimpan teks lama (BUG-34)
                $departmentText = $selectedDept['name'];
            }
        } elseif (!empty($validProdiIds) && $departmentText === '') {
            $firstProdi = $this->departmentsModel->getStudyProgramById($validProdiIds[0]);
            if ($firstProdi) {
                $departmentId   = $firstProdi['department_id'];
                $departmentText = $firstProdi['department_name'];
            }
        }

        $data = [
            'identifier'        => isset($_POST['identifier']) && is_string($_POST['identifier']) ? trim($_POST['identifier']) : '',
            'name'              => isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '',
            'type'              => isset($_POST['type']) && is_string($_POST['type']) ? trim($_POST['type']) : '',
            'department_id'     => $departmentId,
            'raw_department_id' => $rawDepartmentId,
            'department'        => $departmentText,
            'position'          => isset($_POST['position']) && is_string($_POST['position']) ? trim($_POST['position']) : '',
            'email'             => isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '',
            'phone'             => isset($_POST['phone']) && is_string($_POST['phone']) ? trim($_POST['phone']) : '',
            'study_program_ids' => $validProdiIds,
            'avatar_path'       => null,
        ];

        $errors = $this->validate($data);
        if ($rawDepartmentId !== '' && !$selectedDept) {
            $errors['department_id'] = 'Jurusan yang dipilih tidak valid atau sudah tidak aktif.';
        }

        if (!empty($errors)) {
            $this->load->view('views/civitas/form.php', [
                'title'                => 'Tambah Civitas Kampus — SIGMA',
                'isEdit'               => false,
                'values'               => $data,
                'departmentsWithProdi' => $departmentsWithProdi,
                'errors'               => $errors,
                'id'                   => null,
            ]);
            return;
        }

        try {
            $newId = $this->civitasModel->create($data);

            // Catat mutasi penambahan ke riwayat audit trail
            $this->auditModel->log(
                $_SESSION['user']['id'],
                'civitas.create',
                [
                    'civitas_id'        => $newId,
                    'identifier'        => $data['identifier'],
                    'name'              => $data['name'],
                    'type'              => $data['type'],
                    'department_id'     => $data['department_id'],
                    'department'        => $data['department'],
                    'study_program_ids' => $data['study_program_ids'],
                ]
            );

            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => 'Data civitas "' . $data['name'] . '" berhasil ditambahkan.'
            ];
        } catch (\Throwable $e) {
            error_log('[Civitas::store] ' . $e->getMessage());
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Gagal menyimpan data. Pastikan NIM/NIP dan email belum terdaftar.'
            ];
        }

        header('Location: ' . BASE_URL . '/civitas');
        exit;
    }

    /**
     * Menampilkan formulir edit data civitas
     */
    public function edit(string $id)
    {
        $civitas = $this->civitasModel->getById($id);

        if (!$civitas) {
            sigma_render_404(
                'Data civitas tidak ditemukan.',
                false,
                BASE_URL . '/civitas',
                'Kembali ke Master Civitas'
            );
        }

        $departmentsWithProdi = $this->departmentsModel->getDepartmentsWithStudyPrograms();

        $this->load->view('views/civitas/form.php', [
            'title'                => 'Ubah Data Civitas — SIGMA',
            'isEdit'               => true,
            'values'               => $civitas,
            'departmentsWithProdi' => $departmentsWithProdi,
            'errors'               => [],
            'id'                   => $id,
        ]);
    }

    /**
     * Memproses pembaruan data civitas (POST)
     */
    public function update(string $id)
    {
        $civitas = $this->civitasModel->getById($id);

        if (!$civitas) {
            sigma_render_404(
                'Data civitas tidak ditemukan.',
                false,
                BASE_URL . '/civitas',
                'Kembali ke Master Civitas'
            );
        }

        $departmentsWithProdi = $this->departmentsModel->getDepartmentsWithStudyPrograms();
        $rawDepartmentId      = isset($_POST['department_id']) && is_string($_POST['department_id']) ? trim($_POST['department_id']) : '';
        $rawProdiIds          = is_array($_POST['study_program_ids'] ?? null) ? $_POST['study_program_ids'] : [];
        $validProdiIds        = $this->departmentsModel->filterValidActiveStudyProgramIds($rawProdiIds);

        $departmentId   = null;
        $departmentText = isset($_POST['department']) && is_string($_POST['department']) ? trim($_POST['department']) : '';
        $selectedDept   = null;

        if ($rawDepartmentId !== '') {
            $selectedDept = $this->departmentsModel->getDepartmentById($rawDepartmentId);
            if ($selectedDept) {
                $departmentId   = $selectedDept['id'];
                // Selaraskan nama jurusan dengan Master Jurusan terpilih agar tidak menyimpan teks lama (BUG-34)
                $departmentText = $selectedDept['name'];
            }
        } elseif (!empty($validProdiIds) && $departmentText === '') {
            $firstProdi = $this->departmentsModel->getStudyProgramById($validProdiIds[0]);
            if ($firstProdi) {
                $departmentId   = $firstProdi['department_id'];
                $departmentText = $firstProdi['department_name'];
            }
        }

        $data = [
            'identifier'        => isset($_POST['identifier']) && is_string($_POST['identifier']) ? trim($_POST['identifier']) : '',
            'name'              => isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '',
            'type'              => isset($_POST['type']) && is_string($_POST['type']) ? trim($_POST['type']) : '',
            'department_id'     => $departmentId,
            'raw_department_id' => $rawDepartmentId,
            'department'        => $departmentText,
            'position'          => isset($_POST['position']) && is_string($_POST['position']) ? trim($_POST['position']) : '',
            'email'             => isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '',
            'phone'             => isset($_POST['phone']) && is_string($_POST['phone']) ? trim($_POST['phone']) : '',
            'study_program_ids' => $validProdiIds,
            'avatar_path'       => $civitas['avatar_path'],
        ];

        $errors = $this->validate($data, $id);
        if ($rawDepartmentId !== '' && !$selectedDept) {
            $errors['department_id'] = 'Jurusan yang dipilih tidak valid atau sudah tidak aktif.';
        }

        if (!empty($errors)) {
            $this->load->view('views/civitas/form.php', [
                'title'                => 'Ubah Data Civitas — SIGMA',
                'isEdit'               => true,
                'values'               => $data,
                'departmentsWithProdi' => $departmentsWithProdi,
                'errors'               => $errors,
                'id'                   => $id,
            ]);
            return;
        }

        try {
            $this->civitasModel->update($id, $data);

            // Catat mutasi perubahan ke riwayat audit trail
            $this->auditModel->log(
                $_SESSION['user']['id'],
                'civitas.update',
                [
                    'civitas_id'        => $id,
                    'identifier'        => $data['identifier'],
                    'name'              => $data['name'],
                    'type'              => $data['type'],
                    'department_id'     => $data['department_id'],
                    'study_program_ids' => $data['study_program_ids'],
                ]
            );

            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => 'Data civitas "' . $data['name'] . '" berhasil diperbarui.'
            ];
        } catch (\Throwable $e) {
            error_log('[Civitas::update] ' . $e->getMessage());
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Gagal memperbarui data civitas.'
            ];
        }

        header('Location: ' . BASE_URL . '/civitas');
        exit;
    }

    /**
     * Memproses penghapusan data civitas (soft delete) (POST)
     */
    public function delete(string $id)
    {
        $civitas = $this->civitasModel->getById($id);

        if (!$civitas) {
            sigma_render_404(
                'Data civitas tidak ditemukan.',
                false,
                BASE_URL . '/civitas',
                'Kembali ke Master Civitas'
            );
        }

        if ($this->civitasModel->hasActiveAdminAccount($id)) {
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Data civitas milik akun Administrator aktif tidak dapat dihapus.'
            ];
            header('Location: ' . BASE_URL . '/civitas');
            exit;
        }

        // Guard BUG-30: Cegah deadlock dokumen jika civitas masih memegang antrean tanda tangan aktif
        $activeAssignments = $this->civitasModel->getActiveSigningAssignments($id, 3);
        if (($activeAssignments['count'] ?? 0) > 0) {
            $activeCount  = (int) $activeAssignments['count'];
            $sampleTitles = [];
            foreach ($activeAssignments['documents'] as $activeDoc) {
                $docTitle = trim((string) ($activeDoc['title'] ?? ''));
                if ($docTitle !== '') {
                    $sampleTitles[] = '"' . $docTitle . '"';
                }
            }
            $titleSuffix = '';
            if (!empty($sampleTitles)) {
                $titleSuffix = ' (' . implode(', ', $sampleTitles)
                    . ($activeCount > count($sampleTitles) ? ', dan ' . ($activeCount - count($sampleTitles)) . ' lainnya' : '')
                    . ')';
            }

            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Data civitas "' . $civitas['name'] . '" tidak dapat dihapus karena masih terdaftar sebagai penandatangan pada '
                    . $activeCount . ' dokumen aktif' . $titleSuffix
                    . '. Selesaikan atau batalkan proses penandatanganan dokumen terkait terlebih dahulu.'
            ];
            header('Location: ' . BASE_URL . '/civitas');
            exit;
        }

        try {
            $deactivatedUsers = 0;
            $this->civitasModel->delete($id, $deactivatedUsers);

            // Catat mutasi penghapusan ke audit trail
            $this->auditModel->log(
                $_SESSION['user']['id'],
                'civitas.delete',
                [
                    'civitas_id'              => $id,
                    'identifier'              => $civitas['identifier'],
                    'name'                    => $civitas['name'],
                    'deactivated_users_count' => $deactivatedUsers,
                ]
            );

            $suffix = $deactivatedUsers > 0
                ? ' beserta ' . $deactivatedUsers . ' akun login terkait telah dinonaktifkan.'
                : ' telah dihapus.';

            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => 'Data civitas "' . $civitas['name'] . '" (' . $civitas['identifier'] . ')' . $suffix
            ];
        } catch (\RuntimeException $e) {
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => $e->getMessage()
            ];
        } catch (\Throwable $e) {
            error_log('[Civitas::delete] ' . $e->getMessage());
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Gagal menghapus data civitas.'
            ];
        }

        header('Location: ' . BASE_URL . '/civitas');
        exit;
    }

    /**
     * Validasi input formulir civitas
     */
    private function validate(array $data, ?string $excludeId = null): array
    {
        $errors = [];

        // 1. Validasi Identifier (NIM / NIP) — VARCHAR(64), batas bisnis 50 karakter
        if (empty($data['identifier'])) {
            $errors['identifier'] = 'Nomor identitas (NIM/NIP) wajib diisi.';
        } elseif (mb_strlen($data['identifier']) > 50) {
            $errors['identifier'] = 'Panjang NIM/NIP maksimal 50 karakter.';
        } else {
            $existing = $this->civitasModel->getByIdentifier($data['identifier'], $excludeId);
            if ($existing) {
                $errors['identifier'] = 'NIM/NIP "' . $data['identifier'] . '" sudah terdaftar pada civitas lain.';
            }
        }

        // 2. Validasi Nama Lengkap — VARCHAR(255)
        if (empty($data['name'])) {
            $errors['name'] = 'Nama lengkap beserta gelar resmi wajib diisi.';
        } elseif (mb_strlen($data['name']) > 255) {
            $errors['name'] = 'Panjang nama maksimal 255 karakter.';
        }

        // 3. Validasi Kategori Civitas
        if (empty($data['type']) || !in_array($data['type'], ['dosen', 'mahasiswa', 'tendik'], true)) {
            $errors['type'] = 'Pilih kategori civitas yang valid (Dosen, Mahasiswa, atau Tenaga Kependidikan).';
        }

        // 4. Validasi Jurusan / Unit Kerja — VARCHAR(150)
        if (empty($data['department'])) {
            $errors['department'] = 'Jurusan / Program Studi / Unit Kerja wajib diisi.';
        } elseif (mb_strlen($data['department']) > 150) {
            $errors['department'] = 'Panjang Jurusan / Unit Kerja maksimal 150 karakter.';
        }

        // 5. Validasi Jabatan Resmi — VARCHAR(150)
        if (empty($data['position'])) {
            $errors['position'] = 'Jabatan / peran resmi wajib diisi (contoh: Mahasiswa Aktif, Dosen Pembimbing, Ketua Jurusan).';
        } elseif (mb_strlen($data['position']) > 150) {
            $errors['position'] = 'Panjang jabatan / peran resmi maksimal 150 karakter.';
        }

        // 6. Validasi Email Civitas — VARCHAR(255)
        if (empty($data['email'])) {
            $errors['email'] = 'Alamat email wajib diisi.';
        } elseif (mb_strlen($data['email']) > 255) {
            $errors['email'] = 'Panjang alamat email maksimal 255 karakter.';
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid.';
        } else {
            $validTypeForDomain = in_array($data['type'] ?? '', ['dosen', 'mahasiswa', 'tendik'], true)
                ? (string) $data['type']
                : null;
            $domainErr = CivitasModel::validateEmailDomain($data['email'], $validTypeForDomain);
            if ($domainErr !== null) {
                $errors['email'] = $domainErr;
            } else {
                $existingEmail = $this->civitasModel->getByEmail($data['email'], $excludeId);
                if ($existingEmail) {
                    $errors['email'] = 'Email "' . $data['email'] . '" sudah digunakan oleh civitas lain.';
                } elseif ($this->civitasModel->isEmailUsedByOtherActiveUser($data['email'], $excludeId)) {
                    $errors['email'] = 'Email "' . $data['email'] . '" sudah digunakan oleh akun pengguna aktif lain.';
                }
            }
        }

        // 7. Validasi Nomor Telepon — VARCHAR(32)
        if (!empty($data['phone']) && mb_strlen($data['phone']) > 32) {
            $errors['phone'] = 'Panjang nomor telepon maksimal 32 karakter.';
        }

        // 8. Validasi Relasi Jurusan–Prodi & Batas Jumlah Prodi per Kategori Civitas (BUG-34)
        $selectedProdiIds = is_array($data['study_program_ids'] ?? null) ? $data['study_program_ids'] : [];
        if (!empty($selectedProdiIds)) {
            if (($data['type'] ?? '') === 'mahasiswa' && count($selectedProdiIds) > 1) {
                $errors['study_program_ids'] = 'Mahasiswa hanya dapat terdaftar pada maksimal 1 Program Studi.';
            } elseif (!empty($data['department_id'])) {
                $selectedProdiRows = $this->departmentsModel->getStudyProgramsByIds($selectedProdiIds);
                foreach ($selectedProdiRows as $spRow) {
                    if ((string) ($spRow['department_id'] ?? '') !== (string) $data['department_id']) {
                        $errors['study_program_ids'] = 'Program Studi yang dipilih harus berada di bawah Master Jurusan yang dipilih.';
                        break;
                    }
                }
            }
        }

        return $errors;
    }
}
