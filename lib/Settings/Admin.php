<?php

declare(strict_types=1);

namespace OCA\LdapAdSync\Settings;

use OCA\LdapAdSync\AppInfo\Application;
use OCA\LdapAdSync\Service\AdSyncService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IL10N;
use OCP\Settings\ISettings;

class Admin implements ISettings {
	public function __construct(
		private IConfig $config,
		private AdSyncService $service,
		private IL10N $l,
	) {
	}

	public function getForm(): TemplateResponse {
		$app = Application::APP_ID;
		\OCP\Util::addScript($app, 'admin');

		$lastRun = json_decode(
			$this->config->getAppValue($app, 'last_run', ''),
			true
		);

		return new TemplateResponse($app, 'settings/admin', [
			'l'             => $this->l,
			'reportOnly'    => $this->config->getAppValue($app, 'report_only', '0') === '1',
			'enableBack'    => $this->config->getAppValue($app, 'enable_back', '0') === '1',
			'intervalHours' => (int)$this->config->getAppValue($app, 'interval_hours', '1'),
			'whitelist'     => $this->config->getAppValue($app, 'whitelist', ''),
			'lastRun'       => is_array($lastRun) ? $lastRun : null,
		], '');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 10;
	}
}
