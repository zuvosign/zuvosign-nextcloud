<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Service;

use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * ZuvoSign's public API (/v1) with one person's API key. Says who it is in X-ZuvoSign-Client, so ZuvoSign's owner can
 * pause this app (Setting "int.nextcloud") without touching anyone's key. Never logs a key or a document.
 */
class ZuvoClient {
	public const VERSION = '1.0.0';
	public const MAX_BYTES = 10 * 1024 * 1024;

	public function __construct(
		private IClientService $clients,
		private Config $config,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param array<string,mixed>|null $json
	 * @return array{status: int, json: ?array, body: string}
	 */
	private function call(string $key, string $method, string $path, ?array $json = null, int $timeout = 20, string $accept = 'application/json'): array {
		$options = [
			'headers' => [
				'Authorization' => 'Bearer ' . $key,
				'Accept' => $accept,
				'X-ZuvoSign-Client' => 'nextcloud/' . self::VERSION,
				'User-Agent' => 'ZuvoSign-Nextcloud/' . self::VERSION,
			],
			'timeout' => $timeout,
			'http_errors' => false,
			'allow_redirects' => false,
		];
		if ($json !== null) {
			$options['headers']['Content-Type'] = 'application/json';
			$options['body'] = json_encode($json, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
		}
		try {
			$client = $this->clients->newClient();
			$url = $this->config->apiBase() . $path;
			$res = match ($method) {
				'GET' => $client->get($url, $options),
				'POST' => $client->post($url, $options),
				'DELETE' => $client->delete($url, $options),
			};
			$body = (string)$res->getBody();
			$data = str_contains((string)$res->getHeader('Content-Type'), 'json') ? json_decode($body, true) : null;
			return ['status' => $res->getStatusCode(), 'json' => is_array($data) ? $data : null, 'body' => $body];
		} catch (\Throwable $e) {
			$this->logger->warning('ZuvoSign could not be reached: ' . substr($e->getMessage(), 0, 200), ['app' => 'zuvosign']);
			return ['status' => 0, 'json' => null, 'body' => ''];
		}
	}

	public function ping(string $key): array {
		return $this->call($key, 'GET', '/v1/envelopes?limit=1', null, 10);
	}

	public function create(string $key, array $body): array {
		return $this->call($key, 'POST', '/v1/envelopes', $body, 30);
	}

	public function get(string $key, string $id): array {
		return $this->call($key, 'GET', '/v1/envelopes/' . rawurlencode($id));
	}

	public function remind(string $key, string $id): array {
		return $this->call($key, 'POST', '/v1/envelopes/' . rawurlencode($id) . '/remind', []);
	}

	public function download(string $key, string $id, string $file): array {
		return $this->call($key, 'GET', '/v1/envelopes/' . rawurlencode($id) . '/download?file=' . rawurlencode($file), null, 30, 'application/pdf');
	}

	public function verify(string $key, string $fileName, string $bytes): array {
		return $this->call($key, 'POST', '/v1/verify', ['file_name' => $fileName, 'content_base64' => base64_encode($bytes)], 60);
	}

	public function addEndpoint(string $key, string $url): array {
		return $this->call($key, 'POST', '/v1/webhook-endpoints', ['url' => $url, 'events' => ['envelope.completed', 'envelope.declined', 'envelope.voided', 'envelope.expired'], 'description' => 'Nextcloud app']);
	}

	public function removeEndpoint(string $key, string $id): array {
		return $this->call($key, 'DELETE', '/v1/webhook-endpoints/' . rawurlencode($id));
	}

	/** A text key for the person, from ZuvoSign's answer. Never the answer itself. */
	public static function errorKey(array $r): string {
		$code = $r['json']['error']['code'] ?? '';
		return match (true) {
			$r['status'] === 0 => 'errNetwork',
			$r['status'] === 401 => 'errKeyBad',
			$r['status'] === 403 && $code === 'integration_paused' => 'errPaused',
			$r['status'] === 404 => 'errGone',
			$r['status'] === 413 => 'errTooBig',
			$r['status'] === 429 => 'errLimit',
			default => 'errGeneric',
		};
	}
}
