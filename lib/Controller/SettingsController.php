<?php

declare(strict_types=1);

namespace OCA\LdapAdSync\Controller;

use OCA\LdapAdSync\AppInfo\Application;
use OCA\LdapAdSync\Service\AdSyncService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Доступ проверяется вручную (только администраторы) —
 * атрибут AuthorizedAdminSetting есть не во всех версиях Nextcloud.
 */
class SettingsController extends Controller {
	public function __construct(
		IRequest $request,
		private IConfig $config,
		private AdSyncService $service,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function save(bool $reportOnly, bool $enableBack, int $intervalHours, string $whitelist): JSONResponse {
		if (($error = $this->checkAdmin()) !== null) {
			return $error;
		}

		$app = Application::APP_ID;
		$this->config->setAppValue($app, 'report_only', $reportOnly ? '1' : '0');
		$this->config->setAppValue($app, 'enable_back', $enableBack ? '1' : '0');
		$this->config->setAppValue($app, 'interval_hours', (string)max(1, min(24, $intervalHours)));
		$this->config->setAppValue($app, 'whitelist', trim($whitelist));

		return new JSONResponse(['status' => 'ok']);
	}

	/**
	 * Кнопка «Запустить сейчас». Выполняется по сохранённым настройкам,
	 * включая режим «только отчёт».
	 */
	public function run(): JSONResponse {
		if (($error = $this->checkAdmin()) !== null) {
			return $error;
		}

		$stats = $this->service->syncFromConfig();
		return new JSONResponse(
			['status' => 'ok', 'stats' => $stats],
			$stats['errors'] === [] ? Http::STATUS_OK : Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}

	private function checkAdmin(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->groupManager->isAdmin($user->getUID())) {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}
		return null;
	}
}
