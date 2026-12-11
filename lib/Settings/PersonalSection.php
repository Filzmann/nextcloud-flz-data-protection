<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Settings;

use OCA\FlzDataProtection\AppInfo\Application;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

final class PersonalSection implements IIconSection {
    public function __construct(private IURLGenerator $url, private IL10N $l10n) {}

    public function getIcon(): string {
        return $this->url->imagePath(Application::APP_ID, 'app.svg');
    }

    public function getID(): string {
        return Application::APP_ID;
    }

    public function getName(): string {
        return $this->l10n->t('Datenschutz');
    }

    public function getPriority(): int {
        return 60;
    }
}
