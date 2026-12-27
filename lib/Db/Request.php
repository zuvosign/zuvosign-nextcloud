<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * One signature request sent from a file. Holds ids and states only: no document, no names, no addresses.
 *
 * @method string getUserId()
 * @method void setUserId(string $v)
 * @method int getFileId()
 * @method void setFileId(int $v)
 * @method string getEnvelopeId()
 * @method void setEnvelopeId(string $v)
 * @method string getStatus()
 * @method void setStatus(string $v)
 * @method int|null getSignedFileId()
 * @method void setSignedFileId(?int $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class Request extends Entity implements \JsonSerializable {
	protected string $userId = '';
	protected int $fileId = 0;
	protected string $envelopeId = '';
	protected string $status = 'sent';
	protected ?int $signedFileId = null;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('fileId', Types::BIGINT);
		$this->addType('envelopeId', Types::STRING);
		$this->addType('status', Types::STRING);
		$this->addType('signedFileId', Types::BIGINT);
		$this->addType('createdAt', Types::BIGINT);
		$this->addType('updatedAt', Types::BIGINT);
	}

	public function isFinal(): bool {
		return in_array($this->status, ['completed', 'declined', 'voided', 'expired'], true);
	}

	public function jsonSerialize(): array {
		return ['envelope' => $this->envelopeId, 'status' => $this->status, 'createdAt' => $this->createdAt, 'signedSaved' => $this->signedFileId !== null];
	}
}
