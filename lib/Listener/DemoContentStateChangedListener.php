<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Listener;

use OCA\FlzDataProtection\Service\DataProtectionDemoPackService;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Zweck: Bildet das gemeinsame DemoContentStateChangedEvent (DC-01, z. B. über die
 * zentrale Steuerung in flz_organization ausgelöst) auf den app-eigenen
 * Demo-Content-Status ab. Serverseitige Admin-/Berechtigungsprüfungen bleiben
 * maßgeblich; der Listener setzt ausschließlich den AppConfig-Status.
 *
 * @template-implements IEventListener<DemoContentStateChangedEvent>
 */
final class DemoContentStateChangedListener implements IEventListener {
    public function __construct(private DataProtectionDemoPackService $demoPack) {}

    public function handle(Event $event): void {
        if (!$event instanceof DemoContentStateChangedEvent) {
            return;
        }
        $this->demoPack->setActive($event->isActive());
    }
}
