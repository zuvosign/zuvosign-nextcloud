<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Service;

/** A failure the person sees as one sentence (a text key of the shared words). */
class UserError extends \RuntimeException {
	public function __construct(public readonly string $key, public readonly int $status = 400) {
		parent::__construct($key);
	}
}
