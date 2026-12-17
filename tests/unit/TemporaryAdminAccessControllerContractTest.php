<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Controller\TemporaryAdminAccessController;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessController as SharedTemporaryAdminAccessController;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessDeniedException;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCP\AppFramework\Http\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

if (!is_subclass_of(TemporaryAdminAccessController::class, SharedTemporaryAdminAccessController::class)) {
    throw new RuntimeException('Der lokale Controller muss die Kategorie-A-AdminAccess-API aus dem flz_shared-Bundle erweitern.');
}

$service = new class implements TemporaryAdminAccessManager {
    public string $mode = 'allowed';
    public int $mutations = 0;
    public function state(): array {
        if ($this->mode === 'denied') throw new TemporaryAdminAccessDeniedException('Zugriff verweigert.');
        return ['maxDurationMinutes' => 1440, 'history' => []];
    }
    public function activate(string $targetUid, int $durationMinutes): array {
        if ($this->mode === 'invalid') throw new InvalidArgumentException('Die Freigabedauer muss zwischen 1 und 1440 Minuten liegen.');
        if ($this->mode === 'failed') throw new LogicException('storage unavailable');
        $this->mutations++;
        return ['id' => 1, 'targetUid' => $targetUid, 'grantedBy' => 'operator', 'startsAt' => new DateTimeImmutable('2026-08-25T10:00:00+00:00'), 'endsAt' => new DateTimeImmutable('2026-08-25T11:00:00+00:00'), 'revokedAt' => null, 'revokedBy' => null];
    }
    public function revoke(string $targetUid): bool {
        if ($this->mode === 'invalid') throw new InvalidArgumentException('Zielkonto ist keine aktuelle Nextcloud-Administration.');
        $this->mutations++;
        return true;
    }
    public function canManageGrants(): bool { return true; }
    public function currentAdminNeedsGrant(): bool { return false; }
};
$logger = new class implements LoggerInterface {
    public array $errors = [];
    public function emergency(string|Stringable $message, array $context = []): void {}
    public function alert(string|Stringable $message, array $context = []): void {}
    public function critical(string|Stringable $message, array $context = []): void {}
    public function error(string|Stringable $message, array $context = []): void { $this->errors[] = (string)$message; }
    public function warning(string|Stringable $message, array $context = []): void {}
    public function notice(string|Stringable $message, array $context = []): void {}
    public function info(string|Stringable $message, array $context = []): void {}
    public function debug(string|Stringable $message, array $context = []): void {}
    public function log(mixed $level, string|Stringable $message, array $context = []): void {}
};
$controller = new TemporaryAdminAccessController(new class implements IRequest {}, $service, $logger);

foreach (['status', 'activate', 'revoke'] as $method) {
    if (!method_exists($controller, $method)) throw new RuntimeException('Adminfreigabe-Controllervertrag fehlt: ' . $method);
    $reflection = new ReflectionMethod(TemporaryAdminAccessController::class, $method);
    if ($reflection->getAttributes(NoAdminRequired::class) === []) {
        throw new RuntimeException('Datenschutzbeauftragte ohne nativen Adminstatus erreichen ' . $method . ' nicht.');
    }
}
$statusMethod = new ReflectionMethod(TemporaryAdminAccessController::class, 'status');
if ($statusMethod->getAttributes(NoCSRFRequired::class) === []) throw new RuntimeException('Nur der read-only Status darf CSRF-frei sein.');
foreach (['activate', 'revoke'] as $method) {
    if ((new ReflectionMethod(TemporaryAdminAccessController::class, $method))->getAttributes(NoCSRFRequired::class) !== []) {
        throw new RuntimeException('Schreibende Adminfreigabe wurde CSRF-frei geschaltet.');
    }
}

if ($controller->status()->getData()['maxDurationMinutes'] !== 1440) throw new RuntimeException('Status liefert die 24-Stunden-Grenze nicht.');
$response = $controller->activate('admin-target', 60);
if ($response->getStatus() !== Http::STATUS_OK || $response->getData()['grant']['targetUid'] !== 'admin-target' || $response->getData()['grant']['endsAt'] !== '2026-08-25T11:00:00+00:00') {
    throw new RuntimeException('Gültige Freigabe wird nicht sicher serialisiert.');
}
$service->mode = 'invalid';
$before = $service->mutations;
if ($controller->activate('admin-target', 1441)->getStatus() !== Http::STATUS_BAD_REQUEST || $service->mutations !== $before) throw new RuntimeException('Ungültige Freigabe wird nicht mutationsfrei abgewiesen.');
if ($controller->revoke('ordinary')->getStatus() !== Http::STATUS_BAD_REQUEST || $service->mutations !== $before) throw new RuntimeException('Ungültiger Widerruf wird nicht mutationsfrei abgewiesen.');
$service->mode = 'denied';
if ($controller->status()->getStatus() !== Http::STATUS_FORBIDDEN) throw new RuntimeException('Nicht berechtigte Konten dürfen den Freigabestatus nicht lesen.');
$service->mode = 'failed';
if ($controller->activate('admin-target', 60)->getStatus() !== Http::STATUS_INTERNAL_SERVER_ERROR || $logger->errors === []) throw new RuntimeException('Persistenzfehler wird nicht sicher diagnostiziert.');

echo "Data Protection temporary admin access controller contract passed.\n";
