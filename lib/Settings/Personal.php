<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Settings;

use OCA\ZuvoSign\Service\Config;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

class Personal implements ISettings {
	public function __construct(
		private Config $config,
		private IUserSession $session,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addTranslations('zuvosign');
		Util::addStyle('zuvosign', 'zuvosign');
		Util::addScript('zuvosign', 'settings');
		$user = $this->session->getUser();
		$allowed = $user !== null && $this->config->allowed($user);
		return new TemplateResponse('zuvosign', 'personal', [
			'allowed' => $allowed,
			'hint' => $allowed ? $this->config->keyHint($user->getUID()) : null,
		]);
	}

	public function getSection(): ?string {
		return 'zuvosign';
	}

	public function getPriority(): int {
		return 10;
	}
}
