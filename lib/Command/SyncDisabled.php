<?php

declare(strict_types=1);

namespace OCA\LdapAdSync\Command;

use OCA\LdapAdSync\Service\AdSyncService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SyncDisabled extends Command {
	public function __construct(
		private AdSyncService $service,
		private IL10N $l,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('ldapadsync:run')
			->setDescription($this->l->t('Disable users in Nextcloud that are blocked in Active Directory'))
			->addOption('enable-back', null, InputOption::VALUE_NONE,
				$this->l->t('Re-enable users who are active in AD again (overrides setting)'))
			->addOption('dry-run', null, InputOption::VALUE_NONE,
				$this->l->t('Only show who would be disabled, without changes'));
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		// Флаги командной строки имеют приоритет над настройками из админки
		$enableBack = $input->getOption('enable-back') ? true : null;
		$reportOnly = $input->getOption('dry-run') ? true : null;

		$output->writeln('<info>' . $this->l->t('Checking LDAP users against AD…') . '</info>');

		$stats = $this->service->sync($enableBack, $reportOnly);

		$output->writeln($this->l->t('Checked LDAP users:') . ' ' . $stats['checked']);
		$output->writeln('<comment>' . $this->l->t('Disabled in Nextcloud:') . ' ' . $stats['disabled'] . '</comment>');
		if ($stats['would_disable'] !== []) {
			$output->writeln('<comment>' . $this->l->t('Would be disabled (dry-run):') . '</comment>');
			foreach ($stats['would_disable'] as $candidate) {
				if (is_array($candidate)) {
					$output->writeln('  - ' . $candidate['name'] . ' (' . $candidate['uid'] . ')');
				} else {
					$output->writeln("  - $candidate");
				}
			}
		}
		$output->writeln('<info>' . $this->l->t('Re-enabled:') . ' ' . $stats['enabled'] . '</info>');
		$output->writeln($this->l->t('Whitelisted:') . ' ' . $stats['whitelisted']);
		$output->writeln($this->l->t('Skipped (no DN/attribute):') . ' ' . $stats['skipped']);

		foreach ($stats['errors'] as $error) {
			$output->writeln("<error>$error</error>");
		}

		return $stats['errors'] === [] ? Command::SUCCESS : Command::FAILURE;
	}
}
