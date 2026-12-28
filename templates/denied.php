<?php

declare(strict_types=1);

use OCA\FlzDataProtection\AppInfo\Application;

style(Application::APP_ID, 'style');
?>
<main class="section" aria-labelledby="flz-data-protection-denied-heading">
    <h1 id="flz-data-protection-denied-heading"><?php p($l->t('Zugriff verweigert')); ?></h1>
    <p><?php p($l->t('Dieser Bereich steht nur nativen Nextcloud-Admins zur Verfügung.')); ?></p>
</main>
