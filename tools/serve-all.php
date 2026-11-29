<?php

declare(strict_types=1);

/**
 * Skrip Launcher 1-Perintah (`composer serve-all`) untuk Menjalankan:
 *  - SIGMA      : http://localhost:5000 (folder MVC_example/)
 *  - Portal SSO : http://localhost:5001 (folder ../SSO/)
 *
 * Tekan Ctrl+C untuk menghentikan kedua server secara bersamaan.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Forbidden: CLI only.');
}

$sigmaDir = realpath(__DIR__ . '/..');
$ssoDir   = realpath(__DIR__ . '/../../SSO');
$phpBin   = PHP_BINARY;

if ($sigmaDir === false || !is_file($sigmaDir . DIRECTORY_SEPARATOR . 'index.php')) {
    fwrite(STDERR, "Error: Direktori SIGMA tidak valid.\n");
    exit(1);
}

$targets = [
    'SIGMA :5000' => [
        'cwd' => $sigmaDir,
        'cmd' => [$phpBin, '-S', 'localhost:5000', 'index.php'],
        'url' => 'http://localhost:5000',
    ],
];

if ($ssoDir !== false && is_file($ssoDir . DIRECTORY_SEPARATOR . 'index.php')) {
    $targets['SSO   :5001'] = [
        'cwd' => $ssoDir,
        'cmd' => [$phpBin, '-S', 'localhost:5001', 'index.php'],
        'url' => 'http://localhost:5001/directory',
    ];
} else {
    fwrite(STDERR, "[Peringatan] Folder ../SSO tidak ditemukan — hanya menjalankan SIGMA pada port 5000.\n");
}

$processes = [];
$pipesMap  = [];

echo "=================================================================\n";
echo " SIGMA + Portal SSO PNJ — Development Server Launcher\n";
echo "=================================================================\n";

foreach ($targets as $label => $cfg) {
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $proc = proc_open($cfg['cmd'], $descriptors, $pipes, $cfg['cwd']);
    if (!is_resource($proc)) {
        fwrite(STDERR, "[{$label}] Gagal menyalakan server.\n");
        continue;
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $processes[$label] = $proc;
    $pipesMap[$label]  = [$pipes[1], $pipes[2]];
    echo "  [AKTIF] {$label} -> {$cfg['url']}\n";
}

echo "-----------------------------------------------------------------\n";
echo " Tekan Ctrl+C untuk menghentikan seluruh server.\n";
echo "=================================================================\n\n";

register_shutdown_function(static function () use (&$processes): void {
    foreach ($processes as $proc) {
        if (is_resource($proc)) {
            @proc_terminate($proc);
            @proc_close($proc);
        }
    }
});

while (!empty($processes)) {
    $anyRunning = false;
    foreach ($processes as $label => $proc) {
        $status = proc_get_status($proc);

        foreach ($pipesMap[$label] as $pipe) {
            while (($line = fgets($pipe)) !== false) {
                echo "[{$label}] " . $line;
            }
        }

        if ($status['running']) {
            $anyRunning = true;
        } else {
            echo "[{$label}] Server berhenti (exit code: {$status['exitcode']}).\n";
            foreach ($pipesMap[$label] as $pipe) {
                fclose($pipe);
            }
            proc_close($proc);
            unset($processes[$label], $pipesMap[$label]);
        }
    }

    if (!$anyRunning) {
        break;
    }
    usleep(100000); // 100ms polling non-blocking
}
