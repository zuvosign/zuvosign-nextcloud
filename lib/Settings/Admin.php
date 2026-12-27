<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Settings;

use OCA\ZuvoSign\Service\Config;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\Settings\ISettings;
use OCP\Util;

class Admin implements ISettings {
	public function __construct(
		private Config $config,
		private IGroupManager $groups,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addTranslations('zuvosign');
		Util::addStyle('zuvosign', 'zuvosign');
		Util::addScript('zuvosign', 'settings');
		$all = [];
		foreach ($this->groups->search('', 200) as $g) {
			$all[] = ['id' => $g->getGID(), 'name' => $g->getDisplayName()];
		}
		return new TemplateResponse('zuvosign', 'admin', [
			'enabled' => $this->config->enabled(),
			'groups' => $this->config->allowedGroups(),
			'allGroups' => $all,
			'saveSigned' => $this->config->saveSigned(),
		]);
	}

	public function getSection(): string {
		return 'zuvosign';
	}

	public function getPriority(): int {
		return 10;
	}
}
