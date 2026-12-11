<?php

declare(strict_types=1);

use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Settings\AdminSection;
use OCA\FlzDataProtection\Settings\PersonalSection;
use OCA\FlzDataProtection\Tests\Support\FakeL10N;

$urls = new class implements \OCP\IURLGenerator {
    public function imagePath(string $appName, string $file): string
    {
        return '/apps/' . $appName . '/img/' . $file;
    }

    public function linkToRoute(string $routeName, array $arguments = []): string
    {
        return '/index.php/apps/' . $routeName;
    }

    public function linkToRouteAbsolute(string $routeName, array $arguments = []): string
    {
        return 'https://nextcloud.example.test/index.php/route/' . $routeName;
    }
};

$adminSection = new AdminSection($urls, new FakeL10N());
if ($adminSection->getID() !== Application::APP_ID) {
    throw new RuntimeException('AdminSection meldet nicht die kanonische App-ID.');
}
if ($adminSection->getName() !== 'Datenschutz-Center') {
    throw new RuntimeException('AdminSection-Name wird nicht ueber OCP\\IL10N lokalisiert: ' . $adminSection->getName());
}
if (!str_contains($adminSection->getIcon(), 'app.svg')) {
    throw new RuntimeException('AdminSection-Icon verweist nicht auf app.svg.');
}

$personalSection = new PersonalSection($urls, new FakeL10N());
if ($personalSection->getID() !== Application::APP_ID) {
    throw new RuntimeException('PersonalSection meldet nicht die kanonische App-ID.');
}
if ($personalSection->getName() !== 'Datenschutz') {
    throw new RuntimeException('PersonalSection-Name wird nicht ueber OCP\\IL10N lokalisiert: ' . $personalSection->getName());
}

echo "Settings section DI tests passed\n";
