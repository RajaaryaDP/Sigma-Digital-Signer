<?php

/**
 * Contoh Konfigurasi Lokal / Deployment SIGMA
 *
 * Salin berkas ini menjadi `config/local.php` (sudah di-ignore Git)
 * untuk mengatur URL publik verifikasi QR Code tanpa mengubah kode inti.
 *
 * 1. Contoh untuk demo sementara via Cloudflare Tunnel:
 *    define('SIGMA_VERIFY_BASE_URL', 'https://nama-tunnel-anda.trycloudflare.com');
 *
 * 2. Contoh untuk deploy produksi permanen:
 *    define('SIGMA_VERIFY_BASE_URL', 'https://sigma.pnj.ac.id');
 *
 * 3. Jika memakai Laragon Apache di subdirektori (/project_pbl/MVC_example):
 *    define('SIGMA_VERIFY_BASE_URL', 'https://nama-tunnel-anda.trycloudflare.com/project_pbl/MVC_example');
 *
 * Biarkan kosong ('') bila hanya menguji lokal di http://localhost:5000.
 */
if (!defined('SIGMA_VERIFY_BASE_URL')) {
    define('SIGMA_VERIFY_BASE_URL', '');
}
