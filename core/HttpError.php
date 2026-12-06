<?php

/**
 * Helper terpusat untuk merender halaman error HTTP 403/404 bergaya SIGMA (BUG-35).
 * Dipakai oleh front controller (index.php) maupun seluruh controller aplikasi
 * agar respon error konsisten dan tidak menampilkan teks/HTML mentah.
 */

if (!function_exists('sigma_render_404')) {
    function sigma_render_404(
        string $subtitle = 'Halaman atau data yang Anda minta tidak ditemukan.',
        bool $allowHtml = false,
        ?string $backHref = null,
        ?string $backLabel = null
    ): void {
        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: text/html; charset=UTF-8');
        }

        $baseUrl   = defined('BASE_URL') ? BASE_URL : '';
        $isLogged  = isset($_SESSION['user']);
        $backHref  = $backHref ?? ($isLogged ? $baseUrl . '/documents' : $baseUrl . '/');
        $backLabel = $backLabel ?? ($isLogged ? 'Kembali ke Dashboard' : 'Kembali ke Beranda');
        $safeSub   = $allowHtml ? $subtitle : htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8');

        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>404 - Halaman Tidak Ditemukan — SIGMA</title></head>';
        echo '<body style="margin:0;font-family:Inter,Segoe UI,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8f8fc;padding:1.5rem;">';
        echo '<div style="background:#fff;border:1px solid #e6e2f0;border-radius:16px;padding:2rem 2.25rem;max-width:460px;width:100%;text-align:center;box-shadow:0 4px 14px rgba(45,43,75,0.08);">';
        echo '<div style="display:inline-flex;align-items:center;justify-content:center;padding:0.25rem 0.75rem;border-radius:999px;background:#f0ecf5;color:#77638f;font-size:0.75rem;font-weight:700;margin-bottom:0.75rem;">HTTP 404</div>';
        echo '<h2 style="margin:0 0 0.5rem;color:#2d2b4b;">404 - Halaman Tidak Ditemukan</h2>';
        echo '<p style="color:#69647d;font-size:0.9rem;margin-bottom:1.25rem;">' . $safeSub . '</p>';
        echo '<a href="' . htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;padding:0.55rem 1.25rem;background:#2d2b4b;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;font-size:0.88rem;">' . htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') . '</a>';
        echo '</div></body></html>';
        exit;
    }
}

if (!function_exists('sigma_render_403')) {
    function sigma_render_403(
        string $subtitle = 'Anda tidak memiliki izin untuk mengakses sumber daya ini.',
        int $statusCode = 403,
        string $heading = '403 - Permintaan Ditolak',
        ?string $backHref = null,
        ?string $backLabel = null
    ): void {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: text/html; charset=UTF-8');
        }

        $baseUrl   = defined('BASE_URL') ? BASE_URL : '';
        $isLogged  = isset($_SESSION['user']);
        $backHref  = $backHref ?? ($isLogged ? $baseUrl . '/documents' : $baseUrl . '/auth');
        $backLabel = $backLabel ?? ($isLogged ? 'Kembali ke Dashboard' : 'Kembali ke Halaman Masuk');

        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . ' — SIGMA</title></head>';
        echo '<body style="margin:0;font-family:Inter,Segoe UI,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8f8fc;padding:1.5rem;">';
        echo '<div style="background:#fff;border:1px solid #fecaca;border-radius:16px;padding:2rem 2.25rem;max-width:480px;width:100%;text-align:center;box-shadow:0 4px 14px rgba(45,43,75,0.08);">';
        echo '<div style="display:inline-flex;align-items:center;justify-content:center;padding:0.25rem 0.75rem;border-radius:999px;background:#fef2f2;color:#b91c1c;font-size:0.75rem;font-weight:700;margin-bottom:0.75rem;">HTTP ' . (int) $statusCode . '</div>';
        echo '<h2 style="margin:0 0 0.5rem;color:#2d2b4b;">' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</h2>';
        echo '<p style="color:#69647d;font-size:0.9rem;margin-bottom:1.25rem;">' . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<a href="' . htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;padding:0.55rem 1.25rem;background:#2d2b4b;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;font-size:0.88rem;">' . htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') . '</a>';
        echo '</div></body></html>';
        exit;
    }
}
