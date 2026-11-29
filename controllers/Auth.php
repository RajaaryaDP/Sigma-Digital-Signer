<?php

require_once __DIR__ . '/../models/UsersModel.php';
require_once __DIR__ . '/../models/CivitasModel.php';
require_once __DIR__ . '/../models/AuditLogModel.php';
require_once __DIR__ . '/../core/Loader.php';
require_once __DIR__ . '/../core/Csrf.php';
require_once __DIR__ . '/../core/RateLimiter.php';
require_once __DIR__ . '/../core/SsoClient.php';

class Auth
{
    /** Masa berlaku kode CAPTCHA di sesi (5 menit) — VULN-10 */
    private const CAPTCHA_TTL_SECONDS = 300;

    private $userModel;
    private $civitasModel;
    private $auditModel;
    private $ssoClient;
    private $load;

    public function __construct()
    {
        $this->userModel    = new UsersModel();
        $this->civitasModel = new CivitasModel();
        $this->auditModel   = new AuditLogModel();
        $this->ssoClient    = new SsoClient();
        $this->load         = new Loader();
    }

    /**
     * Helper terpusat untuk merender halaman login lengkap dengan status konfigurasi SSO.
     */
    private function renderLoginView(array $errors = [], array $old = []): void
    {
        $this->load->view('views/auth/login.php', [
            'errors'          => $errors,
            'old'             => $old,
            'ssoEnabled'      => $this->ssoClient->isEnabled(),
            'ssoProviderName' => $this->ssoClient->getProviderName(),
        ]);
    }

    /**
     * Menampilkan formulir login (GET) atau memproses kredensial pengguna (POST)
     */
    public function login()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email    = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
            $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
            $captcha  = isset($_POST['captcha']) && is_string($_POST['captcha']) ? strtoupper(trim($_POST['captcha'])) : '';
            $errors   = [];

            // Guard Rate Limiting Login (VULN-10): hentikan brute-force sebelum query DB / password_verify
            $rateCheck = RateLimiter::check('login');
            if (!$rateCheck['allowed']) {
                $this->clearCaptcha('login');
                $retryAfter = (int) $rateCheck['retry_after'];

                $this->auditModel->log(
                    null,
                    'user.login_rate_limited',
                    [
                        'attempted_email' => mb_substr($email, 0, 255),
                        'reason'          => $rateCheck['reason'],
                        'retry_after'     => $retryAfter,
                    ]
                );

                http_response_code(429);
                header('Retry-After: ' . $retryAfter);
                $errors['general'] = 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . $retryAfter . ' detik sebelum mencoba kembali.';
                $this->renderLoginView($errors, ['email' => $email]);
                return;
            }

            // Selalu konsumsi & reset kode CAPTCHA pada setiap permintaan POST (gagal maupun sukses — VULN-10)
            $captchaStatus = $this->consumeCaptcha('login', $captcha);

            if (empty($email)) {
                $errors['email'] = 'Email institusi wajib diisi.';
            }
            if (empty($password)) {
                $errors['password'] = 'Password wajib diisi.';
            }

            if ($captchaStatus === 'empty') {
                $errors['captcha'] = 'Kode captcha wajib diisi.';
            } elseif ($captchaStatus === 'expired') {
                $errors['captcha'] = 'Kode captcha telah kedaluwarsa. Silakan masukkan kode captcha yang baru.';
            } elseif ($captchaStatus !== 'valid') {
                $errors['captcha'] = 'Kode captcha yang Anda masukkan salah.';
            }

            if (!empty($errors)) {
                if ($captchaStatus !== 'valid') {
                    $rlResult = RateLimiter::recordFailure('login');
                    if (!$rlResult['allowed']) {
                        http_response_code(429);
                        header('Retry-After: ' . (int) $rlResult['retry_after']);
                        $errors['general'] = 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . (int) $rlResult['retry_after'] . ' detik sebelum mencoba kembali.';
                    }
                }
                $this->renderLoginView($errors, ['email' => $email]);
                return;
            }

