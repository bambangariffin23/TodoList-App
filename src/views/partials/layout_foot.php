<?php

declare(strict_types=1);

/**
 * Partial penutup dokumen HTML5.
 *
 * Variabel opsional:
 * - string $appName
 */
?>
    <footer class="app-footer">
        <p><?= e($appName ?? 'To-Do List Web App') ?></p>
    </footer>
</body>
</html>
