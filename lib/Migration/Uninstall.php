<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Migration;

use OCA\ZuvoSign\Service\Config;
use OCA\ZuvoSign\Service\ZuvoClient;
use OCP\Config\IUserConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/** On removal: the webhook endpoints at ZuvoSign, every stored key and the list of requests go away. */
class Uninstall implements IRepairStep {
	public function __construct(
		private IUserConfig $userConfig,
		private Config $config,
		private ZuvoClient $zuvo,
		private IDBConnection $db,
	) {
	}

	public function getName(): string {
		return 'Remove ZuvoSign keys, webhook endpoints and the list of requests';
	}

	public function run(IOutput $output): void {
		foreach ($this->userConfig->getUserIds('zuvosign') as $uid) {
			$hook = $this->config->webhook($uid);
			$key = $this->config->apiKey($uid);
			if ($hook !== null && $key !== null) {
				$this->zuvo->removeEndpoint($key, $hook['id']);
			}
			$this->config->forget($uid);
		}
		if ($this->db->tableExists('zuvosign_requests')) {
			$this->db->getQueryBuilder()->delete('zuvosign_requests')->executeStatement();
		}
	}
}
