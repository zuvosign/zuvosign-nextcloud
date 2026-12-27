<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Controller;

use OCA\ZuvoSign\Db\RequestMapper;
use OCA\ZuvoSign\Service\Config;
use OCA\ZuvoSign\Service\ZuvoClient;
use OCA\ZuvoSign\Settings\Admin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

class SettingsController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $session,
		private Config $config,
		private ZuvoClient $zuvo,
		private RequestMapper $mapper,
		private IURLGenerator $urls,
		private IGroupManager $groups,
	) {
		parent::__construct($appName, $request);
	}

	private function user(): ?string {
		$u = $this->session->getUser();
		return $u !== null && $this->config->allowed($u) ? $u->getUID() : null;
	}

	/**
	 * Saves the person's key after ZuvoSign accepted it, then asks ZuvoSign to tell this server when a request is
	 * done (only when this server has a public https address; otherwise the 15 minute check does it).
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	public function savePersonal(mixed $apiKey = null): JSONResponse {
		$uid = $this->user();
		if ($uid === null) {
			return new JSONResponse(['error' => 'notAllowed'], Http::STATUS_FORBIDDEN);
		}
		$key = is_string($apiKey) ? trim($apiKey) : '';
		if (!Config::keyShapeOk($key)) {
			return new JSONResponse(['error' => 'keyBadShape'], Http::STATUS_BAD_REQUEST);
		}
		$r = $this->zuvo->ping($key);
		if ($r['status'] !== 200) {
			return new JSONResponse(['error' => ZuvoClient::errorKey($r)], Http::STATUS_BAD_REQUEST);
		}
		$this->dropWebhook($uid);
		$this->config->setApiKey($uid, $key);
		$token = $this->config->newWebhookToken();
		$url = $this->urls->linkToRouteAbsolute('zuvosign.webhook.receive', ['token' => $token]);
		if (str_starts_with($url, 'https://')) {
			$hook = $this->zuvo->addEndpoint($key, $url);
			$id = (string)($hook['json']['id'] ?? '');
			$secret = (string)($hook['json']['secret'] ?? '');
			if ($hook['status'] === 201 && $id !== '' && $secret !== '') {
				$this->config->setWebhook($uid, $token, $secret, $id);
			}
		}
		return new JSONResponse(['ok' => true, 'hint' => $this->config->keyHint($uid)]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	public function testPersonal(): JSONResponse {
		$uid = $this->user();
		$key = $uid === null ? null : $this->config->apiKey($uid);
		if ($key === null) {
			return new JSONResponse(['error' => 'connectFirst'], Http::STATUS_BAD_REQUEST);
		}
		$r = $this->zuvo->ping($key);
		return $r['status'] === 200 ? new JSONResponse(['ok' => true]) : new JSONResponse(['error' => ZuvoClient::errorKey($r)], Http::STATUS_BAD_REQUEST);
	}

	/** Removes the key, the webhook endpoint at ZuvoSign and the list of requests on this server. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	public function removePersonal(): JSONResponse {
		$u = $this->session->getUser();
		if ($u === null) {
			return new JSONResponse(['error' => 'notAllowed'], Http::STATUS_FORBIDDEN);
		}
		$this->dropWebhook($u->getUID());
		$this->config->forget($u->getUID());
		$this->mapper->deleteForUser($u->getUID());
		return new JSONResponse(['ok' => true]);
	}

	private function dropWebhook(string $uid): void {
		$hook = $this->config->webhook($uid);
		$key = $this->config->apiKey($uid);
		if ($hook !== null && $key !== null) {
			$this->zuvo->removeEndpoint($key, $hook['id']);
		}
	}

	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function saveAdmin(mixed $enabled = null, mixed $groups = null, mixed $saveSigned = null): JSONResponse {
		$list = [];
		foreach (is_array($groups) ? array_slice($groups, 0, 100) : [] as $g) {
			if (is_string($g) && $this->groups->groupExists($g)) {
				$list[] = $g;
			}
		}
		$this->config->setAdmin($enabled === true || $enabled === 'true' || $enabled === '1', array_values(array_unique($list)), $saveSigned === true || $saveSigned === 'true' || $saveSigned === '1');
		return new JSONResponse(['ok' => true, 'groups' => $this->config->allowedGroups()]);
	}
}
