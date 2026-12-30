<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Command;

use OCA\FlzDataProtection\Service\DataProtectionDemoPackService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Zweck: Stellt den synthetischen Datenschutz-Demo-Pack für automatisierte Staging-Setups bereit. */
final class SeedDemoCommand extends Command {
    public function __construct(private DataProtectionDemoPackService $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }
    protected function configure(): void { $this->setName('flz_data_protection:demo:seed')->setDescription($this->t('Erzeugt die Demo-Gruppen Stab-QMB und PFK (reale Rollengruppen) mit zwei synthetischen Demokonten.')); }
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->install();
        $output->writeln('<info>' . implode(', ', $result['groups']) . ' ' . $this->t('mit synthetischen Demokonten angelegt.') . '</info>');
        return self::SUCCESS;
    }
}
