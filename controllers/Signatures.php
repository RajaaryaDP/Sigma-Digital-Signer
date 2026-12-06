<?php

require_once __DIR__ . '/../core/Loader.php';
require_once __DIR__ . '/../core/HttpError.php';
require_once __DIR__ . '/../core/StoragePath.php';
require_once __DIR__ . '/../models/SignaturesModel.php';
require_once __DIR__ . '/../models/DocumentsModel.php';

/**
 * Signatures Controller
 * Menyajikan berkas gambar tanda tangan resmi secara privat (ADR-04):
 * file fisik di storage/signatures/documents/ hanya dapat diakses
 * melalui rute streaming ini dengan validasi sesi & otorisasi.
 *
 * Rute:
 *   GET /signatures/{id}/preview → preview() Streaming PNG tanda tangan
 */
class Signatures
{
    private $signaturesModel;
    private $documentsModel;
    private $userId;
    private $isAdmin;
    private $storageDir;

    public function __construct()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (empty($_SESSION['user'])) {
            sigma_render_403(
                'Silakan masuk terlebih dahulu untuk melihat berkas tanda tangan.',
                401,
                '401 - Autentikasi Diperlukan'
            );
        }

        $this->signaturesModel = new SignaturesModel();
        $this->documentsModel  = new DocumentsModel();
        $this->userId          = $_SESSION['user']['id'];
        $this->isAdmin         = ($_SESSION['user']['role'] ?? '') === 'admin';
        $this->storageDir      = __DIR__ . '/../storage';
    }

    /**
     * Streaming gambar tanda tangan (PNG) dengan pemeriksaan hak akses:
     * Admin, pengaju dokumen, atau salah satu penandatangan dokumen terkait.
     */
    public function preview($id)
    {
        $signature = $this->signaturesModel->getById($id);

        if (!$signature) {
            sigma_render_404('Tanda tangan tidak ditemukan.');
        }

        if (empty($signature['signature_image_path'])) {
            sigma_render_404('Tanda tangan ini menggunakan format Hanya Kode QR (tanpa berkas gambar goresan fisik).');
        }

        if (!$this->isAdmin) {
            // Boleh melihat jika pengaju dokumen atau penandatangan dokumen tersebut
            if ($signature['uploader_id'] !== $this->userId) {
                $signer = $this->documentsModel->getSignerByDocAndUser($signature['document_id'], $this->userId);
                if (!$signer) {
                    sigma_render_403('Anda tidak memiliki izin melihat tanda tangan ini.', 403, '403 - Akses Ditolak');
                }
            }
        }

        $realFile = StoragePath::resolve(
            (string) ($signature['signature_image_path'] ?? ''),
            'signatures/documents',
            ['png'],
            $this->storageDir
        );

        if ($realFile === null) {
            sigma_render_404('Berkas fisik tanda tangan tidak tersedia di storage server.');
        }

        // Streaming respon gambar PNG dengan header proteksi
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($realFile));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');

        readfile($realFile);
        exit;
    }
}