            $user = $this->userModel->getByEmail($email);

            if (!$user || !password_verify($password, $user['password'])) {
                $rlResult = RateLimiter::recordFailure('login');

                // Catat kegagalan login ke audit trail
                $this->auditModel->log(
                    $user['id'] ?? null,
                    'user.login_failed',
                    ['attempted_email' => mb_substr($email, 0, 255)]
                );

                if (!$rlResult['allowed']) {
                    http_response_code(429);
                    header('Retry-After: ' . (int) $rlResult['retry_after']);
                    $errors['general'] = 'Email atau password tidak sesuai. Terlalu banyak percobaan gagal — silakan tunggu ' . (int) $rlResult['retry_after'] . ' detik sebelum mencoba kembali.';
                } elseif ($user && !empty($user['civitas_sso_uid']) && ($user['role'] ?? '') !== 'admin' && $this->ssoClient->isEnabled()) {
                    $errors['general'] = 'Akun civitas kampus ini terhubung dengan ' . $this->ssoClient->getProviderName() . '. Silakan masuk menggunakan tombol Masuk dengan SSO di atas.';
                } else {
                    $errors['general'] = 'Email atau password yang Anda masukkan tidak sesuai.';
                }
                $this->renderLoginView($errors, ['email' => $email]);
                return;
            }

            // Guard VULN-06: akun non-admin wajib tertaut ke data civitas yang masih aktif
            if (!UsersModel::isEligibleForActiveSession($user)) {
                RateLimiter::recordFailure('login');
                $this->auditModel->log(
                    $user['id'],
                    'user.login_blocked_inactive_civitas',
                    [
                        'attempted_email' => mb_substr($email, 0, 255),
                        'civitas_id'      => $user['civitas_id'] ?? null,
                    ]
                );

                $errors['general'] = 'Akun Anda tidak dapat digunakan karena data civitas terkait sudah tidak aktif. Hubungi Administrator.';
                $this->renderLoginView($errors, ['email' => $email]);
                return;
            }

            // Bersihkan pembatas percobaan sesi setelah kredensial terverifikasi
            RateLimiter::clearSession('login');

            // Anti Session Fixation (VULN-05): regenerasi ID sesi & bersihkan state pra-login
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION = [];

            // Rotasi token CSRF pada transisi autentikasi login (VULN-04)
            Csrf::rotate();

            // Simpan data kredensial dan profil civitas ke dalam sesi
            $_SESSION['user'] = [
                'id'                 => $user['id'],
                'civitas_id'         => $user['civitas_id'],
                'name'               => $user['name'],
                'email'              => $user['email'],
                'role'               => $user['role'], // 'admin' atau 'user'
                'avatar_path'        => $user['avatar_path'],
                'identifier'         => $user['civitas_identifier'] ?? null,
                'civitas_name'       => $user['civitas_name'] ?? $user['name'],
                'civitas_type'       => $user['civitas_type'] ?? null, // 'dosen', 'mahasiswa', 'tendik'
                'department'         => $user['civitas_department'] ?? null,
                'position'           => $user['civitas_position'] ?? null,
                'phone'              => $user['civitas_phone'] ?? null,
            ];
            $_SESSION['auth_via_sso'] = false;

            // Catat keberhasilan login ke audit trail
            $this->auditModel->log(
                $user['id'],
                'user.login',
                [
                    'role'       => $user['role'],
                    'identifier' => $user['civitas_identifier'] ?? null,
                    'method'     => 'local',
                ]
            );

            // Berikan flash message selamat datang (plain text; HTML escaping ditangani view header.php — VULN-11)
            $_SESSION['flash'] = [
                'type'    => 'success',
                'message' => 'Selamat datang kembali, ' . $user['name'] . '!'
            ];

