<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Service;

use OCA\ZuvoSign\AppInfo\Application;
use OCP\Config\IUserConfig;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;

/**
 * Every setting of the app. API keys and webhook secrets are encrypted with the server's own secret (ICrypto) before
 * they are stored, and are never sent to a browser.
 */
class Config {
	public const KEY_RE = '/^zs_(test|live)_[a-z2-9]{12}_[A-Za-z0-9]{40}$/D';
	private const APP = Application::APP_ID;

	public function __construct(
		private IAppConfig $appConfig,
		private IUserConfig $userConfig,
		private IConfig $system,
		private IGroupManager $groups,
		private ICrypto $crypto,
		private ISecureRandom $random,
	) {
	}

	/* ------------------------------------------------------------ admin */

	public function enabled(): bool {
		return $this->appConfig->getValueBool(self::APP, 'enabled', true);
	}

	/** @return string[] group ids; empty: everyone */
	public function allowedGroups(): array {
		$raw = $this->appConfig->getValueString(self::APP, 'groups', '[]');
		$list = json_decode($raw, true);
		return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
	}

	public function saveSigned(): bool {
		return $this->appConfig->getValueBool(self::APP, 'save_signed', true);
	}

	/** @param string[] $groups */
	public function setAdmin(bool $enabled, array $groups, bool $saveSigned): void {
		$this->appConfig->setValueBool(self::APP, 'enabled', $enabled);
		$this->appConfig->setValueString(self::APP, 'groups', json_encode(array_values($groups)) ?: '[]');
		$this->appConfig->setValueBool(self::APP, 'save_signed', $saveSigned);
	}

	public function allowed(IUser $user): bool {
		if (!$this->enabled()) {
			return false;
		}
		$groups = $this->allowedGroups();
		if ($groups === []) {
			return true;
		}
		foreach ($groups as $g) {
			if ($this->groups->isInGroup($user->getUID(), $g)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * ZuvoSign's address. Only config.php can change it (for a local test against a fake service); the admin page
	 * cannot. Anything but https is refused, except a loopback address for that local test.
	 */
	public function apiBase(): string {
		$base = rtrim((string)$this->system->getSystemValueString('zuvosign_api_url', ''), '/');
		if ($base !== '' && (str_starts_with($base, 'https://') || preg_match('#^http://(127\.0\.0\.1|localhost)(:\d{1,5})?$#D', $base) === 1)) {
			return $base;
		}
		return 'https://api.zuvosign.com';
	}

	/* ------------------------------------------------------------ per person */

	public static function keyShapeOk(string $key): bool {
		return preg_match(self::KEY_RE, $key) === 1;
	}

	public function apiKey(string $uid): ?string {
		$enc = $this->userConfig->getValueString($uid, self::APP, 'api_key', '');
		if ($enc === '') {
			return null;
		}
		try {
			$key = $this->crypto->decrypt($enc);
		} catch (\Exception $e) {
			return null;
		}
		return self::keyShapeOk($key) ? $key : null;
	}

	public function setApiKey(string $uid, string $key): void {
		$this->userConfig->setValueString($uid, self::APP, 'api_key', $this->crypto->encrypt($key));
	}

	public function keyHint(string $uid): ?string {
		$key = $this->apiKey($uid);
		return $key === null ? null : substr($key, 0, 8) . '…' . substr($key, -4);
	}

	/** @return array{token: string, secret: string, id: string}|null */
	public function webhook(string $uid): ?array {
		$enc = $this->userConfig->getValueString($uid, self::APP, 'webhook', '');
		if ($enc === '') {
			return null;
		}
		try {
			$data = json_decode($this->crypto->decrypt($enc), true);
		} catch (\Exception $e) {
			return null;
		}
		return is_array($data) && isset($data['token'], $data['secret'], $data['id']) ? $data : null;
	}

	public function newWebhookToken(): string {
		return $this->random->generate(40, ISecureRandom::CHAR_ALPHANUMERIC);
	}

	public function setWebhook(string $uid, string $token, string $secret, string $id): void {
		$this->userConfig->setValueString($uid, self::APP, 'webhook', $this->crypto->encrypt((string)json_encode(['token' => $token, 'secret' => $secret, 'id' => $id])));
		// Only a hash of the token is kept in the lookup, so the table never holds a usable address.
		$this->appConfig->setValueString(self::APP, 'hook_' . substr(hash('sha256', $token), 0, 40), $uid);
	}

	public function userForWebhook(string $token): ?string {
		$uid = $this->appConfig->getValueString(self::APP, 'hook_' . substr(hash('sha256', $token), 0, 40), '');
		return $uid === '' ? null : $uid;
	}

	public function forget(string $uid): void {
		$hook = $this->webhook($uid);
		if ($hook !== null) {
			$this->appConfig->deleteKey(self::APP, 'hook_' . substr(hash('sha256', $hook['token']), 0, 40));
		}
		$this->userConfig->deleteUserConfig($uid, self::APP, 'api_key');
		$this->userConfig->deleteUserConfig($uid, self::APP, 'webhook');
	}
}
