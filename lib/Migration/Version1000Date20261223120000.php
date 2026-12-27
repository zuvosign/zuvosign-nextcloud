<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20261223120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('zuvosign_requests')) {
			return null;
		}
		$t = $schema->createTable('zuvosign_requests');
		$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
		$t->addColumn('envelope_id', Types::STRING, ['notnull' => true, 'length' => 40]);
		$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'sent']);
		$t->addColumn('signed_file_id', Types::BIGINT, ['notnull' => false]);
		$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$t->setPrimaryKey(['id']);
		$t->addIndex(['user_id', 'file_id'], 'zuvosign_req_user_file');
		$t->addUniqueIndex(['user_id', 'envelope_id'], 'zuvosign_req_user_env');
		$t->addIndex(['status', 'updated_at'], 'zuvosign_req_wait');
		return $schema;
	}
}
