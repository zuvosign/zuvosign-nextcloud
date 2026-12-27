<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Listener;

use OCA\ZuvoSign\Db\RequestMapper;
use OCA\ZuvoSign\Service\Config;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/** @template-implements IEventListener<UserDeletedEvent> */
class UserDeleted implements IEventListener {
	public function __construct(
		private Config $config,
		private RequestMapper $mapper,
	) {
	}

	public function handle(Event $event): void {
		if (!($event instanceof UserDeletedEvent)) {
			return;
		}
		$uid = $event->getUser()->getUID();
		$this->config->forget($uid);
		$this->mapper->deleteForUser($uid);
	}
}
