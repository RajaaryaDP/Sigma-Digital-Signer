<?php

/**
 * Exception khusus konektor SSO agar controller dapat membedakan server offline (RISK-01)
 * dari kesalahan protokol/otorisasi OAuth 2.0.
 */
class SsoException extends \RuntimeException
{
    private bool $unreachable;

    public function __construct(string $message, bool $unreachable = false, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->unreachable = $unreachable;
    }

    public function isUnreachable(): bool
    {
        return $this->unreachable;
    }
}

/**
 * Adapter Satu Pintu SSO Plug-and-Play — SIGMA (OAuth 2.0 / OIDC)
 *
 * Seluruh komunikasi HTTP cURL, validasi timeout, pemetaan atribut (`claim_map`),
 * serta pengelolaan state CSRF OAuth2 dikapsulasi di kelas ini sehingga Controller,
 * Model, dan View SIGMA tidak bergantung pada detail server SSO tertentu.
 */
class SsoClient
{
    private const STATE_SESSION_KEY = '_sigma_sso_oauth_state';
    private const STATE_TTL_SECONDS = 300;

    /** @var array<string, mixed> */
    private array $config;

    /**
     * @param ?array<string, mixed> $overrideConfig
     */
    public function __construct(?array $overrideConfig = null)
    {
        $baseConfig   = require __DIR__ . '/../config/sso.php';
        $this->config = is_array($overrideConfig)
            ? array_replace_recursive($baseConfig, $overrideConfig)
            : $baseConfig;
    }

    public function isEnabled(): bool
    {
        return !empty($this->config['enabled'])
            && !empty($this->config['authorize_url'])
            && !empty($this->config['token_url'])
            && !empty($this->config['userinfo_url'])
            && !empty($this->config['client_id'])
            && !empty($this->config['redirect_uri']);
    }

    public function getProviderName(): string
    {
        return (string) ($this->config['provider_name'] ?? 'SSO Kampus PNJ');
    }

    public function hasDirectoryEndpoint(): bool
    {
        return $this->isEnabled() && !empty($this->config['directory_url']);
    }

    /**
     * Membangun URL otorisasi OAuth 2.0 beserta token `state` acak 256-bit (anti Login CSRF — RISK-03).
     */
    public function createAuthorizationUrl(bool $forcePromptLogin = false): string
    {
        if (!$this->isEnabled()) {
            throw new SsoException('Integrasi SSO sedang dinonaktifkan pada konfigurasi SIGMA.');
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $state = bin2hex(random_bytes(32));
        $_SESSION[self::STATE_SESSION_KEY] = [
            'value'     => $state,
            'issued_at' => time(),
        ];

        $query = [
            'client_id'     => (string) $this->config['client_id'],
            'redirect_uri'  => (string) $this->config['redirect_uri'],
            'response_type' => 'code',
            'scope'         => 'openid profile email civitas',
            'state'         => $state,
        ];
        if ($forcePromptLogin) {
            $query['prompt'] = 'login';
        }

        $authorizeUrl = (string) $this->config['authorize_url'];
        $separator    = str_contains($authorizeUrl, '?') ? '&' : '?';

        return $authorizeUrl . $separator . http_build_query($query);
    }

    /**
     * Memeriksa apakah server Portal SSO sedang menyala & dapat dijangkau (timeout cepat — RISK-01).
     */
    public function isReachable(): bool
    {
        $probeUrl = (string) ($this->config['health_url'] ?? $this->config['authorize_url'] ?? '');
        if ($probeUrl === '') {
            return false;
        }
        try {
            $res = $this->httpRequest('GET', $probeUrl, [], null, 1, 2);
            return $res['status'] >= 200 && $res['status'] < 500;
        } catch (SsoException $e) {
            return false;
        }
    }

    /**
     * Memverifikasi parameter `state` sekali pakai (constant-time `hash_equals` — RISK-03).
     */
    public function consumeAndVerifyState(string $returnedState): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $stored = $_SESSION[self::STATE_SESSION_KEY] ?? null;
        unset($_SESSION[self::STATE_SESSION_KEY]);

        if (!is_array($stored) || empty($stored['value']) || !is_string($stored['value'])) {
            return false;
        }

        $issuedAt = (int) ($stored['issued_at'] ?? 0);
        if ($issuedAt <= 0 || (time() - $issuedAt) > self::STATE_TTL_SECONDS) {
            return false;
        }

        if ($returnedState === '') {
            return false;
        }

        return hash_equals($stored['value'], $returnedState);
    }

