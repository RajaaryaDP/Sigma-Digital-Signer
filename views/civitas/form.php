<?php
$title = ($isEdit ? 'Ubah' : 'Tambah') . ' Data Civitas — SIGMA';
require_once __DIR__ . '/../layout/header.php';
?>

<style>
    .prodi-check-item {
        background: #fff;
        border: 1px solid var(--border-subtle) !important;
        transition: all 0.15s ease;
    }
    .prodi-check-item.prodi-item-active {
        background: var(--sigma-tint-50) !important;
        border-color: var(--sigma-purple-600) !important;
        box-shadow: 0 0 0 1px var(--sigma-purple-600);
    }
    .dept-group-box-active {
        border-color: var(--sigma-purple-600) !important;
        box-shadow: 0 0 0 1px rgba(120, 98, 158, 0.25);
    }
</style>

<div class="row justify-content-center">
    <div class="col-lg-9 col-xl-8">
        <!-- Back Link -->
        <div class="mb-3">
            <a href="<?= BASE_URL ?>/civitas" class="text-decoration-none small d-inline-flex align-items-center gap-2" style="color: var(--text-muted);">
                <i class="bi bi-arrow-left"></i>
                <span>Kembali ke Master Data Civitas</span>
            </a>
        </div>

        <!-- Form Card -->
        <div class="card-sigma mb-4">
            <div class="card-sigma-header py-3 px-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                         style="width: 38px; height: 38px; background: var(--sigma-tint-100); color: var(--sigma-purple-700);">
                        <i class="bi <?= $isEdit ? 'bi-pencil-square' : 'bi-person-plus-fill' ?>"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0" style="color: var(--text-heading);"><?= $isEdit ? 'Ubah Data Civitas' : 'Tambah Civitas Kampus' ?></h5>
                        
                    </div>
                </div>
            </div>

            <div class="card-sigma-body p-4">
                <form action="<?= $isEdit ? BASE_URL . '/civitas/' . htmlspecialchars($id) . '/update' : BASE_URL . '/civitas/store' ?>" method="POST">
                    <?= Csrf::field() ?>

                    <!-- Section 1: Kategori & Identitas Utama -->
                    <div class="mb-4">
                        <div class="fw-bold small text-uppercase mb-3 pb-2 border-bottom" style="letter-spacing: 0.05em; color: var(--sigma-purple-600); border-color: var(--border-subtle) !important;">
                            1. Kategori &amp; Identitas Utama
                        </div>

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="sigma-form-label">Kategori Civitas <span class="text-danger">*</span></label>
                                <select name="type" class="form-select sigma-input <?= isset($errors['type']) ? 'is-invalid' : '' ?>" required>
                                    <option value="mahasiswa" <?= ($values['type'] ?? '') === 'mahasiswa' ? 'selected' : '' ?>>Mahasiswa</option>
                                    <option value="dosen" <?= ($values['type'] ?? '') === 'dosen' ? 'selected' : '' ?>>Dosen</option>
                                    <option value="tendik" <?= ($values['type'] ?? '') === 'tendik' ? 'selected' : '' ?>>Tenaga Kependidikan</option>
                                </select>
                                <?php if (isset($errors['type'])): ?>
                                    <div class="invalid-feedback small"><?= htmlspecialchars($errors['type']) ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-8">
                                <label class="sigma-form-label">Nomor Identitas (NIM / NIP) <span class="text-danger">*</span></label>
                                <input type="text" name="identifier"
                                       class="form-control sigma-input <?= isset($errors['identifier']) ? 'is-invalid' : '' ?>"
                                       placeholder="Contoh: 220101001 (NIM) atau 19800101... (NIP)"
                                       value="<?= htmlspecialchars($values['identifier'] ?? '') ?>" required>
                                <?php if (isset($errors['identifier'])): ?>
                                    <div class="invalid-feedback small"><?= htmlspecialchars($errors['identifier']) ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="col-12">
                                <label class="sigma-form-label">Nama Lengkap &amp; Gelar Resmi <span class="text-danger">*</span></label>
                                <input type="text" name="name"
                                       class="form-control sigma-input <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                                       placeholder="Nama lengkap beserta gelar"
                                       value="<?= htmlspecialchars($values['name'] ?? '') ?>" required>
                                <?php if (isset($errors['name'])): ?>
                                    <div class="invalid-feedback small"><?= htmlspecialchars($errors['name']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: Penugasan & Unit Kerja -->
                    <div class="mb-4">
                        <div class="fw-bold small text-uppercase mb-3 pb-2 border-bottom" style="letter-spacing: 0.05em; color: var(--sigma-purple-600); border-color: var(--border-subtle) !important;">
                            2. Penugasan, Jurusan &amp; Program Studi
                        </div>

                        <?php
                            $selectedDeptId   = $values['raw_department_id'] ?? ($values['department_id'] ?? '');
                            $selectedProdiIds = array_map('strval', $values['study_program_ids'] ?? []);
                            $deptList         = $departmentsWithProdi ?? [];
                        ?>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="sigma-form-label">Pilih Master Jurusan <small style="color: var(--text-muted);">(Disarankan untuk Dosen/Mahasiswa)</small></label>
                                <select name="department_id" id="civitasDepartmentId"
                                        class="form-select sigma-input <?= isset($errors['department_id']) ? 'is-invalid' : '' ?>">
                                    <option value="">-- Unit Kerja Non-Jurusan / Isi Manual --</option>
                                    <?php foreach ($deptList as $dept): ?>
                                        <option value="<?= htmlspecialchars($dept['id']) ?>"
                                                data-dept-name="<?= htmlspecialchars($dept['name']) ?>"
                                                <?= ($selectedDeptId === $dept['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($dept['name']) ?><?= !empty($dept['code']) ? ' (' . htmlspecialchars($dept['code']) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['department_id'])): ?>
                                    <div class="invalid-feedback small"><?= htmlspecialchars($errors['department_id']) ?></div>
                                <?php endif; ?>
                                <div class="form-text small" style="color: var(--text-muted);">
                                    Kelola daftar jurusan &amp; prodi di menu <a href="<?= BASE_URL ?>/departments" class="fw-semibold text-decoration-none" style="color: var(--sigma-violet-600);">Jurusan &amp; Prodi</a>.
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="sigma-form-label">Nama Jurusan / Unit Kerja <span class="text-danger">*</span></label>
                                <input type="text" name="department" id="civitasDepartmentText"
                                       class="form-control sigma-input <?= isset($errors['department']) ? 'is-invalid' : '' ?>"
                                       placeholder="Contoh: Teknik Informatika dan Komputer atau Subbag Akademik"
                                       value="<?= htmlspecialchars($values['department'] ?? '') ?>" required>
                                <?php if (isset($errors['department'])): ?>
                                    <div class="invalid-feedback small"><?= htmlspecialchars($errors['department']) ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="col-12">
                                <div class="border rounded-3 p-3 <?= isset($errors['study_program_ids']) ? 'border-danger' : '' ?>" id="prodiAssignmentCard" style="background: var(--sigma-tint-50); <?= isset($errors['study_program_ids']) ? '' : 'border-color: var(--border-subtle) !important;' ?>">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <div>
                                            <label class="sigma-form-label mb-0">
                                                Program Studi
                                            </label>
                                            <div class="small" style="color: var(--text-muted);" id="prodiHelpText">
                                                Dosen boleh memilih lebih dari 1 prodi.
                                            </div>
                                        </div>
                                        <span class="badge-sigma badge-sigma-purple" id="selectedProdiCountBadge">
                                            <?= count($selectedProdiIds) ?> Prodi dipilih
                                        </span>
                                    </div>
                                    <?php if (isset($errors['study_program_ids'])): ?>
                                        <div class="invalid-feedback small d-block mb-2"><?= htmlspecialchars($errors['study_program_ids'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>

                                    <?php if (empty($deptList)): ?>
                                        <div class="small py-2" style="color: var(--text-muted);">
                                            Belum ada master Jurusan/Prodi. <a href="<?= BASE_URL ?>/departments/create" class="fw-semibold text-decoration-none" style="color: var(--sigma-violet-600);">Tambah Jurusan &amp; Prodi</a> terlebih dahulu.
                                        </div>
                                    <?php else: ?>
                                        <div class="row g-2 mt-1">
                                            <?php foreach ($deptList as $dept): ?>
                                                <?php $prodiItems = $dept['study_programs'] ?? []; ?>
                                                <?php if (empty($prodiItems)) continue; ?>
                                                <div class="col-12 dept-prodi-group" data-dept-id="<?= htmlspecialchars($dept['id']) ?>">
                                                    <div class="border rounded-3 bg-white p-3" style="border-color: var(--border-subtle) !important;">
                                                        <div class="fw-semibold small text-sigma-purple mb-2 d-flex align-items-center gap-2">
                                                            <i class="bi bi-building"></i>
                                                            <span><?= htmlspecialchars($dept['name']) ?></span>
                                                            <?php if (!empty($dept['code'])): ?>
                                                                <span class="badge-sigma badge-sigma-neutral"><?= htmlspecialchars($dept['code']) ?></span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="row g-2">
                                                            <?php foreach ($prodiItems as $pr): ?>
                                                                <?php $isChecked = in_array((string) $pr['id'], $selectedProdiIds, true); ?>
                                                                <div class="col-md-6">
                                                                    <label class="d-flex align-items-start gap-2 p-2 rounded border prodi-check-item <?= $isChecked ? 'prodi-item-active' : '' ?>" style="cursor: pointer;">
                                                                        <input type="checkbox"
                                                                               name="study_program_ids[]"
                                                                               value="<?= htmlspecialchars($pr['id']) ?>"
                                                                               data-dept-id="<?= htmlspecialchars($dept['id']) ?>"
                                                                               class="form-check-input mt-1 flex-shrink-0 prodi-checkbox"
                                                                               <?= $isChecked ? 'checked' : '' ?>>
                                                                        <span class="small lh-sm">
                                                                            <span class="fw-medium d-block" style="color: var(--text-heading);">
                                                                                <?= htmlspecialchars($pr['name']) ?>
                                                                            </span>
                                                                            <span style="font-size: 0.75rem; color: var(--text-muted);">
                                                                                <?= !empty($pr['degree']) ? htmlspecialchars($pr['degree']) : 'Prodi' ?><?= !empty($pr['code']) ? ' &bull; ' . htmlspecialchars($pr['code']) : '' ?>
                                                                            </span>
                                                                        </span>
                                                                    </label>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="sigma-form-label">Jabatan / Peran Resmi <span class="text-danger">*</span></label>
                                <input type="text" name="position"
                                       class="form-control sigma-input <?= isset($errors['position']) ? 'is-invalid' : '' ?>"
                                       placeholder="Contoh: Ketua Jurusan, Dosen Pembimbing, Mahasiswa Aktif"
                                       value="<?= htmlspecialchars($values['position'] ?? '') ?>" required>
                                <?php if (isset($errors['position'])): ?>
                                    <div class="invalid-feedback small"><?= htmlspecialchars($errors['position']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Kontak Institusi -->
                    <div class="mb-4">
                        <div class="fw-bold small text-uppercase mb-3 pb-2 border-bottom" style="letter-spacing: 0.05em; color: var(--sigma-purple-600); border-color: var(--border-subtle) !important;">
                            3. Kontak Resmi
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="sigma-form-label">Alamat Email <span class="text-danger">*</span></label>
                                <input type="email" name="email"
                                       class="form-control sigma-input <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                                       placeholder="nama@stu.pnj.ac.id, nama@pnj.ac.id, atau nama@gmail.com"
                                       value="<?= htmlspecialchars($values['email'] ?? '') ?>" required>
                                <div class="form-text small" style="color: var(--text-muted);">
                                    Domain: <code>@stu.pnj.ac.id</code>, <code>@pnj.ac.id</code>, <code>@gmail.com</code>, atau <code>@sigma.local</code>.
                                </div>
                                <?php if (isset($errors['email'])): ?>
                                    <div class="invalid-feedback small"><?= htmlspecialchars($errors['email']) ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-6">
                                <label class="sigma-form-label">Nomor Kontak / WhatsApp <small style="color: var(--text-muted);">(Opsional)</small></label>
                                <input type="text" name="phone"
                                       class="form-control sigma-input <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                                       placeholder="Contoh: 081234567890"
                                       value="<?= htmlspecialchars($values['phone'] ?? '') ?>">
                                <?php if (isset($errors['phone'])): ?>
                                    <div class="invalid-feedback small"><?= htmlspecialchars($errors['phone']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="d-flex justify-content-end gap-2 pt-3 border-top" style="border-color: var(--border-subtle) !important;">
                        <a href="<?= BASE_URL ?>/civitas" class="btn-sigma-outline px-4 text-decoration-none">
                            Batal
                        </a>
                        <button type="submit" class="btn-sigma-navy px-4">
                            <i class="bi <?= $isEdit ? 'bi-check-lg' : 'bi-plus-circle' ?>"></i>
                            <span><?= $isEdit ? 'Perbarui Data' : 'Simpan Data Civitas' ?></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const typeSelect   = document.querySelector('select[name="type"]');
    const deptSelect   = document.getElementById('civitasDepartmentId');
    const deptText     = document.getElementById('civitasDepartmentText');
    const prodiHelp    = document.getElementById('prodiHelpText');
    const countBadge   = document.getElementById('selectedProdiCountBadge');
    const checkboxes   = document.querySelectorAll('.prodi-checkbox');
    const deptGroups   = document.querySelectorAll('.dept-prodi-group');

    function syncDepartmentText() {
        if (!deptSelect || !deptText) return;
        const opt = deptSelect.options[deptSelect.selectedIndex];
        const deptName = opt ? opt.getAttribute('data-dept-name') : '';
        if (deptName) {
            deptText.value = deptName;
        }
        highlightDeptGroups();
    }

    function highlightDeptGroups() {
        const activeDept = deptSelect ? deptSelect.value : '';
        deptGroups.forEach(group => {
            const box = group.firstElementChild;
            if (!box) return;
            if (activeDept && group.getAttribute('data-dept-id') === activeDept) {
                box.classList.add('dept-group-box-active');
            } else {
                box.classList.remove('dept-group-box-active');
            }
        });
    }

    function updateProdiStats() {
        let checkedCount = 0;
        checkboxes.forEach(cb => {
            const label = cb.closest('.prodi-check-item');
            if (cb.checked) {
                checkedCount++;
                if (label) {
                    label.classList.add('prodi-item-active');
                }
            } else {
                if (label) {
                    label.classList.remove('prodi-item-active');
                }
            }
        });
        if (countBadge) {
            countBadge.textContent = checkedCount + ' Prodi dipilih';
        }
    }

    function enforceProdiRules(changedCheckbox) {
        const currentType = typeSelect ? typeSelect.value : '';
        const activeDept  = deptSelect ? deptSelect.value : '';

        // 1. Jika Master Jurusan dipilih, hapus centang prodi yang berasal dari jurusan lain (BUG-34)
        if (activeDept) {
            checkboxes.forEach(cb => {
                if (cb.checked && cb.getAttribute('data-dept-id') !== activeDept) {
                    cb.checked = false;
                }
            });
        }

        // 2. Jika kategori Mahasiswa, batasi pilihan maksimal 1 Program Studi (BUG-34)
        if (currentType === 'mahasiswa') {
            let keptOne = false;
            if (changedCheckbox && changedCheckbox.checked) {
                checkboxes.forEach(cb => {
                    if (cb !== changedCheckbox && cb.checked) {
                        cb.checked = false;
                    }
                });
            } else {
                checkboxes.forEach(cb => {
                    if (cb.checked) {
                        if (!keptOne) {
                            keptOne = true;
                        } else {
                            cb.checked = false;
                        }
                    }
                });
            }
        }

        updateProdiStats();
    }

    function updateProdiHintByType(shouldEnforce) {
        if (!typeSelect || !prodiHelp) return;
        if (typeSelect.value === 'dosen') {
            prodiHelp.textContent = 'Dosen boleh memilih lebih dari 1 prodi dalam jurusannya.';
        } else if (typeSelect.value === 'mahasiswa') {
            prodiHelp.textContent = 'Mahasiswa hanya dapat memilih maksimal 1 program studi sesuai jurusannya.';
        } else {
            prodiHelp.textContent = 'Opsional untuk tendik (sesuai jurusan jika dipilih).';
        }
        if (shouldEnforce) {
            enforceProdiRules(null);
        } else {
            updateProdiStats();
        }
    }

    if (deptSelect) {
        deptSelect.addEventListener('change', function () {
            syncDepartmentText();
            enforceProdiRules(null);
        });
    }
    if (typeSelect) {
        typeSelect.addEventListener('change', function () {
            updateProdiHintByType(true);
        });
    }
    checkboxes.forEach(cb => {
        cb.addEventListener('change', function () {
            if (cb.checked) {
                const prodiDeptId = cb.getAttribute('data-dept-id');
                // Jika jurusan belum dipilih atau berbeda dari prodi yang baru dicentang, selaraskan otomatis
                if (deptSelect && prodiDeptId && deptSelect.value !== prodiDeptId) {
                    deptSelect.value = prodiDeptId;
                    syncDepartmentText();
                }
            }
            enforceProdiRules(cb);
        });
    });

    highlightDeptGroups();
    updateProdiHintByType(false);
});
</script>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
