<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Controller;

use OCA\ZuvoSign\Service\Config;
use OCA\ZuvoSign\Service\RequestService;
use OCA\ZuvoSign\Service\UserError;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The file menu's calls. Signed in only (the framework's default), CSRF checked on every write, rate limited per
 * person, and only for people the admin opened ZuvoSign for. Answers carry text keys, never ZuvoSign's own answer.
 */
class ApiController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $session,
		private Config $config,
		private RequestService $service,
	) {
		parent::__construct($appName, $request);
	}

	private function uid(): string {
		$user = $this->session->getUser();
		if ($user === null || !$this->config->allowed($user)) {
			throw new UserError('notAllowed', Http::STATUS_FORBIDDEN);
		}
		return $user->getUID();
	}

	private static function fileId(mixed $v): int {
		if (!is_numeric($v) || (int)$v < 1 || (string)(int)$v !== (string)$v) {
			throw new UserError('errNoFile', Http::STATUS_BAD_REQUEST);
		}
		return (int)$v;
	}

	private function guard(callable $fn): JSONResponse {
		try {
			return new JSONResponse($fn());
		} catch (UserError $e) {
			return new JSONResponse(['error' => $e->key], $e->status);
		}
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function state(): JSONResponse {
		return $this->guard(fn () => ['allowed' => true, 'hasKey' => $this->config->apiKey($this->uid()) !== null, 'maxMb' => 10, 'maxSigners' => RequestService::MAX_SIGNERS]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function requests(mixed $fileId = null): JSONResponse {
		return $this->guard(fn () => ['requests' => $this->service->list($this->uid(), self::fileId($fileId))]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function send(mixed $fileId = null, mixed $title = null, mixed $message = null, mixed $signers = null): JSONResponse {
		return $this->guard(fn () => ['request' => $this->service->send($this->uid(), self::fileId($fileId), ['title' => is_string($title) ? $title : '', 'message' => is_string($message) ? $message : '', 'signers' => is_array($signers) ? $signers : []])]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	public function remind(mixed $envelope = null): JSONResponse {
		return $this->guard(function () use ($envelope) {
			$this->service->remind($this->uid(), is_string($envelope) ? $envelope : '');
			return ['ok' => true];
		});
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function verify(mixed $fileId = null): JSONResponse {
		return $this->guard(fn () => $this->service->verify($this->uid(), self::fileId($fileId)));
	}
}
