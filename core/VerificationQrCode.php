<?php

require_once __DIR__ . '/../vendor/autoload.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Data\Byte;
use chillerlan\QRCode\Output\QRMarkupSVG;

class VerificationQrCode
{
    private static bool $localConfigLoaded = false;

    /**
     * Memuat konfigurasi lokal opsional (config/local.php) sekali per request.
     * Bekerja seragam pada Laragon Apache, Nginx/PHP-FPM, maupun composer serve.
     */
    private static function loadLocalConfig(): void
    {
        if (self::$localConfigLoaded) {
            return;
        }
        self::$localConfigLoaded = true;

        $localConfigPath = __DIR__ . '/../config/local.php';
        if (is_file($localConfigPath) && is_readable($localConfigPath)) {
            require_once $localConfigPath;
        }
    }

    public static function url(string $token): string
    {
        return self::baseUrl() . rawurlencode($token);
    }

    public static function dataUri(string $token): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64'    => false,
        ]);
        $svg = (new QRCode($options))->render(self::url($token));

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public static function matrix(string $token): array
    {
        $qrCode = new QRCode(new QROptions(['addQuietzone' => true]));
        $qrCode->addSegment(new Byte(self::url($token)));

        return $qrCode->getQRMatrix()->getMatrix(true);
    }

    /**
     * Menentukan base URL halaman verifikasi publik yang di-encode ke QR Code
     * dengan perlindungan terhadap Host Header Injection (BUG-20).
     *
     * Prioritas:
     *   1. Konstanta eksplisit SIGMA_VERIFY_BASE_URL (valid http/https).
     *   2. Environment variable SIGMA_VERIFY_BASE_URL (valid http/https, cocok untuk Cloudflare Tunnel / produksi).
     *   3. Host request yang lolos pola ketat + allowlist domain tepercaya (dapat diperluas via env SIGMA_ALLOWED_HOSTS).
     *   4. Fallback default pengembangan lokal (composer serve).
     */
    public static function baseUrl(): string
    {
        self::loadLocalConfig();

        if (defined('SIGMA_VERIFY_BASE_URL') && is_string(SIGMA_VERIFY_BASE_URL)) {
            $constUrl = self::sanitizeConfiguredBaseUrl(SIGMA_VERIFY_BASE_URL);
            if ($constUrl !== null) {
                return $constUrl . '/verify?token=';
            }
        }

        $envBaseUrl = getenv('SIGMA_VERIFY_BASE_URL');
        if (is_string($envBaseUrl) && $envBaseUrl !== '') {
            $cleanEnvUrl = self::sanitizeConfiguredBaseUrl($envBaseUrl);
            if ($cleanEnvUrl !== null) {
                return $cleanEnvUrl . '/verify?token=';
            }
        }

        $host         = $_SERVER['HTTP_HOST'] ?? '';
        $allowedHosts = ['localhost', '127.0.0.1', 'sigma.local', 'tik.pnj.ac.id', 'www.tik.pnj.ac.id'];
        $envAllowed   = getenv('SIGMA_ALLOWED_HOSTS');
        if (is_string($envAllowed) && trim($envAllowed) !== '') {
            foreach (explode(',', $envAllowed) as $extraHost) {
                $extraHost = strtolower(trim($extraHost));
                if ($extraHost !== '' && preg_match('/^[a-z0-9.\-]+$/', $extraHost) === 1) {
                    $allowedHosts[] = $extraHost;
                }
            }
        }

        $baseUrlPart = defined('BASE_URL') ? BASE_URL : '';

        if (is_string($host) && preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/i', $host) === 1) {
            $hostName = strtolower((string) preg_replace('/:\d+$/', '', $host));
            if (in_array($hostName, $allowedHosts, true)) {
                $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
                $isHttps = (
                    (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
                    || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
                    || $forwardedProto === 'https'
                );
                $protocol = $isHttps ? 'https://' : 'http://';
                return rtrim($protocol . $host . $baseUrlPart, '/') . '/verify?token=';
            }
        }

        return 'http://localhost:5000' . $baseUrlPart . '/verify?token=';
    }

    /**
     * Memvalidasi URL konfigurasi eksplisit agar hanya menerima skema http/https yang bersih.
     */
    private static function sanitizeConfiguredBaseUrl(string $rawUrl): ?string
    {
        $trimmed = rtrim(trim($rawUrl), '/');
        if ($trimmed === '' || strlen($trimmed) > 500 || preg_match('/[\x00-\x20]/', $trimmed) === 1) {
            return null;
        }
        $parts = @parse_url($trimmed);
        if (!is_array($parts)) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = (string) ($parts['host'] ?? '');
        if (
            !in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            return null;
        }
        if (preg_match('/^[a-z0-9.\-]+$/i', $host) !== 1) {
            return null;
        }
        return $trimmed;
    }
}
