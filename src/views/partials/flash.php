<?php

declare(strict_types=1);

/**
 * Partial banner umpan balik keberhasilan atau kegagalan operasi.
 *
 * Variabel opsional:
 * - ?array $flash ['type' => 'success'|'error', 'message' => string]
 * - ?array $notice ['type' => 'success'|'error', 'message' => string]
 */
$activeAlert = $flash ?? ($notice ?? null);

if ($activeAlert !== null):
    $isError = ($activeAlert['type'] ?? '') === 'error';
    $alertRole = $isError ? 'alert' : 'status';
    $alertClass = $isError ? 'alert-error' : 'alert-success';
?>
    <div class="alert <?= e($alertClass) ?>" role="<?= e($alertRole) ?>" aria-live="polite" data-alert>
        <div class="alert-content">
            <span class="alert-icon" aria-hidden="true"><?= $isError ? '!' : '✓' ?></span>
            <span><?= e((string) ($activeAlert['message'] ?? '')) ?></span>
        </div>
        <button
            type="button"
            class="alert-close"
            data-dismiss-alert
            aria-label="Tutup notifikasi"
        >&times;</button>
    </div>
<?php endif; ?>
