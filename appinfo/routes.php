<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

return [
	'routes' => [
		['name' => 'api#requests', 'url' => '/api/requests', 'verb' => 'GET'],
		['name' => 'api#send', 'url' => '/api/send', 'verb' => 'POST'],
		['name' => 'api#remind', 'url' => '/api/remind', 'verb' => 'POST'],
		['name' => 'api#verify', 'url' => '/api/verify', 'verb' => 'POST'],
		['name' => 'api#state', 'url' => '/api/state', 'verb' => 'GET'],
		['name' => 'settings#savePersonal', 'url' => '/settings/personal', 'verb' => 'POST'],
		['name' => 'settings#removePersonal', 'url' => '/settings/personal', 'verb' => 'DELETE'],
		['name' => 'settings#testPersonal', 'url' => '/settings/personal/test', 'verb' => 'POST'],
		['name' => 'settings#saveAdmin', 'url' => '/settings/admin', 'verb' => 'POST'],
		['name' => 'webhook#receive', 'url' => '/webhook/{token}', 'verb' => 'POST', 'requirements' => ['token' => '[A-Za-z0-9]{40}']],
	],
];
