<?php

/**
 * Konfigurasi Konektor SSO Plug-and-Play ("Bongkar-Pasang") — SIGMA (PBL)
 *
 * Cara berpindah dari Portal SSO Simulasi (http://localhost:5001) ke SSO Kampus PNJ asli:
 *  1. Ubah URL endpoint, client_id, client_secret, dan redirect_uri di bawah ini.
 *  2. Sesuaikan kamus `claim_map` & `type_map` bila nama atribut JSON di SSO kampus berbeda.
 *  3. Untuk mematikan sementara fitur SSO (kill-switch), cukup ubah `'enabled' => false`.
 *  4. Anggota tim dapat membuat file opsional `config/sso.local.php` (di-ignore Git) untuk
 *     menimpa pengaturan secara lokal tanpa memicu konflik repositori.
 */
$ssoConfig = [
    'enabled'                  => true,
    'driver'                   => 'oidc', // 'oidc' (OAuth 2.0 / OpenID Connect)
    'provider_name'            => 'SSO Civitas Kampus PNJ',

    // Endpoint Portal SSO (ganti ke https://sso.pnj.ac.id/... saat produksi kampus)
    'authorize_url'            => 'http://localhost:5001/authorize',
    'token_url'                => 'http://localhost:5001/api/token',
    'userinfo_url'             => 'http://localhost:5001/api/userinfo',
    'directory_url'            => 'http://localhost:5001/api/directory', // opsional, set null bila SSO asli tidak menyediakan
    'logout_url'               => 'http://localhost:5001/logout',        // opsional, set null bila tidak memakai single logout
    'health_url'               => 'http://localhost:5001/api/health',

    // Kredensial Aplikasi Klien OAuth 2.0
    'client_id'                => 'sigma-pnj-app',
    'client_secret'            => 'sigma-dev-secret-change-in-prod',
    'redirect_uri'             => 'http://localhost:5000/auth/callback',
    'post_logout_redirect_uri' => 'http://localhost:5000/auth',

    // Batas waktu HTTP cURL (detik) agar SIGMA tidak hang saat server SSO mati (RISK-01)
    'http_connect_timeout'     => 2,
    'http_timeout'             => 3,

    // Kamus Pemetaan Field JSON SSO -> Format Standar Internal SIGMA (RISK-08)
    'claim_map'                => [
        'sso_uid'         => 'sub',
        'identifier'      => 'identifier',
        'name'            => 'name',
        'email'           => 'email',
        'type'            => 'civitas_type',
        'department_code' => 'department_code',
        'department_name' => 'department_name',
        'prodi_codes'     => 'prodi_codes',
        'position'        => 'position',
        'phone'           => 'phone',
    ],

    // Kamus Normalisasi Kategori Civitas jika istilah pada SSO kampus asli berbeda
    'type_map'                 => [
        'mahasiswa' => 'mahasiswa',
        'student'   => 'mahasiswa',
        'mhs'       => 'mahasiswa',
        'dosen'     => 'dosen',
        'lecturer'  => 'dosen',
        'faculty'   => 'dosen',
        'tendik'    => 'tendik',
        'staff'     => 'tendik',
        'pegawai'   => 'tendik',
        'admin'     => 'tendik',
    ],

    // Nilai fallback aman bila SSO kampus asli tidak mengirim atribut opsional (RISK-09)
    'defaults'                 => [
        'type'            => 'mahasiswa',
        'department_name' => 'Politeknik Negeri Jakarta',
        'position'        => 'Civitas Akademika PNJ',
    ],
];

// Dukungan override lokal per laptop anggota tim (di-ignore Git — RISK-10)
$localOverride = __DIR__ . '/sso.local.php';
if (is_file($localOverride)) {
    $overrideData = require $localOverride;
    if (is_array($overrideData)) {
        $ssoConfig = array_replace_recursive($ssoConfig, $overrideData);
    }
}

return $ssoConfig;
