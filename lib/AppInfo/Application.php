<?php

declare(strict_types=1);

namespace OCA\LdapAdSync\AppInfo;

use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

class Application extends App implements IBootstrap {
	public const APP_ID = 'ldapadsync';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		// Команда occ и фоновая задача регистрируются декларативно в appinfo/info.xml
	}

	public function boot(IBootContext $context): void {
	}
}