    /**
     * Menukar Authorization Code sekali pakai menjadi profil civitas ternormalisasi (Server-to-Server).
     *
     * @return array<string, mixed>
     */
    public function authenticateFromCode(string $code): array
    {
        if (!$this->isEnabled()) {
            throw new SsoException('Integrasi SSO sedang dinonaktifkan pada konfigurasi SIGMA.');
        }

        $cleanCode = trim($code);
        if ($cleanCode === '') {
            throw new SsoException('Kode otorisasi SSO tidak ditemukan pada callback.');
        }

        // 1. Tukar authorization code -> access_token (POST /api/token)
        $tokenRes = $this->httpRequest(
            'POST',
            (string) $this->config['token_url'],
            ['Accept: application/json'],
            [
                'grant_type'    => 'authorization_code',
                'client_id'     => (string) $this->config['client_id'],
                'client_secret' => (string) ($this->config['client_secret'] ?? ''),
                'code'          => $cleanCode,
                'redirect_uri'  => (string) $this->config['redirect_uri'],
            ]
        );

        $tokenJson = json_decode($tokenRes['body'], true);
        if ($tokenRes['status'] !== 200 || !is_array($tokenJson) || empty($tokenJson['access_token'])) {
            $desc = is_array($tokenJson) ? (string) ($tokenJson['error_description'] ?? $tokenJson['error'] ?? '') : '';
            throw new SsoException(
                'Penukaran kode otorisasi SSO gagal' . ($desc !== '' ? ': ' . $desc : '.')
            );
        }

        $accessToken = (string) $tokenJson['access_token'];

        // 2. Ambil profil civitas (GET /api/userinfo)
        $userRes = $this->httpRequest(
            'GET',
            (string) $this->config['userinfo_url'],
            [
                'Accept: application/json',
                'Authorization: Bearer ' . $accessToken,
            ]
        );

        $rawClaims = json_decode($userRes['body'], true);
        if ($userRes['status'] !== 200 || !is_array($rawClaims)) {
            throw new SsoException('Gagal mengambil profil civitas dari layanan SSO.');
        }

        return $this->normalizeProfile($rawClaims);
    }

    /**
     * Menarik daftar katalog civitas aktif dari Portal SSO (`mode = 'initial'` atau `'all'`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchDirectory(string $mode = 'all'): array
    {
        if (!$this->hasDirectoryEndpoint()) {
            throw new SsoException('Endpoint sinkronisasi direktori SSO tidak dikonfigurasi.');
        }

        $cleanMode = in_array($mode, ['initial', 'all'], true) ? $mode : 'all';
        $url       = (string) $this->config['directory_url'];
        $sep       = str_contains($url, '?') ? '&' : '?';
        $fullUrl   = $url . $sep . http_build_query(['mode' => $cleanMode]);

        $res = $this->httpRequest(
            'GET',
            $fullUrl,
            [
                'Accept: application/json',
                'X-Client-Id: ' . (string) $this->config['client_id'],
                'X-Client-Secret: ' . (string) ($this->config['client_secret'] ?? ''),
            ]
        );

        $decoded = json_decode($res['body'], true);
        if ($res['status'] !== 200 || !is_array($decoded) || !isset($decoded['items']) || !is_array($decoded['items'])) {
            $desc = is_array($decoded) ? (string) ($decoded['error_description'] ?? '') : '';
            throw new SsoException(
                'Gagal menarik direktori civitas dari Portal SSO' . ($desc !== '' ? ': ' . $desc : '.')
            );
        }

        $profiles = [];
        foreach ($decoded['items'] as $rawItem) {
            if (!is_array($rawItem)) {
                continue;
            }
            try {
                $profiles[] = $this->normalizeProfile($rawItem);
            } catch (SsoException $skipEx) {
                error_log('[SsoClient::fetchDirectory] Lewati 1 item tidak lengkap: ' . $skipEx->getMessage());
            }
        }

        return $profiles;
    }

    /**
     * Membangun URL Single Logout Portal SSO jika dikonfigurasi & server SSO terjangkau (RISK-10).
     */
    public function buildSafeLogoutUrl(): ?string
    {
        $logoutUrl = trim((string) ($this->config['logout_url'] ?? ''));
        if (!$this->isEnabled() || $logoutUrl === '') {
            return null;
        }

        // Pastikan server SSO sedang hidup agar user tidak diarahkan ke halaman mati
        if (!$this->isReachable()) {
            return null;
        }

        $params = ['client_id' => (string) $this->config['client_id']];
        $postLogout = trim((string) ($this->config['post_logout_redirect_uri'] ?? ''));
        if ($postLogout !== '') {
            $params['post_logout_redirect_uri'] = $postLogout;
        }

        $sep = str_contains($logoutUrl, '?') ? '&' : '?';
        return $logoutUrl . $sep . http_build_query($params);
    }

