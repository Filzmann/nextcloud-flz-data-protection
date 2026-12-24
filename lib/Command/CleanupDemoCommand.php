<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Command;

use OCA\FlzDataProtection\Service\DataProtectionDemoPackService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Zweck: Räumt den Datenschutz-Demo-Pack vollständig wieder auf (registrierte Demokonten und Demo-Gruppe). */
final class CleanupDemoCommand extends Command {
    public function __construct(private DataProtectionDemoPackService $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }
    protected function configure(): void { $this->setName('flz_data_protection:demo:cleanup')->setDescription($this->t('Entfernt die Demo-Gruppen Stab-QMB und PFK (reale Rollengruppen) samt synthetischen Demokonten vollständig wieder.')); }
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->cleanup();
        $output->writeln((string)$result['deletedUsers'] . ' ' . $this->t('Demokonten und') . ' ' . (string)$result['deletedGroups'] . ' ' . $this->t('Demogruppen entfernt.'));
        return self::SUCCESS;
    }
}
