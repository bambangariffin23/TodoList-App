'use strict';

document.addEventListener('DOMContentLoaded', function () {
    initAlertDismiss();
    initCharacterCounters();
    initPasswordToggles();
    initDeleteConfirmation();
    initSubmitGuards();
});

/**
 * Mengaktifkan tombol tutup pada banner umpan balik.
 */
function initAlertDismiss() {
    var dismissButtons = document.querySelectorAll('[data-dismiss-alert]');
    dismissButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            var alertBox = button.closest('[data-alert]');
            if (alertBox) {
                alertBox.remove();
            }
        });
    });
}

/**
 * Memperbarui penghitung karakter pada input judul tugas (maks. 150).
 */
function initCharacterCounters() {
    var inputs = document.querySelectorAll('[data-char-count]');
    inputs.forEach(function (input) {
        var max = parseInt(input.getAttribute('data-char-count') || '150', 10);
        var targetId = input.getAttribute('data-char-target');
        var counterEl = targetId ? document.getElementById(targetId) : null;
        if (!counterEl) {
            return;
        }

        var update = function () {
            var currentLen = Array.from(input.value).length;
            counterEl.textContent = currentLen + ' / ' + max;
            if (currentLen >= max) {
                counterEl.classList.add('is-limit');
            } else {
                counterEl.classList.remove('is-limit');
            }
        };

        input.addEventListener('input', update);
        update();
    });
}

/**
 * Tombol aksesibel untuk menampilkan/menyembunyikan input password.
 */
function initPasswordToggles() {
    var toggles = document.querySelectorAll('[data-toggle-password]');
    toggles.forEach(function (button) {
        var targetId = button.getAttribute('data-toggle-password');
        var input = targetId ? document.getElementById(targetId) : null;
        if (!input) {
            return;
        }

        button.addEventListener('click', function () {
            var showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            button.setAttribute('aria-pressed', showing ? 'false' : 'true');
            button.textContent = showing ? 'Lihat' : 'Tutup';
        });
    });
}

/**
 * Konfirmasi penghapusan tugas menggunakan <dialog> HTML5 dengan fallback window.confirm().
 */
function initDeleteConfirmation() {
    var deleteForms = document.querySelectorAll('[data-delete-form]');
    if (deleteForms.length === 0) {
        return;
    }

    var dialog = document.getElementById('delete-confirm-dialog');
    var nameTarget = dialog ? dialog.querySelector('[data-dialog-task-name]') : null;
    var cancelBtn = dialog ? dialog.querySelector('[data-dialog-cancel]') : null;
    var confirmBtn = dialog ? dialog.querySelector('[data-dialog-confirm]') : null;
    var pendingForm = null;

    var supportsDialog = Boolean(dialog && typeof dialog.showModal === 'function');

    if (supportsDialog && cancelBtn && confirmBtn) {
        cancelBtn.addEventListener('click', function () {
            pendingForm = null;
            dialog.close();
        });

        confirmBtn.addEventListener('click', function () {
            if (pendingForm) {
                var formToSubmit = pendingForm;
                pendingForm = null;
                dialog.close();
                formToSubmit.submit();
            }
        });

        dialog.addEventListener('cancel', function () {
            pendingForm = null;
        });
    }

    deleteForms.forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var title = form.getAttribute('data-task-title') || 'ini';

            if (!supportsDialog) {
                if (!window.confirm('Yakin ingin menghapus tugas "' + title + '"?')) {
                    event.preventDefault();
                }
                return;
            }

            event.preventDefault();
            pendingForm = form;
            if (nameTarget) {
                nameTarget.textContent = '"' + title + '"';
            }
            dialog.showModal();
            if (cancelBtn) {
                cancelBtn.focus();
            }
        });
    });
}

/**
 * Mencegah pengiriman ganda tidak sengaja saat form diproses.
 */
function initSubmitGuards() {
    var guardedForms = document.querySelectorAll('[data-submit-guard]');
    guardedForms.forEach(function (form) {
        form.addEventListener('submit', function () {
            var submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn && !submitBtn.disabled) {
                submitBtn.disabled = true;
            }
        });
    });
}
