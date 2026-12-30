<?php

declare(strict_types=1);

use OCA\FlzDataProtection\AppInfo\Application;

script(Application::APP_ID, 'first-start');
style(Application::APP_ID, 'style');

$dpoSetup = is_array($_['dpoSetup'] ?? null) ? $_['dpoSetup'] : [];
?>
<main id="flz-data-protection-first-start" class="section" aria-labelledby="flz-data-protection-first-start-heading">
    <?php require __DIR__ . '/partials/frontend/first-start-panel.php'; ?>
</main>
