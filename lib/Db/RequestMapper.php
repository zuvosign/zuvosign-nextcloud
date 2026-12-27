<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @template-extends QBMapper<Request> */
class RequestMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'zuvosign_requests', Request::class);
	}

	/** @return Request[] newest first, at most 20, only this person's */
	public function forFile(string $uid, int $fileId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->orderBy('created_at', 'DESC')->setMaxResults(20);
		return $this->findEntities($qb);
	}

	public function mine(string $uid, string $envelopeId): ?Request {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('envelope_id', $qb->createNamedParameter($envelopeId)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/** @return Request[] still waiting and not looked at since $before */
	public function waiting(int $before, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter('sent')))
			->andWhere($qb->expr()->lt('updated_at', $qb->createNamedParameter($before, IQueryBuilder::PARAM_INT)))
			->orderBy('updated_at', 'ASC')->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	public function deleteForUser(string $uid): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())->where($qb->expr()->eq('user_id', $qb->createNamedParameter($uid)));
		$qb->executeStatement();
	}
}
