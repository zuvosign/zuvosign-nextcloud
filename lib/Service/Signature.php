<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Service;

/**
 * Checks a delivery from ZuvoSign: ZuvoSign-Signature: t=<seconds>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">, one v1
 * per secret while a secret rolls. Same rule as ZuvoSign's own libraries: constant time, at most 5 minutes off.
 */
class Signature {
	public static function valid(string $body, string $header, string $secret, ?int $now = null): bool {
		if ($secret === '' || $header === '' || strlen($header) > 2000) {
			return false;
		}
		$t = null;
		$sigs = [];
		foreach (explode(',', $header) as $part) {
			$kv = explode('=', $part, 2);
			if (count($kv) !== 2) {
				continue;
			}
			[$k, $v] = [trim($kv[0]), trim($kv[1])];
			if ($k === 't') {
				$t = $v;
			} elseif ($k === 'v1' && preg_match('/^[0-9a-f]{64}$/iD', $v) === 1) {
				$sigs[] = strtolower($v);
			}
		}
		if ($t === null || preg_match('/^\d{1,12}$/D', $t) !== 1 || $sigs === []) {
			return false;
		}
		if (abs(($now ?? time()) - (int)$t) > 300) {
			return false;
		}
		$want = hash_hmac('sha256', $t . '.' . $body, $secret);
		foreach ($sigs as $s) {
			if (hash_equals($want, $s)) {
				return true;
			}
		}
		return false;
	}
}