    /**
     * Menerjemahkan atribut JSON mentah dari penyedia SSO menjadi format standar SIGMA
     * berdasarkan `claim_map`, `type_map`, dan nilai `defaults` (RISK-08 & RISK-09).
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public function normalizeProfile(array $raw): array
    {
        $map      = is_array($this->config['claim_map'] ?? null) ? $this->config['claim_map'] : [];
        $typeMap  = is_array($this->config['type_map'] ?? null) ? $this->config['type_map'] : [];
        $defaults = is_array($this->config['defaults'] ?? null) ? $this->config['defaults'] : [];

        $get = function (string $targetKey) use ($raw, $map) {
            $sourceKey = $map[$targetKey] ?? $targetKey;
            if (!is_string($sourceKey) || $sourceKey === '') {
                return null;
            }
            // Mendukung dot-notation (mis. 'profile.nim') bila SSO kampus bersarang
            if (str_contains($sourceKey, '.')) {
                $cursor = $raw;
                foreach (explode('.', $sourceKey) as $seg) {
                    if (!is_array($cursor) || !array_key_exists($seg, $cursor)) {
                        return null;
                    }
                    $cursor = $cursor[$seg];
                }
                return $cursor;
            }
            return $raw[$sourceKey] ?? null;
        };

        $ssoUid     = trim((string) ($get('sso_uid') ?? ''));
        $identifier = trim((string) ($get('identifier') ?? ''));
        $name       = trim((string) ($get('name') ?? ''));
        $email      = strtolower(trim((string) ($get('email') ?? '')));

        if ($ssoUid === '' || $identifier === '' || $name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new SsoException('Profil SSO tidak lengkap (wajib memiliki sso_uid, identifier/NIM-NIP, nama, dan email valid).');
        }

        $rawType        = strtolower(trim((string) ($get('type') ?? '')));
        $defaultType    = (string) ($defaults['type'] ?? 'mahasiswa');
        $normalizedType = $typeMap[$rawType] ?? (in_array($rawType, ['dosen', 'mahasiswa', 'tendik'], true) ? $rawType : $defaultType);
        if (!in_array($normalizedType, ['dosen', 'mahasiswa', 'tendik'], true)) {
            $normalizedType = 'mahasiswa';
        }

        $deptCodeRaw = $get('department_code');
        $deptCode    = is_string($deptCodeRaw) && trim($deptCodeRaw) !== '' ? strtoupper(trim($deptCodeRaw)) : null;

        $deptNameRaw = trim((string) ($get('department_name') ?? ''));
        $deptName    = $deptNameRaw !== '' ? $deptNameRaw : (string) ($defaults['department_name'] ?? 'Politeknik Negeri Jakarta');

        $positionRaw = trim((string) ($get('position') ?? ''));
        $position    = $positionRaw !== '' ? $positionRaw : (string) ($defaults['position'] ?? 'Civitas Akademika PNJ');

        $phoneRaw    = trim((string) ($get('phone') ?? ''));
        $phone       = $phoneRaw !== '' ? mb_substr($phoneRaw, 0, 32) : null;

        $rawProdi    = $get('prodi_codes');
        $prodiCodes  = [];
        if (is_array($rawProdi)) {
            foreach ($rawProdi as $pc) {
                $cleanPc = strtoupper(trim((string) $pc));
                if ($cleanPc !== '') {
                    $prodiCodes[] = $cleanPc;
                }
            }
        } elseif (is_string($rawProdi) && trim($rawProdi) !== '') {
            foreach (explode(',', $rawProdi) as $pc) {
                $cleanPc = strtoupper(trim($pc));
                if ($cleanPc !== '') {
                    $prodiCodes[] = $cleanPc;
                }
            }
        }

        return [
            'sso_uid'         => mb_substr($ssoUid, 0, 128),
            'identifier'      => mb_substr($identifier, 0, 64),
            'name'            => mb_substr($name, 0, 255),
            'email'           => mb_substr($email, 0, 255),
            'type'            => $normalizedType,
            'department_code' => $deptCode,
            'department_name' => mb_substr($deptName, 0, 150),
            'prodi_codes'     => array_values(array_unique($prodiCodes)),
            'position'        => mb_substr($position, 0, 150),
            'phone'           => $phone,
        ];
    }

    /**
     * Eksekusi HTTP cURL dengan batas waktu pendek (RISK-01).
     *
     * @param array<int, string> $headers
     * @param ?array<string, string> $postFields
     * @return array{status: int, body: string}
     */
    private function httpRequest(
        string $method,
        string $url,
        array $headers = [],
        ?array $postFields = null,
        ?int $connectTimeoutOverride = null,
        ?int $timeoutOverride = null
    ): array {
        if (!function_exists('curl_init')) {
            throw new SsoException('Ekstensi PHP cURL tidak aktif pada server ini.', true);
        }

        $connectTimeout = $connectTimeoutOverride ?? max(1, (int) ($this->config['http_connect_timeout'] ?? 2));
        $timeout        = $timeoutOverride ?? max(1, (int) ($this->config['http_timeout'] ?? 3));

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        if ($postFields !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
        }

        $body   = curl_exec($ch);
        $errNo  = curl_errno($ch);
        $errMsg = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $errNo !== 0) {
            error_log("[SsoClient] HTTP {$method} {$url} failed (errno={$errNo}): {$errMsg}");
            throw new SsoException(
                'Layanan ' . $this->getProviderName() . ' sedang tidak dapat dijangkau. Pastikan server SSO berjalan atau gunakan login lokal.',
                true
            );
        }

        return [
            'status' => $status,
            'body'   => (string) $body,
        ];
    }
}