            header('Location: ' . BASE_URL . '/documents');
            exit;
        }

        // Tampilan formulir login (GET)
        $this->renderLoginView();
    }

    /**
     * Memulai alur autentikasi OAuth 2.0 / OIDC menuju Portal SSO Kampus (GET /auth/sso).
     * Dilengkapi cek keterjangkauan cepat (RISK-01) agar SIGMA tidak hang bila server SSO mati.
     */
    public function sso()
    {
        if (!$this->ssoClient->isEnabled()) {
            $_SESSION['flash'] = [
                'type'    => 'warning',
                'message' => 'Integrasi SSO sedang dinonaktifkan pada konfigurasi sistem. Silakan gunakan formulir login lokal.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        if (!$this->ssoClient->isReachable()) {
            $_SESSION['flash'] = [
                'type'    => 'warning',
                'message' => 'Layanan ' . $this->ssoClient->getProviderName() . ' sedang tidak dapat dijangkau. Pastikan server Portal SSO sudah aktif atau gunakan login lokal.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        try {
            $forcePrompt  = strtolower(trim((string) ($_GET['prompt'] ?? ''))) === 'login';
            $authorizeUrl = $this->ssoClient->createAuthorizationUrl($forcePrompt);
            header('Location: ' . $authorizeUrl, true, 302);
            exit;
        } catch (\Throwable $e) {
            error_log('[Auth::sso] ' . $e->getMessage());
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Gagal menyiapkan permintaan login SSO. Silakan coba kembali.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }
    }

    /**
     * Menerima callback OAuth 2.0 dari Portal SSO (GET /auth/callback):
     *  1. Validasi state anti Login CSRF (RISK-03)
     *  2. Tukar authorization code -> Bearer token -> profil ternormalisasi (SsoClient)
     *  3. Sinkronisasi 2-lapis Civitas (JIT Auto-Sync + Local Override Preserved + Guard VULN-06)
     *  4. Sinkronisasi/Auto-Provisioning Users (role dikunci 'user' untuk akun baru — RISK-05)
     *  5. Regenerasi sesi + rotasi CSRF + arahkan ke Dashboard
     */
    public function callback()
    {
        if (!$this->ssoClient->isEnabled()) {
            $_SESSION['flash'] = [
                'type'    => 'warning',
                'message' => 'Integrasi SSO sedang dinonaktifkan.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        if (!empty($_GET['error'])) {
            $errCode = mb_substr(trim((string) $_GET['error']), 0, 64);
            $this->auditModel->log(null, 'user.sso_callback_error', ['error' => $errCode]);
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Autentikasi SSO dibatalkan atau ditolak oleh Portal SSO (' . $errCode . ').',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        $code  = isset($_GET['code']) && is_string($_GET['code']) ? trim($_GET['code']) : '';
        $state = isset($_GET['state']) && is_string($_GET['state']) ? trim($_GET['state']) : '';

        if (!$this->ssoClient->consumeAndVerifyState($state)) {
            $this->auditModel->log(null, 'user.sso_state_mismatch');
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Token pengaman sesi SSO (state) tidak valid atau telah kedaluwarsa. Silakan ulangi login SSO.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        try {
            $profile = $this->ssoClient->authenticateFromCode($code);
        } catch (SsoException $e) {
            $this->auditModel->log(null, 'user.sso_exchange_failed', [
                'unreachable' => $e->isUnreachable(),
                'reason'      => mb_substr($e->getMessage(), 0, 200),
            ]);
            $_SESSION['flash'] = [
                'type'    => $e->isUnreachable() ? 'warning' : 'danger',
                'message' => $e->getMessage(),
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        } catch (\Throwable $e) {
            error_log('[Auth::callback] Unexpected SSO error: ' . $e->getMessage());
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Terjadi kendala saat memverifikasi identitas dari Portal SSO.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        // Langkah 3: Pencocokan & Auto-Sync Civitas (menjaga Local Override Admin & blokir deleted_at)
        try {
            $civitasResult = $this->civitasModel->findOrSyncFromSso($profile, true);
        } catch (\Throwable $e) {
            error_log('[Auth::callback civitas sync] ' . $e->getMessage());
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Gagal menyinkronkan biodata civitas dari Portal SSO ke SIGMA.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        $civitasStatus = $civitasResult['status'] ?? 'error';
        if ($civitasStatus === 'blocked_inactive') {
            $this->auditModel->log(null, 'user.sso_blocked_inactive_civitas', [
                'identifier' => $profile['identifier'],
                'sso_uid'    => $profile['sso_uid'],
            ]);
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Akses ditolak: Data civitas Anda telah dinonaktifkan oleh Administrator SIGMA. Silakan hubungi Administrator.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        if ($civitasStatus === 'blocked_admin_rebind') {
            $this->auditModel->log(null, 'user.sso_blocked_admin_rebind', [
                'identifier' => $profile['identifier'],
                'sso_uid'    => $profile['sso_uid'],
            ]);
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Pengikatan ulang otomatis untuk akun Administrator ditolak demi keamanan. Silakan masuk melalui login lokal Administrator.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        if (!in_array($civitasStatus, ['existing', 'created'], true) || empty($civitasResult['civitas'])) {
            $this->auditModel->log(null, 'user.sso_civitas_conflict', [
                'status'     => $civitasStatus,
                'identifier' => $profile['identifier'],
                'email'      => $profile['email'],
            ]);
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Gagal memetakan akun SSO karena alamat email sudah terdaftar pada identitas civitas lain. Hubungi Administrator.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        $civitas = $civitasResult['civitas'];

        // Langkah 4: Temukan atau buat akun login SIGMA (role terkunci 'user' bagi akun baru — RISK-05)
        try {
            $userResult = $this->userModel->findOrCreateForSsoCivitas($civitas);
        } catch (\Throwable $e) {
            error_log('[Auth::callback user sync] ' . $e->getMessage());
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Gagal menyiapkan akun sesi pengguna SIGMA.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        $user = $userResult['user'] ?? null;
        if (!in_array($userResult['status'] ?? '', ['existing', 'created'], true) || !UsersModel::isEligibleForActiveSession($user)) {
            $this->auditModel->log($user['id'] ?? null, 'user.sso_blocked_inactive_user', [
                'status'     => $userResult['status'] ?? 'ineligible',
                'civitas_id' => $civitas['id'],
            ]);
            $_SESSION['flash'] = [
                'type'    => 'danger',
                'message' => 'Akun pengguna Anda sedang tidak aktif di SIGMA. Hubungi Administrator.',
            ];
            header('Location: ' . BASE_URL . '/auth');
            exit;
        }

        // Langkah 5: Anti Session Fixation + Rotasi CSRF + Aktifkan Sesi
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION = [];
        Csrf::rotate();

        $_SESSION['user'] = [
            'id'           => $user['id'],
            'civitas_id'   => $user['civitas_id'],
            'name'         => $user['name'],
            'email'        => $user['email'],
            'role'         => $user['role'],
            'avatar_path'  => $user['avatar_path'],
            'identifier'   => $user['civitas_identifier'] ?? $civitas['identifier'],
            'civitas_name' => $user['civitas_name'] ?? $civitas['name'],
            'civitas_type' => $user['civitas_type'] ?? $civitas['type'],
            'department'   => $user['civitas_department'] ?? $civitas['department'],
            'position'     => $user['civitas_position'] ?? $civitas['position'],
            'phone'        => $user['civitas_phone'] ?? $civitas['phone'],
        ];
        $_SESSION['auth_via_sso'] = true;

        $isFirstAutoSync = ($civitasStatus === 'created' || ($userResult['status'] ?? '') === 'created');
        $this->auditModel->log(
            $user['id'],
            'user.sso_login',
            [
                'role'                    => $user['role'],
                'identifier'              => $civitas['identifier'],
                'sso_uid'                 => $profile['sso_uid'],
                'auto_provisioned_civitas'=> ($civitasStatus === 'created'),
                'auto_provisioned_user'   => (($userResult['status'] ?? '') === 'created'),
                'rebound_sso_uid'         => !empty($civitasResult['rebound']),
            ]
        );

        $_SESSION['flash'] = [
            'type'    => 'success',
            'message' => $isFirstAutoSync
                ? 'Selamat datang, ' . $user['name'] . '! Identitas civitas Anda telah otomatis tersinkronisasi dari ' . $this->ssoClient->getProviderName() . '.'
                : 'Selamat datang kembali, ' . $user['name'] . ' (Masuk via SSO Kampus)!',
        ];

        header('Location: ' . BASE_URL . '/documents');
        exit;
    }

    /**
     * Menampilkan formulir registrasi mandiri (GET) atau memproses aktivasi akun civitas (POST)
     * Dilengkapi 4 Pintu Filter Keamanan (Task 11):
     *  1. Validasi Domain Email Diizinkan (@stu.pnj.ac.id, @pnj.ac.id, @gmail.com, @sigma.local)
     *  2. Whitelist Match Gate (Pencocokan Ganda NIM/NIP + Email terhadap Master Data Civitas)
     *  3. Anti-Impersonation Lock (Nama, Kategori, Jurusan, Jabatan, & Peran dikunci dari Master Civitas)
     *  4. Proteksi Akun Ganda (Menolak jika civitas_id atau email sudah terdaftar di tabel users)
     */
    public function register()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $identifier      = isset($_POST['identifier']) && is_string($_POST['identifier']) ? trim($_POST['identifier']) : '';
            $name            = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
            $email           = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
            $password        = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
            $passwordConfirm = isset($_POST['password_confirm']) && is_string($_POST['password_confirm']) ? $_POST['password_confirm'] : '';
            $captcha         = isset($_POST['captcha']) && is_string($_POST['captcha']) ? strtoupper(trim($_POST['captcha'])) : '';

            $errors = [];
            $old    = [
                'identifier' => $identifier,
                'name'       => $name,
                'email'      => $email,
            ];

            // Guard Rate Limiting Registrasi (VULN-10): cegah enumerasi (NIM/NIP, email) civitas
            $rateCheck = RateLimiter::check('register');
            if (!$rateCheck['allowed']) {
                $this->clearCaptcha('register');
                $retryAfter = (int) $rateCheck['retry_after'];

                $this->auditModel->log(
                    null,
                    'user.register_rate_limited',
                    [
                        'attempted_identifier' => mb_substr($identifier, 0, 64),
                        'attempted_email'      => mb_substr($email, 0, 255),
                        'reason'               => $rateCheck['reason'],
                        'retry_after'          => $retryAfter,
                    ]
                );

                http_response_code(429);
                header('Retry-After: ' . $retryAfter);
                $errors['general'] = 'Terlalu banyak percobaan registrasi yang gagal. Silakan tunggu ' . $retryAfter . ' detik sebelum mencoba kembali.';
                $this->load->view('views/auth/register.php', [
                    'errors' => $errors,
                    'old'    => $old,
                ]);
                return;
            }

            // Selalu konsumsi & reset CAPTCHA registrasi pada setiap POST (VULN-10)
            $captchaStatus = $this->consumeCaptcha('register', $captcha);
            if ($captchaStatus === 'empty') {
                $errors['captcha'] = 'Kode captcha wajib diisi.';
            } elseif ($captchaStatus === 'expired') {
                $errors['captcha'] = 'Kode captcha telah kedaluwarsa. Silakan masukkan kode captcha yang baru.';
            } elseif ($captchaStatus !== 'valid') {
                $errors['captcha'] = 'Kode captcha yang Anda masukkan salah.';
            }

            // Validasi NIM / NIP
            if ($identifier === '') {
                $errors['identifier'] = 'Nomor identitas (NIM / NIP) wajib diisi.';
            } elseif (mb_strlen($identifier) > 50) {
                $errors['identifier'] = 'Panjang NIM / NIP maksimal 50 karakter.';
            }

            // Validasi Nama Lengkap
            if ($name === '') {
                $errors['name'] = 'Nama lengkap wajib diisi.';
            } elseif (mb_strlen($name) > 255) {
                $errors['name'] = 'Panjang nama lengkap maksimal 255 karakter.';
            }

            // Pintu Filter 1: Validasi Format & Domain Email yang Diizinkan
            if ($email === '') {
                $errors['email'] = 'Alamat email wajib diisi.';
            } elseif (mb_strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Format alamat email tidak valid.';
            } else {
                $domainErr = CivitasModel::validateEmailDomain($email);
                if ($domainErr !== null) {
                    $errors['email'] = $domainErr;
                }
            }

            // Validasi Keamanan Kata Sandi (Minimal 8 Karakter & Konfirmasi)
            if ($password === '') {
                $errors['password'] = 'Password wajib diisi.';
            } elseif (mb_strlen($password) < 8) {
                $errors['password'] = 'Password wajib terdiri dari minimal 8 karakter.';
            } elseif (mb_strlen($password) > 72) {
                $errors['password'] = 'Password maksimal 72 karakter.';
            }

            if ($passwordConfirm === '') {
                $errors['password_confirm'] = 'Konfirmasi password wajib diisi.';
            } elseif ($password !== $passwordConfirm) {
                $errors['password_confirm'] = 'Konfirmasi password tidak cocok dengan password yang Anda masukkan.';
            }

            // Jika CAPTCHA atau validasi dasar gagal, hentikan SEBELUM menyentuh Master Data Civitas (anti enumerasi)
            if (!empty($errors)) {
                if ($captchaStatus !== 'valid') {
                    $rlResult = RateLimiter::recordFailure('register');
                    if (!$rlResult['allowed']) {
                        http_response_code(429);
                        header('Retry-After: ' . (int) $rlResult['retry_after']);
                        $errors['general'] = 'Terlalu banyak percobaan registrasi yang gagal. Silakan tunggu ' . (int) $rlResult['retry_after'] . ' detik sebelum mencoba kembali.';
                    }
                }
                $this->load->view('views/auth/register.php', [
                    'errors' => $errors,
                    'old'    => $old,
                ]);
                return;
            }

            // Pintu Filter 2: Pencocokan Ganda terhadap Master Data Civitas (Whitelist Match Gate)
            $matchedCivitas = $this->civitasModel->findForRegistration($identifier, $email);
            $recordThrottle = false;

            if (!$matchedCivitas) {
                $recordThrottle = true;
                $this->auditModel->log(
                    null,
                    'user.register_failed',
                    [
                        'reason'               => 'civitas_mismatch',
                        'attempted_identifier' => mb_substr($identifier, 0, 64),
                        'attempted_email'      => mb_substr($email, 0, 255),
                    ]
                );

                $errors['general'] = 'Verifikasi gagal: Kombinasi NIM/NIP dan Email tidak ditemukan atau tidak cocok pada Master Data Civitas Kampus. Pastikan NIM/NIP dan Email sesuai dengan data yang terdaftar di Admin.';
            } elseif (!empty($matchedCivitas['sso_uid']) && $this->ssoClient->isEnabled()) {
                // Guard Pemisahan Jalur (RISK-07): Civitas internal terhubung SSO tidak perlu registrasi password lokal
                $recordThrottle = true;
                $this->auditModel->log(
                    null,
                    'user.register_blocked_sso_civitas',
                    [
                        'civitas_id' => $matchedCivitas['id'],
                        'identifier' => $matchedCivitas['identifier'],
                    ]
                );
                $errors['general'] = 'Identitas Civitas Kampus PNJ ini sudah terhubung dengan ' . $this->ssoClient->getProviderName() . ' dan tidak memerlukan registrasi manual. Silakan langsung masuk melalui tombol Masuk dengan SSO di halaman Login.';
            } else {
                // Validasi kesesuaian domain kampus dengan kategori civitas (@gmail.com & @sigma.local bebas semua kategori)
                $typeDomainErr = CivitasModel::validateEmailDomain($email, (string) ($matchedCivitas['type'] ?? ''));
                if ($typeDomainErr !== null) {
                    $recordThrottle  = true;
                    $errors['email'] = $typeDomainErr;
                }
            }

            // Pintu Filter 4: Proteksi Akun Ganda (Cek berdasarkan civitas_id maupun email)
            if (empty($errors) && $matchedCivitas) {
                $existingByCivitas = $this->userModel->getByCivitasId($matchedCivitas['id']);
                $existingByEmail   = $this->userModel->getByEmail($matchedCivitas['email']);

                if ($existingByCivitas || $existingByEmail) {
                    $recordThrottle    = true;
                    $errors['general'] = 'Akun untuk NIM/NIP atau Email civitas ini sudah terdaftar dan aktif di sistem. Silakan langsung masuk melalui halaman Login.';
                }
            }

            if (!empty($errors)) {
                if ($recordThrottle) {
                    $rlResult = RateLimiter::recordFailure('register');
                    if (!$rlResult['allowed']) {
                        http_response_code(429);
                        header('Retry-After: ' . (int) $rlResult['retry_after']);
                        $errors['general'] = ($errors['general'] ?? 'Verifikasi registrasi gagal.')
                            . ' Terlalu banyak percobaan gagal — silakan tunggu ' . (int) $rlResult['retry_after'] . ' detik sebelum mencoba kembali.';
                    }
                }
                $this->load->view('views/auth/register.php', [
                    'errors' => $errors,
                    'old'    => $old,
                ]);
                return;
            }

            // Pintu Filter 3: Proteksi Anti-Impersonasi (Kunci Nama, Email, Peran, & Identitas dari Master Civitas)
            try {
                $newUserId = $this->userModel->create([
                    'civitas_id' => $matchedCivitas['id'],
                    'name'       => $matchedCivitas['name'],
                    'email'      => strtolower($matchedCivitas['email']),
                    'password'   => $password,
                    'role'       => 'user',
                ]);

                RateLimiter::clearSession('register');

                // Catat keberhasilan registrasi mandiri ke tabel audit_logs
                $this->auditModel->log(
                    $newUserId,
                    'user.registered',
                    [
                        'civitas_id' => $matchedCivitas['id'],
                        'identifier' => $matchedCivitas['identifier'],
                        'type'       => $matchedCivitas['type'],
                        'department' => $matchedCivitas['department'],
                    ]
                );

                // Aktivasi instan tanpa dependensi SMTP: arahkan langsung ke halaman login
                $_SESSION['flash'] = [
                    'type'    => 'success',
                    'message' => 'Registrasi berhasil! Akun resmi untuk ' . $matchedCivitas['name'] . ' (' . $matchedCivitas['identifier'] . ') telah aktif. Silakan masuk dengan password yang baru Anda buat.'
                ];

                header('Location: ' . BASE_URL . '/auth?email=' . urlencode(strtolower($matchedCivitas['email'])));
                exit;
            } catch (\Throwable $e) {
                error_log('[Auth::register] ' . $e->getMessage());
                $errors['general'] = 'Gagal memproses pendaftaran karena kendala basis data atau akun telah terdaftar.';
                $this->load->view('views/auth/register.php', [
                    'errors' => $errors,
                    'old'    => $old,
                ]);
                return;
            }
        }

        // Tampilan formulir registrasi mandiri (GET)
        $this->load->view('views/auth/register.php', [
            'errors' => [],
            'old'    => [],
        ]);
    }

    /**
     * Mengakhiri sesi pengguna (termasuk Single Logout Portal SSO bila login via SSO — RISK-10)
     */
    public function logout()
    {
        $wasViaSso = false;

        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user'])) {
            $userId    = $_SESSION['user']['id'];
            $wasViaSso = !empty($_SESSION['auth_via_sso']);
            $this->auditModel->log($userId, 'user.logout', ['via_sso' => $wasViaSso]);

            $_SESSION = [];
            session_destroy();
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        session_regenerate_id(true);
        Csrf::rotate();
        $_SESSION['flash'] = [
            'type'    => 'info',
            'message' => 'Anda telah berhasil keluar dari sistem.'
        ];

        if ($wasViaSso) {
            $ssoLogoutUrl = $this->ssoClient->buildSafeLogoutUrl();
            if ($ssoLogoutUrl !== null) {
                header('Location: ' . $ssoLogoutUrl);
                exit;
            }
        }

        header('Location: ' . BASE_URL . '/auth');
        exit;
    }

    /**
     * Endpoint untuk men-generate gambar CAPTCHA per scope ('login' atau 'register') — VULN-10
     */
    public function captcha()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $rawScope = isset($_GET['scope']) && is_string($_GET['scope']) ? strtolower(trim($_GET['scope'])) : 'login';
        $scope    = in_array($rawScope, ['login', 'register'], true) ? $rawScope : 'login';

        // Karakter mudah dibaca (menghindari karakter ambigu seperti 0, O, 1, I)
        $characters = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $captchaCode = '';
        $length = 5;
        $maxIndex = strlen($characters) - 1;
        for ($i = 0; $i < $length; $i++) {
            $captchaCode .= $characters[random_int(0, $maxIndex)];
        }

        if (!isset($_SESSION['captcha_codes']) || !is_array($_SESSION['captcha_codes'])) {
            $_SESSION['captcha_codes'] = [];
        }
        $_SESSION['captcha_codes'][$scope] = [
            'code'      => $captchaCode,
            'issued_at' => time(),
        ];
        // Bersihkan kunci legacy agar tidak tersisa di sesi
        unset($_SESSION['captcha_code']);

        $width = 140;
        $height = 46;

        $image = imagecreatetruecolor($width, $height);
        $bgColor = imagecolorallocate($image, 246, 245, 251);
        imagefilledrectangle($image, 0, 0, $width, $height, $bgColor);

        // Garis gangguan halus (noise)
        for ($i = 0; $i < 4; $i++) {
            $lineColor = imagecolorallocate($image, random_int(180, 210), random_int(180, 210), random_int(220, 240));
            imageline($image, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $lineColor);
        }

        // Titik-titik noise
        for ($i = 0; $i < 60; $i++) {
            $dotColor = imagecolorallocate($image, random_int(170, 200), random_int(160, 200), random_int(200, 230));
            imagesetpixel($image, random_int(0, $width), random_int(0, $height), $dotColor);
        }

        // Gambar karakter
        $textColor = imagecolorallocate($image, 29, 39, 72);
        for ($i = 0; $i < $length; $i++) {
            $x = 18 + ($i * 24);
            $y = random_int(10, 18);
            imagechar($image, 5, $x, $y, $captchaCode[$i], $textColor);
        }

        header('Content-Type: image/png');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        imagepng($image);
        imagedestroy($image);
        exit;
    }

    /**
     * Menghapus kode CAPTCHA pada scope tertentu dari sesi.
     */
    private function clearCaptcha(string $scope): void
    {
        if (isset($_SESSION['captcha_codes'][$scope])) {
            unset($_SESSION['captcha_codes'][$scope]);
        }
        unset($_SESSION['captcha_code']);
    }

    /**
     * Memverifikasi kode CAPTCHA sekali pakai (*one-time use*) dan langsung menghapusnya
     * dari sesi baik saat cocok, salah, kosong, maupun kedaluwarsa (VULN-10).
     *
     * @return string 'valid' | 'empty' | 'expired' | 'invalid'
     */
    private function consumeCaptcha(string $scope, string $input): string
    {
        $entry = $_SESSION['captcha_codes'][$scope] ?? null;
        // Hapus seketika sebelum evaluasi agar satu kode tidak pernah bisa dicoba dua kali
        $this->clearCaptcha($scope);

        if ($input === '') {
            return 'empty';
        }

        if (!is_array($entry) || empty($entry['code']) || !is_string($entry['code'])) {
            return 'expired';
        }

        $issuedAt = (int) ($entry['issued_at'] ?? 0);
        if ($issuedAt <= 0 || (time() - $issuedAt) > self::CAPTCHA_TTL_SECONDS) {
            return 'expired';
        }

        return hash_equals($entry['code'], $input) ? 'valid' : 'invalid';
    }
}
