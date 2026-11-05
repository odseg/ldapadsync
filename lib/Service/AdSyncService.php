<?php

declare(strict_types=1);

namespace OCA\LdapAdSync\Service;

use OCA\LdapAdSync\AppInfo\Application;
use OCA\User_LDAP\Access;
use OCA\User_LDAP\AccessFactory;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

class AdSyncService {
	/** Бит ACCOUNTDISABLE в атрибуте userAccountControl */
	private const UAC_ACCOUNTDISABLE = 0x0002;

	/** @var array<string, Access>|null кэш Access по префиксам конфигураций */
	private ?array $accesses = null;

	public function __construct(
		private IUserManager $userManager,
		private IConfig $config,
		private IDBConnection $db,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Синхронизация с явными параметрами.
	 * null-значения подставляются из настроек приложения.
	 *
	 * @return array{checked:int, disabled:int, enabled:int, skipped:int,
	 *               whitelisted:int, would_disable:array, errors:string[]}
	 */
	public function sync(?bool $enableBack = null, ?bool $reportOnly = null, ?array $whitelist = null): array {
		$app = Application::APP_ID;
		$enableBack ??= $this->config->getAppValue($app, 'enable_back', '0') === '1';
		$reportOnly ??= $this->config->getAppValue($app, 'report_only', '0') === '1';
		$whitelist  ??= $this->getWhitelist();

		$stats = [
			'checked' => 0, 'disabled' => 0, 'enabled' => 0,
			'skipped' => 0, 'whitelisted' => 0,
			'would_disable' => [], 'errors' => [],
		];

		$accesses = $this->getAccesses();
		if ($accesses === []) {
			$stats['errors'][] = 'user_ldap недоступен: ни одна LDAP-конфигурация не подключилась';
			return $stats;
		}

		// Список LDAP-пользователей — из таблицы сопоставлений user_ldap,
		// а не из AD напрямую и не по имени бэкенда.
		foreach ($this->getAllLdapUsers() as $uid => $dn) {
			$stats['checked']++;

			if (in_array($uid, $whitelist, true)) {
				$stats['whitelisted']++;
				continue;
			}

			$user = $this->userManager->get($uid);
			if ($user === null) {
				$stats['skipped']++;
				continue;
			}

			// При нескольких AD-подключениях пробуем каждую конфигурацию:
			// чтение успешно только у той, чей сервер держит этот DN.
			$uac = $this->readUserAccountControl($dn, $accesses, $readError);
			if ($uac === null) {
				if ($readError !== null) {
					$stats['errors'][] = "$uid: $readError";
				} else {
					// Атрибут не прочитался ни на одном сервере —
					// учётка, вероятно, удалена из AD: оставляем штатной задаче CleanUp.
					$stats['skipped']++;
				}
				continue;
			}

			$disabledInAd = (bool)($uac & self::UAC_ACCOUNTDISABLE);

			if ($disabledInAd && $user->isEnabled()) {
				if ($reportOnly) {
					$stats['would_disable'][] = [
						'uid'  => $uid,
						'name' => $user->getDisplayName(),
					];
				} else {
					$user->setEnabled(false);
					$stats['disabled']++;
					$this->logger->info("ldapadsync: $uid отключён в AD — отключён и в Nextcloud");
				}
			} elseif (!$disabledInAd && !$user->isEnabled() && $enableBack) {
				if (!$reportOnly) {
					$user->setEnabled(true);
					$stats['enabled']++;
					$this->logger->info("ldapadsync: $uid активен в AD — снова включён в Nextcloud");
				}
			}
		}

		$this->saveLastRun($stats, $reportOnly);
		return $stats;
	}

	/** Прогон по сохранённым настройкам (для фоновой задачи и кнопки «Запустить»). */
	public function syncFromConfig(): array {
		return $this->sync();
	}

	public function getWhitelist(): array {
		$raw = $this->config->getAppValue(Application::APP_ID, 'whitelist', '');
		$uids = preg_split('/[\s,;]+/', trim($raw)) ?: [];
		return array_values(array_filter($uids, static fn($u) => $u !== ''));
	}

	/**
	 * Все LDAP-пользователи Nextcloud: uid => DN.
	 * Таблица ldap_user_mapping общая для всех LDAP-конфигураций.
	 *
	 * @return array<string, string>
	 */
	private function getAllLdapUsers(): array {
		$users = [];
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('owncloud_name', 'ldap_dn')
				->from('ldap_user_mapping');
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$users[(string)$row['owncloud_name']] = (string)$row['ldap_dn'];
			}
			$result->closeCursor();
		} catch (\Throwable $e) {
			$this->logger->error('ldapadsync: getAllLdapUsers: ' . $e->getMessage());
		}
		return $users;
	}

	/**
	 * Читает userAccountControl, перебирая все LDAP-конфигурации.
	 * Возвращает null, если атрибут не удалось прочитать нигде.
	 */
	private function readUserAccountControl(string $dn, array $accesses, ?string &$readError): ?int {
		$readError = null;
		foreach ($accesses as $prefix => $access) {
			try {
				$values = $access->readAttribute($dn, 'userAccountControl');
				if (is_array($values) && isset($values[0])) {
					return (int)$values[0];
				}
			} catch (\Throwable $e) {
				// DN может принадлежать другому серверу — это нормально, пробуем дальше
				$readError = $e->getMessage();
			}
		}
		return null;
	}

	private function saveLastRun(array $stats, bool $reportOnly): void {
		$record = [
			'time'         => date('c'),
			'report_only'  => $reportOnly,
			'checked'      => $stats['checked'],
			'disabled'     => $stats['disabled'],
			'enabled'      => $stats['enabled'],
			'skipped'      => $stats['skipped'],
			'whitelisted'  => $stats['whitelisted'],
			'would_disable'=> $stats['would_disable'],
			'errors'       => $stats['errors'],
		];
		$this->config->setAppValue(Application::APP_ID, 'last_run', json_encode($record));
	}

	/**
	 * Access-объекты для ВСЕХ LDAP-конфигураций (s01, s02, …).
	 *
	 * @return array<string, Access>
	 */
	private function getAccesses(): array {
		if ($this->accesses !== null) {
			return $this->accesses;
		}
		$this->accesses = [];
		foreach ($this->getLdapConfigPrefixes() as $prefix) {
			$access = $this->buildAccess($prefix);
			if ($access !== null) {
				$this->accesses[$prefix] = $access;
			}
		}
		if ($this->accesses === []) {
			$this->logger->error('ldapadsync: не удалось подключиться ни к одной LDAP-конфигурации');
		}
		return $this->accesses;
	}

	/**
	 * Все префиксы LDAP-конфигураций по ключам appconfig приложения user_ldap.
	 *
	 * @return string[]
	 */
	private function getLdapConfigPrefixes(): array {
		$prefixes = [];
		foreach ($this->config->getAppKeys('user_ldap') as $key) {
			if (preg_match('/^(s\d+)/', $key, $m)) {
				$prefixes[$m[1]] = true;
			}
		}
		if ($prefixes === []) {
			return ['s01'];
		}
		$sorted = array_keys($prefixes);
		sort($sorted);
		return $sorted;
	}

	private function buildAccess(string $prefix): ?Access {
		try {
			$factory = \OC::$server->query(AccessFactory::class);

			// Способ 1: строим Connection напрямую из LDAP-обёртки
			try {
				$ldapWrapper = $this->getLdapWrapper();
				if ($ldapWrapper !== null) {
					try {
						$connection = new \OCA\User_LDAP\Connection($ldapWrapper, $prefix);
					} catch (\Throwable $e) {
						$connection = new \OCA\User_LDAP\Connection($ldapWrapper, $prefix, 'user_ldap');
					}
					return $factory->get($connection);
				}
			} catch (\Throwable $e) {
				$this->logger->warning("ldapadsync [$prefix]: direct Connection failed: " . $e->getMessage());
				$this->logConnectionSignature($prefix);
			}

			// Способ 2: через AccessFactory::getConnection (если есть)
			if (method_exists($factory, 'getConnection')) {
				try {
					return $factory->get($factory->getConnection($prefix));
				} catch (\Throwable $e) {
					$this->logger->warning("ldapadsync [$prefix]: getConnection way failed: " . $e->getMessage());
				}
			}

			// Способ 3: через Helper user_ldap (если есть метод)
			try {
				$helper = \OC::$server->query(\OCA\User_LDAP\Helper::class);
				if (method_exists($helper, 'getConnection')) {
					try {
						$connection = $helper->getConnection($prefix);
					} catch (\Throwable $e) {
						$connection = $helper->getConnection();
					}
					return $factory->get($connection);
				}
			} catch (\Throwable $e) {
				$this->logger->warning("ldapadsync [$prefix]: Helper way failed: " . $e->getMessage());
			}

			// Способ 4 (старые версии): get() без аргументов
			try {
				return $factory->get();
			} catch (\Throwable $e) {
				$this->logger->error("ldapadsync [$prefix]: " . $e->getMessage());
				return null;
			}
		} catch (\Throwable $e) {
			$this->logger->error("ldapadsync [$prefix]: " . $e->getMessage());
			return null;
		}
	}

	/** @return \OCA\User_LDAP\ILDAPWrapper|null */
	private function getLdapWrapper() {
		try {
			return \OC::$server->query(\OCA\User_LDAP\ILDAPWrapper::class);
		} catch (\Throwable $e) {
			try {
				return new \OCA\User_LDAP\LDAP();
			} catch (\Throwable $e2) {
				$this->logger->warning('ldapadsync: cannot create LDAP wrapper: ' . $e2->getMessage());
				return null;
			}
		}
	}

	/** Диагностика: пишет в лог фактическую сигнатуру конструктора Connection. */
	private function logConnectionSignature(string $prefix): void {
		try {
			$ref = new \ReflectionMethod(\OCA\User_LDAP\Connection::class, '__construct');
			$params = [];
			foreach ($ref->getParameters() as $p) {
				$params[] = ($p->getType() !== null ? (string)$p->getType() . ' ' : '') . '$' . $p->getName();
			}
			$this->logger->error("ldapadsync [$prefix]: Connection::__construct expects: " . implode(', ', $params));
		} catch (\Throwable $e) {
			// молча — это только диагностика
		}
	}
}
