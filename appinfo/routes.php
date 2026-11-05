<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'settings#save', 'url' => '/settings', 'verb' => 'POST'],
		['name' => 'settings#run', 'url' => '/run', 'verb' => 'POST'],
	],
];
