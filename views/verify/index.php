<?php
/**
 * View: Halaman Verifikasi Publik Scan QR (Task 8 — Migrasi Figma Design System)
 * Path: views/verify/index.php
 *
 * Mendukung 3 state:
 *   1. 'valid'   - Token QR terdaftar (profil civitas, visual tanda tangan, hash SHA-256, status berkas & rantai jenjang)
 *   2. 'invalid' - Token tidak terdaftar atau telah dicabut (pesan peringatan + form cari ulang)
 *   3. 'empty'   - Tampilan awal pencarian manual token verifikasi (ADR-08)
 */
require_once __DIR__ . '/../layout/header.php';
?>

<style>
.verify-container {
    max-width: 1080px;
    margin: 0 auto;
}

.verify-hero-badge {
    border-radius: 16px;
    padding: 1.75rem 2rem;
    position: relative;
    overflow: hidden;
    box-shadow: 0 6px 20px rgba(29, 39, 72, 0.14);
}

.verify-hero-valid {
    background: linear-gradient(135deg, #1d2748 0%, #2d2b4b 60%, #3d3464 100%);
    color: #ffffff;
    border: 1px solid rgba(180, 164, 202, 0.35);
}

.verify-hero-signing {
    background: linear-gradient(135deg, #2d2b4b 0%, #483b6e 55%, #78629e 100%);
    color: #ffffff;
    border: 1px solid rgba(180, 164, 202, 0.35);
}

.verify-hero-invalid,
.verify-hero-rejected {
    background: linear-gradient(135deg, #7f1d1d 0%, #991b1b 55%, #b22929 100%);
    color: #ffffff;
    border: 1px solid rgba(254, 202, 202, 0.3);
}

.verify-hero-empty {
    background: linear-gradient(135deg, #1d2748 0%, #2d2b4b 60%, #4d3e72 100%);
    color: #ffffff;
    border: 1px solid rgba(180, 164, 202, 0.3);
}

.verify-card {
    background: var(--surface);
    border-radius: 12px;
    border: 1px solid var(--border-subtle);
    box-shadow: var(--shadow-card);
}

.verify-card-header {
    background-color: var(--sigma-tint-50);
    border-bottom: 1px solid var(--border-subtle);
    padding: 0.9rem 1.25rem;
    font-weight: 700;
    font-size: 0.92rem;
    color: var(--text-heading);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.civitas-avatar-circle {
    width: 68px;
    height: 68px;
    border-radius: 50%;
    background: var(--sigma-tint-100);
    border: 3px solid var(--sigma-lavender);
    color: var(--sigma-navy);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.65rem;
    font-weight: 700;
    flex-shrink: 0;
}

.signature-stamp-box {
    background: repeating-conic-gradient(#f8f7fc 0% 25%, #ffffff 0% 50%) 50% / 16px 16px;
    border: 1.5px dashed var(--border-strong);
    border-radius: 10px;
    padding: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 140px;
    position: relative;
}

.signature-stamp-img {
    max-height: 120px;
    max-width: 100%;
    object-fit: contain;
    filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.08));
}

.crypto-box {
    background-color: var(--sigma-tint-50);
    border: 1px solid var(--border-subtle);
    border-radius: 8px;
    padding: 0.65rem 0.85rem;
    font-family: var(--font-mono);
    font-size: 0.76rem;
    word-break: break-all;
    color: var(--sigma-navy);
}

.chain-item {
    padding: 0.85rem 1rem;
    border-radius: 10px;
    border: 1px solid var(--border-subtle);
    margin-bottom: 0.6rem;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.chain-item.current-verified {
    border-color: var(--sigma-purple-600);
    background-color: var(--sigma-tint-50);
    box-shadow: 0 0 0 1px var(--sigma-purple-600);
}

@media print {
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .pnj-navbar,
    .sigma-sidebar,
    .sigma-workspace-header,
    .sigma-workspace-footer,
    .sigma-sidebar-backdrop,
    .no-print,
    form,
    .btn-action-group {
        display: none !important;
    }
    body {
        background-color: #ffffff !important;
    }
    .verify-container {
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .verify-card {
        box-shadow: none !important;
        border: 1px solid #cbd5e1 !important;
        break-inside: avoid;
        page-break-inside: avoid;
    }
}
</style>

<div class="verify-container py-2 mb-5">

    <?php if ($status === 'valid' && !empty($verified)): ?>
        <?php
        $docStatus      = $verified['document_status'] ?? 'completed';
        $isDocCompleted = ($docStatus === 'completed');
        $isDocSigning   = ($docStatus === 'signing');
        $isDocRejected  = ($docStatus === 'rejected');

        if ($isDocCompleted) {
            $heroClass       = 'verify-hero-valid';
            $iconClass       = 'bi-patch-check-fill';
            $iconStyle       = 'background: var(--sigma-success-bg); color: var(--sigma-success-text);';
            $heroTitle       = 'Dokumen Resmi Terverifikasi';
            $heroSubtitle    = 'Tanda tangan sah dan semua tahap pengesahan sudah selesai.';
            $stampStatusText = 'Status: Sah / Selesai';
            $stampBadgeClass = 'badge-sigma-success';
        } elseif ($isDocSigning) {
            $heroClass       = 'verify-hero-signing';
            $iconClass       = 'bi-hourglass-split';
            $iconStyle       = 'background: var(--sigma-tint-100); color: var(--sigma-purple-700);';
            $heroTitle       = 'Tanda Tangan Sah — Dokumen Dalam Proses';
            $heroSubtitle    = 'Tanda tangan sah. Dokumen masih menunggu penandatangan berikutnya.';
            $stampStatusText = 'Status: Sah (Menunggu Pihak Lain)';
            $stampBadgeClass = 'badge-sigma-warning';
        } elseif ($isDocRejected) {
            $heroClass       = 'verify-hero-rejected';
            $iconClass       = 'bi-x-octagon-fill';
            $iconStyle       = 'background: var(--sigma-danger-bg); color: var(--sigma-danger-text);';
            $heroTitle       = 'Peringatan: Dokumen Telah Dibatalkan';
            $heroSubtitle    = 'Dokumen ini ditolak, sehingga tanda tangan tidak berlaku.';
            $stampStatusText = 'Status: Batal / Gugur';
            $stampBadgeClass = 'badge-sigma-danger';
        } else {
            $heroClass       = 'verify-hero-signing';
            $iconClass       = 'bi-shield-check';
            $iconStyle       = 'background: var(--sigma-tint-100); color: var(--sigma-purple-700);';
            $heroTitle       = 'Dokumen Dalam Tinjauan';
            $heroSubtitle    = 'Tanda tangan tercatat resmi di SIGMA.';
            $stampStatusText = 'Status: Tercatat';
            $stampBadgeClass = 'badge-sigma-neutral';
        }
        ?>

        <!-- Banner Validitas Utama -->
        <div class="verify-hero-badge <?= $heroClass ?> mb-4">
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center shadow" style="width: 58px; height: 58px; font-size: 1.9rem; flex-shrink: 0; <?= $iconStyle ?>">
                        <i class="bi <?= $iconClass ?>"></i>
                    </div>
                    <div>
                        <h3 class="fw-bold mb-1 text-white" style="letter-spacing: -0.3px;"><?= htmlspecialchars($heroTitle) ?></h3>
                        <p class="mb-0 small" style="color: rgba(255,255,255,0.82);">
                            <?= htmlspecialchars($heroSubtitle) ?>
                        </p>
                    </div>
                </div>
                <div class="text-md-end small border-top border-md-top-0 pt-2 pt-md-0" style="border-color: rgba(255,255,255,0.15) !important; color: rgba(255,255,255,0.78); flex-shrink: 0;">
                    <div>Waktu Verifikasi Publik:</div>
                    <div class="fw-semibold text-white">
                        <i class="bi bi-clock me-1"></i><?= date('d M Y, H:i:s') ?> WIB
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- KOLOM KIRI: BIODATA RESMI PENANDATANGAN & STEMPEL TTD -->
            <div class="col-lg-6">

                <div class="verify-card mb-4">
                    <div class="verify-card-header">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-person-vcard text-sigma-purple fs-5"></i>
                            <span>Profil Resmi Penandatangan</span>
                        </div>
                        <span class="badge-sigma badge-sigma-success">Civitas Terotentikasi</span>
                    </div>
                    <div class="p-3 p-md-4">
                        <div class="d-flex align-items-center gap-3 pb-3 mb-3 border-bottom" style="border-color: var(--border-subtle) !important;">
                            <div class="civitas-avatar-circle">
                                <?= htmlspecialchars(strtoupper(mb_substr($verified['signer_name_snapshot'] ?? 'C', 0, 1, 'UTF-8'))) ?>
                            </div>
                            <div class="overflow-hidden">
                                <h5 class="fw-bold mb-1 text-truncate" style="color: var(--text-heading);">
                                    <?= htmlspecialchars($verified['signer_name_snapshot']) ?>
                                </h5>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="badge-sigma badge-sigma-purple text-capitalize">
                                        <?= htmlspecialchars($verified['signer_type_snapshot']) ?>
                                    </span>
                                    <?php if (!empty($verified['role_title'])): ?>
                                        <span class="badge-sigma badge-sigma-neutral">
                                            <?= htmlspecialchars($verified['role_title']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (($verified['signature_format'] ?? '') === 'qr_only'): ?>
                                        <span class="badge-sigma badge-sigma-violet">
                                            <i class="bi bi-qr-code"></i> Hanya Kode QR
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-sigma badge-sigma-success">
                                            <i class="bi bi-pen"></i> QR + Tanda Tangan
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="row g-2 small">
                            <div class="col-sm-5 text-muted fw-semibold">
                                <i class="bi bi-card-heading me-1"></i>Nomor Identitas
                            </div>
                            <div class="col-sm-7 fw-bold font-mono-hash" style="color: var(--text-heading);">
                                <?= htmlspecialchars($verified['signer_identifier_snapshot'] ?: '-') ?>
                                <span class="badge-sigma badge-sigma-neutral ms-1" style="font-size: 0.68rem;">
                                    <?= strtoupper($verified['signer_type_snapshot'] === 'mahasiswa' ? 'NIM' : 'NIP') ?>
                                </span>
                            </div>

                            <div class="col-sm-5 text-muted fw-semibold">
                                <i class="bi bi-briefcase me-1"></i>Jabatan / Peran
                            </div>
                            <div class="col-sm-7 fw-semibold" style="color: var(--text-heading);">
                                <?= htmlspecialchars($verified['signer_position_snapshot'] ?: ($verified['role_title'] ?: '-')) ?>
                            </div>

                            <div class="col-sm-5 text-muted fw-semibold">
                                <i class="bi bi-diagram-3 me-1"></i>Unit / Jurusan
                            </div>
                            <div class="col-sm-7">
                                <?= htmlspecialchars($verified['signer_department_snapshot'] ?: 'Politeknik Negeri Jakarta') ?>
                            </div>

                            <div class="col-sm-5 text-muted fw-semibold">
                                <i class="bi bi-envelope me-1"></i>Email Resmi
                            </div>
                            <div class="col-sm-7 text-break">
                                <a href="mailto:<?= htmlspecialchars($verified['signer_email_snapshot']) ?>" class="text-decoration-none fw-semibold text-sigma-purple">
                                    <?= htmlspecialchars($verified['signer_email_snapshot'] ?: '-') ?>
                                </a>
                            </div>

                            <div class="col-sm-5 text-muted fw-semibold">
                                <i class="bi bi-calendar-check me-1"></i>Waktu Penandatanganan
                            </div>
                            <div class="col-sm-7 fw-bold" style="color: var(--text-heading);">
                                <?= date('d F Y, H:i:s', strtotime($verified['signed_at'] ?? $verified['created_at'])) ?> WIB
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kartu Stempel Visual Tanda Tangan -->
                <div class="verify-card mb-4">
                    <div class="verify-card-header">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-pen text-sigma-purple fs-5"></i>
                            <span>Stempel Tanda Tangan Digital</span>
                        </div>
                        <span class="badge-sigma badge-sigma-neutral">
                            Halaman <?= htmlspecialchars((string) ($verified['page_number'] ?? '1')) ?>
                        </span>
                    </div>
                    <div class="p-3 p-md-4 text-center">
                        <div class="signature-stamp-box mb-3 d-flex flex-column align-items-center justify-content-center">
                            <?php if (!empty($sigImageSrc)): ?>
                                <img src="<?= $sigImageSrc ?>" alt="Tanda Tangan Digital" class="signature-stamp-img">
                            <?php elseif (($verified['signature_format'] ?? '') === 'qr_only'): ?>
                                <div class="small py-3 text-center">
                                    <i class="bi bi-qr-code fs-1 d-block mb-1 text-sigma-purple"></i>
                                    <span class="badge-sigma badge-sigma-purple">Format: Hanya Kode QR</span>
                                    <div class="text-muted mt-2" style="font-size: 0.76rem;">Disahkan dengan QR verifikasi SIGMA.</div>
                                </div>
                            <?php else: ?>
                                <div class="text-muted small py-3">
                                    <i class="bi bi-file-earmark-check fs-2 d-block mb-1" style="color: var(--sigma-success-text);"></i>
                                    <span>Tanda tangan tercatat di SIGMA.</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex align-items-center justify-content-between gap-2 p-3 rounded border" style="background: var(--sigma-tint-50); border-color: var(--border-subtle) !important;">
                            <div class="text-start">
                                <div class="fw-semibold" style="font-size: 0.8rem; color: var(--text-heading);">
                                    <i class="bi bi-shield-check me-1" style="color: var(--sigma-success-text);"></i>Verifikasi QR Token SIGMA
                                </div>
                                <div class="text-muted" style="font-size: 0.72rem;">Koordinat Slot: (<?= round($verified['x_percent'] ?? 0) ?>%, <?= round($verified['y_percent'] ?? 0) ?>%)</div>
                            </div>
                            <span class="badge-sigma <?= $stampBadgeClass ?>"><?= htmlspecialchars($stampStatusText) ?></span>
                        </div>
                    </div>
                </div>

            </div>

            <!-- KOLOM KANAN: INTEGRITAS DOKUMEN & RANTAI JENJANG -->
            <div class="col-lg-6">

                <div class="verify-card mb-4">
                    <div class="verify-card-header">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-file-earmark-lock2 text-sigma-purple fs-5"></i>
                            <span>Integritas Berkas &amp; Metadata</span>
                        </div>
                        <?php
                        $statusBadgeClass = 'badge-sigma-success';
                        $statusLabel = 'Selesai (Completed)';
                        if ($docStatus === 'signing') {
                            $statusBadgeClass = 'badge-sigma-warning';
                            $statusLabel = 'Sedang Berjalan (Signing)';
                        } elseif ($docStatus === 'approved') {
                            $statusBadgeClass = 'badge-sigma-purple';
                            $statusLabel = 'Disetujui Admin';
                        } elseif ($docStatus === 'rejected') {
                            $statusBadgeClass = 'badge-sigma-danger';
                            $statusLabel = 'Dibatalkan (Rejected)';
                        }
                        ?>
                        <span class="badge-sigma <?= $statusBadgeClass ?>"><?= htmlspecialchars($statusLabel) ?></span>
                    </div>
                    <div class="p-3 p-md-4">
                        <h5 class="fw-bold mb-1" style="color: var(--text-heading);">
                            <?= htmlspecialchars($verified['document_title']) ?>
                        </h5>
                        <?php if (!empty($verified['document_description'])): ?>
                            <p class="text-muted small mb-3">
                                <?= nl2br(htmlspecialchars($verified['document_description'])) ?>
                            </p>
                        <?php else: ?>
                            <p class="text-muted small fst-italic mb-3">Tidak ada deskripsi tambahan.</p>
                        <?php endif; ?>

                        <div class="row g-2 small border-top pt-3 mb-3" style="border-color: var(--border-subtle) !important;">
                            <div class="col-sm-5 text-muted fw-semibold">Pengaju Dokumen</div>
                            <div class="col-sm-7 fw-semibold" style="color: var(--text-heading);">
                                <?= htmlspecialchars($verified['uploader_name']) ?>
                            </div>

                            <div class="col-sm-5 text-muted fw-semibold">Waktu Pengajuan</div>
                            <div class="col-sm-7">
                                <?= date('d M Y, H:i', strtotime($verified['document_created_at'])) ?> WIB
                            </div>

                            <div class="col-sm-5 text-muted fw-semibold">Nama Berkas Asli</div>
                            <div class="col-sm-7 font-mono-hash text-truncate" title="<?= htmlspecialchars($verified['document_file_name']) ?>">
                                <i class="bi bi-file-pdf text-danger me-1"></i><?= htmlspecialchars($verified['document_file_name']) ?>
                            </div>

                            <div class="col-sm-5 text-muted fw-semibold">Alur Tanda Tangan</div>
                            <div class="col-sm-7">
                                <?= ($verified['document_signature_type'] === 'single') ? 'Mandiri (Single Sign)' : 'Berjenjang (Sequential Workflow)' ?>
                            </div>
                        </div>

                        <!-- Hash Integritas SHA-256 -->
                        <div class="mb-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <label class="small fw-bold mb-0" style="color: var(--text-muted);">
                                    <i class="bi bi-hash text-sigma-purple"></i> Hash Integritas SHA-256 Berkas Awal
                                </label>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-sigma-purple fw-semibold no-print" style="font-size: 0.75rem;" onclick="copyToClipboard('<?= htmlspecialchars($verified['document_file_hash'], ENT_QUOTES) ?>', this)">
                                    <i class="bi bi-clipboard me-1"></i>Salin Hash
                                </button>
                            </div>
                            <div class="crypto-box">
                                <?= htmlspecialchars($verified['document_file_hash'] ?: 'Belum dihitung') ?>
                            </div>
                            <div class="text-muted mt-1" style="font-size: 0.72rem; line-height: 1.35;">
                                <i class="bi bi-shield-check text-sigma-purple me-1"></i>
                                Sidik jari berkas saat diunggah.
                            </div>
                        </div>

                        <?php if (!empty($verified['document_final_file_hash'])): ?>
                            <div class="mb-3">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <label class="small fw-bold mb-0" style="color: var(--sigma-success-text);">
                                        <i class="bi bi-patch-check-fill"></i> Hash SHA-256 Final
                                    </label>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold no-print" style="font-size: 0.75rem; color: var(--sigma-success-text);" onclick="copyToClipboard('<?= htmlspecialchars($verified['document_final_file_hash'], ENT_QUOTES) ?>', this)">
                                        <i class="bi bi-clipboard me-1"></i>Salin Hash Final
                                    </button>
                                </div>
                                <div class="crypto-box" style="background: var(--sigma-success-bg); border-color: #a7dfc0; color: var(--sigma-success-text);">
                                    <?= htmlspecialchars($verified['document_final_file_hash']) ?>
                                </div>
                                <div class="text-muted mt-1" style="font-size: 0.72rem; line-height: 1.35;">
                                    Sidik jari berkas setelah ditandatangani.
                                </div>
                            </div>
                        <?php endif; ?>

                        <div>
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <label class="small fw-bold mb-0" style="color: var(--text-muted);">
                                    <i class="bi bi-qr-code text-sigma-purple"></i> Token Verifikasi Unik (UUID)
                                </label>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-sigma-purple fw-semibold no-print" style="font-size: 0.75rem;" onclick="copyToClipboard('<?= htmlspecialchars($verified['verification_token'], ENT_QUOTES) ?>', this)">
                                    <i class="bi bi-clipboard me-1"></i>Salin Token
                                </button>
                            </div>
                            <div class="crypto-box fw-semibold">
                                <?= htmlspecialchars($verified['verification_token']) ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Uji Keutuhan Berkas PDF (Client-Side SHA-256 Anti-Pemalsuan) -->
                <div class="verify-card mb-4 no-print"
                     id="pdfIntegrityCard"
                     data-final-hash="<?= htmlspecialchars(strtolower(trim((string) ($verified['document_final_file_hash'] ?? ''))), ENT_QUOTES, 'UTF-8') ?>"
                     data-original-hash="<?= htmlspecialchars(strtolower(trim((string) ($verified['document_file_hash'] ?? ''))), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="verify-card-header">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-file-earmark-lock2 text-sigma-purple fs-5"></i>
                            <span>Uji Keutuhan Berkas PDF</span>
                        </div>
                        <span class="badge-sigma badge-sigma-purple">Cek Anti-Modifikasi</span>
                    </div>
                    <div class="p-3 p-md-4">
                        <?php if (!empty($verified['document_final_file_hash'])): ?>
                            <p class="text-muted small mb-3" style="line-height: 1.5;">
                                Pilih file PDF yang Anda terima untuk mencocokkan sidik jari <strong>SHA-256</strong>-nya secara otomatis dengan berkas resmi server SIGMA. Perubahan 1 huruf atau coretan sekecil apa pun akan langsung terdeteksi.
                            </p>

                            <label for="pdfIntegrityInput"
                                   id="pdfIntegrityDropzone"
                                   class="d-block p-3 rounded-3 text-center mb-0"
                                   style="border: 1.5px dashed var(--border-strong); background: var(--sigma-tint-50); cursor: pointer; transition: all 0.15s ease;">
                                <div class="mb-1" style="font-size: 1.5rem; color: var(--sigma-purple-700);">
                                    <i class="bi bi-file-earmark-arrow-up"></i>
                                </div>
                                <div class="fw-semibold small" style="color: var(--text-heading);">
                                    Pilih atau Tarik File PDF ke Sini
                                </div>
                                <div class="text-muted" style="font-size: 0.74rem;">
                                    Diproses langsung di perangkat Anda (file tidak dikirim ke server)
                                </div>
                                <input type="file"
                                       id="pdfIntegrityInput"
                                       accept="application/pdf,.pdf"
                                       class="d-none">
                            </label>

                            <div id="pdfIntegrityLoading" class="d-none mt-3 p-3 rounded-3 border small" style="background: var(--sigma-tint-50); border-color: var(--border-subtle) !important; color: var(--text-heading);">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="spinner-border spinner-border-sm text-sigma-purple" role="status" aria-hidden="true"></span>
                                    <span>Menghitung sidik jari SHA-256 berkas PDF...</span>
                                </div>
                            </div>

                            <div id="pdfIntegrityResult" class="d-none mt-3 p-3 rounded-3 border">
                                <div class="d-flex align-items-start gap-2 mb-2">
                                    <i id="pdfIntegrityIcon" class="bi fs-5 flex-shrink-0" style="line-height: 1.2;"></i>
                                    <div>
                                        <div id="pdfIntegrityTitle" class="fw-bold small"></div>
                                        <div id="pdfIntegrityDesc" class="small mt-1" style="line-height: 1.45;"></div>
                                    </div>
                                </div>
                                <div class="pt-2 mt-2 border-top small" style="border-color: rgba(0,0,0,0.08) !important;">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="text-muted" style="font-size: 0.73rem;">Berkas Diuji:</span>
                                        <span id="pdfIntegrityFileName" class="fw-semibold text-truncate ms-2" style="font-size: 0.75rem; max-width: 72%;"></span>
                                    </div>
                                    <div class="text-muted mb-1" style="font-size: 0.73rem;">Hash SHA-256 Berkas Anda:</div>
                                    <div id="pdfIntegrityComputedHash" class="crypto-box" style="font-size: 0.7rem;"></div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="p-3 rounded-3 border small text-muted" style="background: var(--sigma-tint-50); border-color: var(--border-subtle) !important;">
                                <i class="bi bi-hourglass-split text-sigma-purple me-1"></i>
                                Pengecekan keutuhan berkas PDF final akan aktif setelah seluruh tahap penandatanganan selesai dan dokumen final diterbitkan.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($verified['document_signature_type'] === 'sequential' && !empty($allSigners) && count($allSigners) > 1): ?>
                    <div class="verify-card mb-4">
                        <div class="verify-card-header">
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi bi-diagram-3-fill text-sigma-purple fs-5"></i>
                                <span>Rantai Penandatanganan Berjenjang</span>
                            </div>
                            <span class="badge-sigma badge-sigma-purple">
                                <?= count($allSigners) ?> Penandatangan
                            </span>
                        </div>
                        <div class="p-3 p-md-4">
                            <p class="text-muted small mb-3">
                                Status setiap penandatangan:
                            </p>

                            <?php foreach ($allSigners as $idx => $signer):
                                $isCurrentVerified = ($signer['id'] === $verified['document_signer_id']);
                                $signerStatus = $signer['status'];

                                $matchedSig = null;
                                if (!empty($allSignatures)) {
                                    foreach ($allSignatures as $as) {
                                        if ($as['document_signer_id'] === $signer['id']) {
                                            $matchedSig = $as;
                                            break;
                                        }
                                    }
                                }

                                $isCancelledSigner = ($isDocRejected && !in_array($signerStatus, ['signed', 'declined'], true));

                                $stepCircleStyle = 'background: #f1f0f7; color: var(--text-muted); border: 1px solid var(--border-strong);';
                                if ($signerStatus === 'signed') {
                                    $stepCircleStyle = 'background: var(--sigma-success-bg); color: var(--sigma-success-text); border: 1px solid #a7dfc0;';
                                } elseif ($signerStatus === 'declined') {
                                    $stepCircleStyle = 'background: var(--sigma-danger-bg); color: var(--sigma-danger-text);';
                                } elseif ($isCancelledSigner) {
                                    $stepCircleStyle = 'background: #f1f5f9; color: #64748b; border: 1px solid #cbd5e1;';
                                } elseif ($signerStatus === 'pending') {
                                    $stepCircleStyle = 'background: var(--sigma-purple-700); color: #ffffff;';
                                }
                            ?>
                                <div class="chain-item <?= $isCurrentVerified ? 'current-verified' : '' ?>">
                                    <div class="d-flex align-items-center gap-2 overflow-hidden">
                                        <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold small flex-shrink-0" style="width: 32px; height: 32px; font-size: 0.8rem; <?= $stepCircleStyle ?>">
                                            <?php if ($signerStatus === 'signed'): ?>
                                                <i class="bi bi-check-lg"></i>
                                            <?php else: ?>
                                                <?= (int) $signer['step_order'] ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="overflow-hidden">
                                            <div class="fw-bold text-truncate small" style="color: var(--text-heading);">
                                                <?= htmlspecialchars($signer['signer_name']) ?>
                                                <?php if ($isCurrentVerified): ?>
                                                    <span class="badge-sigma badge-sigma-purple ms-1" style="font-size: 0.65rem;">
                                                        Sedang Diverifikasi
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-muted" style="font-size: 0.72rem;">
                                                <?= htmlspecialchars($signer['role_title'] ?: ($signer['signer_position'] ?: 'Penandatangan')) ?>
                                                <?php if ($signerStatus === 'signed' && !empty($signer['signed_at'])): ?>
                                                    &bull; <?= date('d M Y, H:i', strtotime($signer['signed_at'])) ?>
                                                <?php elseif ($signerStatus === 'declined' && !empty($signer['decline_reason'])): ?>
                                                    &bull; <span style="color: var(--sigma-danger-text);">Alasan: <?= htmlspecialchars($signer['decline_reason']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="flex-shrink-0 text-end">
                                        <?php if ($signerStatus === 'signed'): ?>
                                            <?php if ($matchedSig && !empty($matchedSig['verification_token']) && !$isCurrentVerified): ?>
                                                <a href="<?= BASE_URL ?>/verify?token=<?= urlencode($matchedSig['verification_token']) ?>" class="btn-sigma-outline btn-sigma-sm no-print" title="Lihat bukti verifikasi tanda tangan ini">
                                                    <i class="bi bi-shield-check"></i> Cek Token
                                                </a>
                                                <span class="badge-sigma badge-sigma-success d-none d-print-inline-flex">
                                                    <i class="bi bi-check-circle"></i> Sudah TTD
                                                </span>
                                            <?php else: ?>
                                                <span class="badge-sigma badge-sigma-success">
                                                    <i class="bi bi-check-circle"></i> Sudah TTD
                                                </span>
                                            <?php endif; ?>
                                        <?php elseif ($signerStatus === 'declined'): ?>
                                            <span class="badge-sigma badge-sigma-danger">Menolak</span>
                                        <?php elseif ($isCancelledSigner): ?>
                                            <span class="badge-sigma badge-sigma-neutral"><i class="bi bi-dash-circle"></i> Dibatalkan</span>
                                        <?php elseif ($signerStatus === 'pending'): ?>
                                            <span class="badge-sigma badge-sigma-warning">Giliran Aktif</span>
                                        <?php else: ?>
                                            <span class="badge-sigma badge-sigma-neutral">Menunggu</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

            </div>
        </div>

        <!-- Aksi Bawah & Catatan Keabsahan -->
        <div class="verify-card p-3 p-md-4 mt-2">
            <div class="d-flex flex-column flex-sm-row align-items-center justify-content-between gap-3 no-print">
                <a href="<?= BASE_URL ?>/verify" class="btn-sigma-outline btn-sigma-sm">
                    <i class="bi bi-search"></i>
                    <span>Periksa Dokumen / Token Lain</span>
                </a>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn-sigma-navy btn-sigma-sm" onclick="window.print()">
                        <i class="bi bi-printer"></i>
                        <span>Cetak Bukti Verifikasi</span>
                    </button>
                    <?php if (isset($_SESSION['user'])): ?>
                        <a href="<?= BASE_URL ?>/documents" class="btn-sigma-outline btn-sigma-sm">
                            <i class="bi bi-arrow-left"></i>
                            <span>Kembali ke Dokumen</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="text-center text-muted border-top mt-3 pt-3" style="font-size: 0.76rem; line-height: 1.5; border-color: var(--border-subtle) !important;">
                <img src="<?= BASE_URL ?>/assets/img/logo.png" alt="SIGMA" width="18" height="18" style="object-fit: contain; vertical-align: -3px; margin-right: 4px;">
                Diterbitkan otomatis oleh <strong>SIGMA Politeknik Negeri Jakarta</strong>.
            </div>
        </div>

    <?php elseif ($status === 'invalid'): ?>
        <!-- ================================================================= -->
        <!-- STATE 2: DOKUMEN TIDAK TERDAFTAR / TOKEN TIDAK VALID               -->
        <!-- ================================================================= -->
        <div class="verify-hero-badge verify-hero-invalid mb-4 text-center">
            <div class="rounded-circle bg-white d-inline-flex align-items-center justify-content-center shadow mb-2" style="width: 64px; height: 64px; font-size: 2rem; color: var(--sigma-danger-text);">
                <i class="bi bi-shield-x"></i>
            </div>
            <h3 class="fw-bold mb-1 text-white">Dokumen Tidak Terdaftar / Tidak Valid</h3>
            <p class="mb-0 small" style="max-width: 580px; margin: 0 auto; color: rgba(255,255,255,0.85);">
                Token tidak ditemukan atau dokumen sudah dibatalkan.
            </p>
        </div>

        <div class="verify-card p-4 p-md-5 mx-auto" style="max-width: 680px;">
            <div class="alert alert-danger alert-sigma small p-3 mb-4">
                <div class="d-flex align-items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
                    <div>
                        <div class="fw-bold mb-1">Perhatian: Integritas Dokumen Tidak Terverifikasi</div>
                        <div>
                            Periksa kembali token. Jika sudah benar, dokumen ini patut diwaspadai.
                        </div>
                    </div>
                </div>
            </div>

            <div class="mb-4">
                <label class="sigma-form-label">Token yang Anda Masukkan:</label>
                <div class="crypto-box" style="color: var(--sigma-danger-text); border-color: #fecaca; background: #fff5f5;">
                    <?= htmlspecialchars($token) ?>
                </div>
            </div>

            <form action="<?= BASE_URL ?>/verify" method="GET">
                <div class="mb-3">
                    <label class="sigma-form-label">Perbaiki Token</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted"><i class="bi bi-key-fill"></i></span>
                        <input type="text" name="token" class="form-control sigma-input font-mono-hash" value="<?= htmlspecialchars($token) ?>" placeholder="Contoh: 7d6c5b4a-3f2e-1d0c-8e4a-5b6c7d8e9f0a" required autofocus>
                    </div>
                    <div class="form-text text-muted small">
                        Pastikan token lengkap 36 karakter, termasuk tanda strip.
                    </div>
                </div>
                <div class="d-flex flex-column flex-sm-row gap-2 mt-4">
                    <button type="submit" class="btn-sigma-navy flex-grow-1">
                        <i class="bi bi-search"></i>
                        <span>Periksa Ulang</span>
                    </button>
                    <a href="<?= BASE_URL ?>/verify" class="btn-sigma-outline">
                        <i class="bi bi-arrow-clockwise"></i>
                        <span>Reset Form</span>
                    </a>
                </div>
            </form>

            <div class="border-top mt-4 pt-3 text-center text-muted small" style="border-color: var(--border-subtle) !important;">
                Butuh bantuan? Hubungi Sekretariat Jurusan TIK PNJ.
            </div>
        </div>

    <?php else: ?>
        <!-- ================================================================= -->
        <!-- STATE 3: PENCARIAN MANUAL TOKEN VERIFIKASI (ADR-08)                 -->
        <!-- ================================================================= -->
        <div class="verify-hero-badge verify-hero-empty mb-4 text-center">
            <div class="badge px-3 py-2 mb-3" style="background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.22); color: #ffffff; font-size: 0.78rem;">
                <i class="bi bi-mortarboard-fill me-1"></i> SIGMA - Tanda Tangan Digital
            </div>
            <h2 class="fw-bold mb-2 text-white">Verifikasi Keaslian Dokumen Resmi</h2>
            <p class="mb-0 small" style="max-width: 620px; margin: 0 auto; line-height: 1.55; color: rgba(255,255,255,0.82);">
                Cek keaslian tanda tangan digital pada dokumen.
            </p>
        </div>

        <div class="row g-4 justify-content-center">
            <div class="col-lg-7">
                <div class="verify-card p-3 p-md-4">
                    <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom" style="border-color: var(--border-subtle) !important;">
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; font-size: 1.2rem; background: var(--sigma-tint-100); color: var(--sigma-purple-700);">
                            <i class="bi bi-qr-code-scan"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-0" style="color: var(--text-heading);">Cek Keabsahan Token QR</h5>
                            <div class="text-muted small">Masukkan token dari dokumen</div>
                        </div>
                    </div>

                    <form action="<?= BASE_URL ?>/verify" method="GET">
                        <div class="mb-3">
                            <label class="sigma-form-label">
                                Token Verifikasi <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text" style="background: var(--sigma-tint-50); color: var(--sigma-purple-700); border-color: var(--border-strong);"><i class="bi bi-key-fill"></i></span>
                                <input type="text" name="token" class="form-control sigma-input font-mono-hash" placeholder="Contoh: fb7897b6-ab8a-47aa-8659-96146c826f15" required autofocus style="font-size: 0.9rem;">
                            </div>
                            <div class="form-text text-muted small mt-2">
                                <i class="bi bi-info-circle me-1"></i>
                                Token ada di dekat QR pada dokumen. Bisa juga tempel tautan hasil scan QR.
                            </div>
                        </div>

                        <button type="submit" class="btn-sigma-navy w-100 py-2">
                            <i class="bi bi-shield-check"></i>
                            <span>Periksa Keaslian Dokumen Sekarang</span>
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="verify-card p-3 p-md-4 mb-4">
                    <h6 class="fw-bold mb-2" style="color: var(--text-heading);">
                        <i class="bi bi-mortarboard text-sigma-purple me-2"></i>Otoritas Penerbit
                    </h6>
                    <p class="text-muted small mb-3">
                        SIGMA dikelola oleh Jurusan Teknik Informatika dan Komputer, Politeknik Negeri Jakarta.
                    </p>
                    <div class="p-3 rounded-3 border small" style="background: var(--sigma-tint-50); border-color: var(--border-subtle) !important;">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="bi bi-geo-alt-fill text-sigma-purple"></i>
                            <span class="fw-semibold">Gedung AA PNJ, Jl. Prof. DR. G.A. Siwabessy, Kukusan, Kecamatan Beji, Kota Depok, Jawa Barat 16425</span>
                        </div>
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="bi bi-globe text-sigma-purple"></i>
                            <span>https://tik.pnj.ac.id</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-shield-lock-fill text-sigma-purple"></i>
                            <span class="fw-semibold text-sigma-navy">Verifikasi QR Token</span>
                        </div>
                    </div>
                </div>

                <?php if (!isset($_SESSION['user'])): ?>
                    <div class="verify-card p-3 p-md-4 text-center">
                        <div class="text-muted small mb-2">Civitas Akademika PNJ?</div>
                        <a href="<?= BASE_URL ?>/auth" class="btn-sigma-navy w-100">
                            <i class="bi bi-box-arrow-in-right"></i>
                            <span>Masuk ke Akun SIGMA</span>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php endif; ?>

</div>

<script>
function copyToClipboard(text, btnElement) {
    if (!navigator.clipboard) {
        const textArea = document.createElement("textarea");
        textArea.value = text;
        textArea.style.position = "fixed";
        textArea.style.top = "0";
        textArea.style.left = "0";
        textArea.style.opacity = "0";
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        try {
            document.execCommand('copy');
            showCopiedFeedback(btnElement);
        } catch (err) {
            console.error('Gagal menyalin:', err);
        }
        document.body.removeChild(textArea);
        return;
    }

    navigator.clipboard.writeText(text).then(() => {
        showCopiedFeedback(btnElement);
    }).catch(err => {
        console.error('Gagal menyalin clipboard:', err);
    });
}

function showCopiedFeedback(btnElement) {
    const originalHtml = btnElement.innerHTML;
    btnElement.innerHTML = '<i class="bi bi-check2 me-1"></i>Tersalin!';
    setTimeout(() => {
        btnElement.innerHTML = originalHtml;
    }, 2000);
}

// ─────────────────────────────────────────────────────────────────────────
// Uji Keutuhan Berkas PDF (SHA-256 Client-Side: WebCrypto + Fallback FIPS 180-4)
// ─────────────────────────────────────────────────────────────────────────
(function () {
    const card = document.getElementById('pdfIntegrityCard');
    const fileInput = document.getElementById('pdfIntegrityInput');
    const dropzone = document.getElementById('pdfIntegrityDropzone');
    const loadingEl = document.getElementById('pdfIntegrityLoading');
    const resultEl = document.getElementById('pdfIntegrityResult');
    const iconEl = document.getElementById('pdfIntegrityIcon');
    const titleEl = document.getElementById('pdfIntegrityTitle');
    const descEl = document.getElementById('pdfIntegrityDesc');
    const fileNameEl = document.getElementById('pdfIntegrityFileName');
    const hashEl = document.getElementById('pdfIntegrityComputedHash');

    if (!card || !fileInput || !resultEl) {
        return;
    }

    const expectedFinalHash = (card.getAttribute('data-final-hash') || '').trim().toLowerCase();
    const expectedOriginalHash = (card.getAttribute('data-original-hash') || '').trim().toLowerCase();
    const MAX_CHECK_BYTES = 100 * 1024 * 1024; // 100 MB safety cap

    function sha256Fallback(uint8Array) {
        const K = new Uint32Array([
            0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
            0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
            0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
            0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
            0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
            0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
            0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
            0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2
        ]);
        const H = new Uint32Array([
            0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a,
            0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19
        ]);

        const origLen = uint8Array.length;
        const bitLenHi = Math.floor(origLen / 0x20000000);
        const bitLenLo = (origLen << 3) >>> 0;
        const paddedLen = ((origLen + 9 + 63) & ~63);
        const padded = new Uint8Array(paddedLen);
        padded.set(uint8Array);
        padded[origLen] = 0x80;
        const view = new DataView(padded.buffer);
        view.setUint32(paddedLen - 8, bitLenHi, false);
        view.setUint32(paddedLen - 4, bitLenLo, false);

        const W = new Uint32Array(64);
        for (let offset = 0; offset < paddedLen; offset += 64) {
            for (let i = 0; i < 16; i++) {
                W[i] = view.getUint32(offset + i * 4, false);
            }
            for (let i = 16; i < 64; i++) {
                const w15 = W[i - 15];
                const w2 = W[i - 2];
                const s0 = ((w15 >>> 7) | (w15 << 25)) ^ ((w15 >>> 18) | (w15 << 14)) ^ (w15 >>> 3);
                const s1 = ((w2 >>> 17) | (w2 << 15)) ^ ((w2 >>> 19) | (w2 << 13)) ^ (w2 >>> 10);
                W[i] = (W[i - 16] + s0 + W[i - 7] + s1) >>> 0;
            }

            let a = H[0], b = H[1], c = H[2], d = H[3];
            let e = H[4], f = H[5], g = H[6], h = H[7];

            for (let i = 0; i < 64; i++) {
                const S1 = ((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7));
                const ch = (e & f) ^ ((~e) & g);
                const temp1 = (h + S1 + ch + K[i] + W[i]) >>> 0;
                const S0 = ((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10));
                const maj = (a & b) ^ (a & c) ^ (b & c);
                const temp2 = (S0 + maj) >>> 0;

                h = g;
                g = f;
                f = e;
                e = (d + temp1) >>> 0;
                d = c;
                c = b;
                b = a;
                a = (temp1 + temp2) >>> 0;
            }

            H[0] = (H[0] + a) >>> 0;
            H[1] = (H[1] + b) >>> 0;
            H[2] = (H[2] + c) >>> 0;
            H[3] = (H[3] + d) >>> 0;
            H[4] = (H[4] + e) >>> 0;
            H[5] = (H[5] + f) >>> 0;
            H[6] = (H[6] + g) >>> 0;
            H[7] = (H[7] + h) >>> 0;
        }

        let hex = '';
        for (let i = 0; i < 8; i++) {
            hex += H[i].toString(16).padStart(8, '0');
        }
        return hex;
    }

    async function computeSha256Hex(arrayBuffer) {
        if (window.crypto && window.crypto.subtle && typeof window.crypto.subtle.digest === 'function') {
            try {
                const digest = await window.crypto.subtle.digest('SHA-256', arrayBuffer);
                const bytes = new Uint8Array(digest);
                return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
            } catch (err) {
                // Lanjut ke fallback JS murni jika WebCrypto tidak tersedia pada konteks HTTP non-HTTPS
            }
        }
        return sha256Fallback(new Uint8Array(arrayBuffer));
    }

    function renderResult(variant, title, desc, fileName, computedHash) {
        resultEl.classList.remove('d-none');
        fileNameEl.textContent = fileName || '-';
        hashEl.textContent = computedHash || '-';

        if (variant === 'match') {
            resultEl.style.background = 'var(--sigma-success-bg)';
            resultEl.style.borderColor = '#a7dfc0';
            resultEl.style.color = 'var(--sigma-success-text)';
            iconEl.className = 'bi bi-patch-check-fill fs-5 flex-shrink-0';
            hashEl.style.background = '#ffffff';
            hashEl.style.borderColor = '#a7dfc0';
            hashEl.style.color = 'var(--sigma-success-text)';
        } else if (variant === 'original') {
            resultEl.style.background = 'var(--sigma-warning-bg, #fef3c7)';
            resultEl.style.borderColor = '#fcd34d';
            resultEl.style.color = 'var(--sigma-warning-text, #92400e)';
            iconEl.className = 'bi bi-info-circle-fill fs-5 flex-shrink-0';
            hashEl.style.background = '#ffffff';
            hashEl.style.borderColor = '#fcd34d';
            hashEl.style.color = 'var(--sigma-warning-text, #92400e)';
        } else {
            resultEl.style.background = 'var(--sigma-danger-bg, #fef2f2)';
            resultEl.style.borderColor = '#fecaca';
            resultEl.style.color = 'var(--sigma-danger-text, #991b1b)';
            iconEl.className = 'bi bi-exclamation-octagon-fill fs-5 flex-shrink-0';
            hashEl.style.background = '#ffffff';
            hashEl.style.borderColor = '#fecaca';
            hashEl.style.color = 'var(--sigma-danger-text, #991b1b)';
        }

        titleEl.textContent = title;
        descEl.textContent = desc;
    }

    async function handleFile(file) {
        if (!file) {
            return;
        }
        if (file.size <= 0) {
            renderResult('mismatch', 'Berkas Kosong', 'File yang dipilih berukuran 0 byte dan tidak dapat diverifikasi.', file.name, '-');
            return;
        }
        if (file.size > MAX_CHECK_BYTES) {
            renderResult('mismatch', 'Ukuran Berkas Terlalu Besar', 'Batas pengecekan berkas di browser adalah 100 MB.', file.name, '-');
            return;
        }

        if (loadingEl) loadingEl.classList.remove('d-none');
        resultEl.classList.add('d-none');

        try {
            const buffer = await file.arrayBuffer();
            const headerBytes = new Uint8Array(buffer.slice(0, 5));
            const headerStr = String.fromCharCode.apply(null, headerBytes);
            const isPdfMagic = (headerStr === '%PDF-');

            const computedHash = await computeSha256Hex(buffer);

            if (expectedFinalHash !== '' && computedHash === expectedFinalHash) {
                renderResult(
                    'match',
                    'BERKAS 100% ASLI & UTUH',
                    'Sidik jari SHA-256 berkas PDF ini cocok persis dengan dokumen final resmi di server SIGMA. Tidak ada modifikasi, coretan, maupun pemalsuan isi sejak ditandatangani.',
                    file.name,
                    computedHash
                );
            } else if (expectedOriginalHash !== '' && computedHash === expectedOriginalHash) {
                renderResult(
                    'original',
                    'Berkas Awal Sebelum Ditandatangani',
                    'Hash cocok dengan PDF mentah saat pertama kali diunggah (belum berstempel QR/TTD), bukan berkas PDF final hasil penandatanganan.',
                    file.name,
                    computedHash
                );
            } else {
                const extraNote = isPdfMagic
                    ? 'Dokumen ini telah dimodifikasi/dicoret setelah ditandatangani, atau QR Code ditempelkan ke dokumen yang berbeda.'
                    : 'Berkas yang dipilih bukan file PDF resmi yang sesuai (format/isi berbeda total dari dokumen final di server SIGMA).';
                renderResult(
                    'mismatch',
                    'PERINGATAN: BERKAS BERBEDA / TELAH DIMODIFIKASI!',
                    'Hash SHA-256 berkas yang Anda pilih TIDAK COCOK dengan Hash SHA-256 Final di server SIGMA. ' + extraNote,
                    file.name,
                    computedHash
                );
            }
        } catch (err) {
            console.error('Gagal membaca berkas untuk verifikasi SHA-256:', err);
            renderResult('mismatch', 'Gagal Membaca Berkas', 'Terjadi kendala saat membaca file dari perangkat Anda. Silakan pilih ulang berkas PDF.', file.name, '-');
        } finally {
            if (loadingEl) loadingEl.classList.add('d-none');
            fileInput.value = '';
        }
    }

    fileInput.addEventListener('change', function () {
        if (this.files && this.files.length > 0) {
            handleFile(this.files[0]);
        }
    });

    if (dropzone) {
        ['dragenter', 'dragover'].forEach((evt) => {
            dropzone.addEventListener(evt, function (e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.style.borderColor = 'var(--sigma-purple-700)';
                dropzone.style.background = 'var(--sigma-tint-100)';
            });
        });
        ['dragleave', 'drop'].forEach((evt) => {
            dropzone.addEventListener(evt, function (e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.style.borderColor = 'var(--border-strong)';
                dropzone.style.background = 'var(--sigma-tint-50)';
            });
        });
        dropzone.addEventListener('drop', function (e) {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                handleFile(e.dataTransfer.files[0]);
            }
        });
    }
})();
</script>

<?php
require_once __DIR__ . '/../layout/footer.php';
?>
