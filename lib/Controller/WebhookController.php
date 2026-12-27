<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Controller;

use OCA\ZuvoSign\Db\RequestMapper;
use OCA\ZuvoSign\Service\Config;
use OCA\ZuvoSign\Service\RequestService;
use OCA\ZuvoSign\Service\Signature;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * Where ZuvoSign tells this server that a request changed. The address holds a random 40 character token per person;
 * the body must carry a valid ZuvoSign-Signature made with that person's own secret. Anything else gets a plain 404
 * (no hint whether the token exists). The event only says which request changed: the state itself is read again
 * from ZuvoSign with the person's key.
 */
class WebhookController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private Config $config,
		private RequestMapper $mapper,
		private RequestService $service,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function receive(string $token): DataResponse {
		$nothing = new DataResponse([], Http::STATUS_NOT_FOUND);
		$uid = $this->config->userForWebhook($token);
		$hook = $uid === null ? null : $this->config->webhook($uid);
		$key = $uid === null ? null : $this->config->apiKey($uid);
		if ($uid === null || $hook === null || $key === null || !hash_equals($hook['token'], $token)) {
			return $nothing;
		}
		$body = (string)file_get_contents('php://input', false, null, 0, 65536);
		if (!Signature::valid($body, (string)$this->request->getHeader('ZuvoSign-Signature'), $hook['secret'])) {
			return $nothing;
		}
		$event = json_decode($body, true);
		$id = is_array($event) ? (string)($event['data']['envelope']['id'] ?? '') : '';
		$row = preg_match('/^env_[0-9a-f]{32}$/D', $id) === 1 ? $this->mapper->mine($uid, $id) : null;
		if ($row !== null && !$row->isFinal()) {
			$this->service->refresh($uid, $key, $row);
		}
		return new DataResponse(['received' => true]);
	}
}
