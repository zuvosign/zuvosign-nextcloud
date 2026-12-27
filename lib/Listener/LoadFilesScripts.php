<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Listener;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\ZuvoSign\AppInfo\Application;
use OCA\ZuvoSign\Service\Config;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use OCP\Util;

/**
 * Adds the two file menu entries (Send for signature, Check signatures) to the Files app, only for people the admin
 * opened ZuvoSign for.
 *
 * @template-implements IEventListener<LoadAdditionalScriptsEvent>
 */
class LoadFilesScripts implements IEventListener {
	public function __construct(
		private Config $config,
		private IUserSession $session,
	) {
	}

	public function handle(Event $event): void {
		if (!($event instanceof LoadAdditionalScriptsEvent)) {
			return;
		}
		$user = $this->session->getUser();
		if ($user === null || !$this->config->allowed($user)) {
			return;
		}
		Util::addTranslations(Application::APP_ID);
		Util::addStyle(Application::APP_ID, 'zuvosign');
		Util::addInitScript(Application::APP_ID, 'zuvosign-files');
	}
}
