<?php

declare(strict_types=1);

/**
 * Partial komponen Form Tambah Tugas MVP.
 *
 * Variabel yang diharapkan:
 * - string $oldTitle
 * - string $oldDescription
 */
$initialTitleLen = function_exists('mb_strlen')
    ? mb_strlen($oldTitle, 'UTF-8')
    : strlen($oldTitle);
?>
<section id="form-tambah-tugas" class="card section-card" aria-labelledby="heading-add-task">
    <div class="section-head">
        <h2 id="heading-add-task">Tambah Tugas Baru</h2>
        <p class="section-desc">Catat tugas yang perlu Anda selesaikan.</p>
    </div>

    <form
        action="<?= e(appPath('/actions/task_create.php')) ?>"
        method="POST"
        class="task-form"
        data-submit-guard
        novalidate
    >
        <?= csrfField() ?>

        <div class="form-group">
            <div class="label-row">
                <label for="title">Judul Tugas <span class="required-mark" aria-hidden="true">*</span></label>
                <span id="title-counter" class="char-counter" aria-live="polite">
                    <?= e($initialTitleLen) ?> / 150
                </span>
            </div>
            <input
                type="text"
                id="title"
                name="title"
                value="<?= e($oldTitle) ?>"
                maxlength="150"
                required
                aria-describedby="title-hint title-counter"
                data-char-count="150"
                data-char-target="title-counter"
                placeholder="Contoh: Kirim laporan proyek sebelum jam 5"
            >
            <small id="title-hint" class="hint">Wajib diisi, maksimal 150 karakter.</small>
        </div>

        <div class="form-group">
            <label for="description">Deskripsi <span class="optional-mark">(Opsional)</span></label>
            <textarea
                id="description"
                name="description"
                rows="3"
                aria-describedby="desc-hint"
                placeholder="Tambahkan detail atau langkah pengerjaan jika diperlukan..."
            ><?= e($oldDescription) ?></textarea>
            <small id="desc-hint" class="hint">Boleh dikosongkan untuk tugas singkat.</small>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Tambah Tugas</button>
        </div>
    </form>
</section>
