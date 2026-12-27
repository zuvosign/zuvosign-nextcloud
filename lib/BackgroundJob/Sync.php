<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\BackgroundJob;

use OCA\ZuvoSign\Db\RequestMapper;
use OCA\ZuvoSign\Service\Config;
use OCA\ZuvoSign\Service\RequestService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Every 15 minutes: asks ZuvoSign about at most 50 requests that are still waiting and were not looked at for 10
 * minutes, and saves the signed copy of finished ones. This covers servers ZuvoSign cannot reach with a webhook.
 */
class Sync extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private RequestMapper $mapper,
		private Config $config,
		private RequestService $service,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(15 * 60);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		if (!$this->config->enabled()) {
			return;
		}
		foreach ($this->mapper->waiting($this->time->getTime() - 600, 50) as $row) {
			$key = $this->config->apiKey($row->getUserId());
			if ($key === null) {
				continue;
			}
			try {
				$this->service->refresh($row->getUserId(), $key, $row);
			} catch (\Throwable $e) {
				$this->logger->warning('ZuvoSign: one request could not be updated: ' . substr($e->getMessage(), 0, 200), ['app' => 'zuvosign']);
			}
		}
	}
}
