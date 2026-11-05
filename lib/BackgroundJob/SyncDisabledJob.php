<?php

declare(strict_types=1);

namespace OCA\LdapAdSync\BackgroundJob;

use OCA\LdapAdSync\AppInfo\Application;
use OCA\LdapAdSync\Service\AdSyncService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

class SyncDisabledJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		IConfig $config,
		private AdSyncService $service,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		// Интервал из настроек админки, по умолчанию 1 час
		$hours = (int)$config->getAppValue(Application::APP_ID, 'interval_hours', '1');
		$this->setInterval(max(1, min(24, $hours)) * 3600);
	}

	protected function run($argument): void {
		$stats = $this->service->syncFromConfig();
		if ($stats['disabled'] > 0 || $stats['would_disable'] !== [] || $stats['errors'] !== []) {
			$this->logger->info(
				"ldapadsync фоновая проверка: проверено {$stats['checked']}, "
				. "отключено {$stats['disabled']}, ошибок " . count($stats['errors'])
			);
		}
	}
}
