<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\ZuvoSign\Service;

use OCA\ZuvoSign\Db\Request;
use OCA\ZuvoSign\Db\RequestMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IConfig;
use OCP\IL10N;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;

/**
 * Send, list, remind, check, and save the signed copy. Every file is found through the person's own folder, so a
 * person can only send or check a file they can read, and the signed copy lands only where they may write.
 */
class RequestService {
	public const MAX_SIGNERS = 5;
	private const EMAIL = '/^[^\s@<>()",;:]{1,64}@[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)+$/D';

	public function __construct(
		private Config $config,
		private ZuvoClient $zuvo,
		private RequestMapper $mapper,
		private IRootFolder $root,
		private ITimeFactory $time,
		private IConfig $system,
		private IFactory $l10nFactory,
		private LoggerInterface $logger,
	) {
	}

	private function key(string $uid): string {
		$key = $this->config->apiKey($uid);
		if ($key === null) {
			throw new UserError('connectFirst', 412);
		}
		return $key;
	}

	/** The person's own file by id, readable, a PDF (or a .p7m for a check), at most 10 MB. */
	private function file(string $uid, int $fileId, bool $allowP7m = false): File {
		try {
			$node = $this->root->getUserFolder($uid)->getFirstNodeById($fileId);
		} catch (NotFoundException) {
			$node = null;
		}
		if (!($node instanceof File) || !$node->isReadable()) {
			throw new UserError('errNoFile', 404);
		}
		$isPdf = $node->getMimetype() === 'application/pdf' || str_ends_with(strtolower($node->getName()), '.pdf');
		$isP7m = $allowP7m && preg_match('/\.(p7m|p7s)$/iD', $node->getName()) === 1;
		if (!$isPdf && !$isP7m) {
			throw new UserError('errNotPdf');
		}
		if ($node->getSize() > ZuvoClient::MAX_BYTES) {
			throw new UserError('errTooBig', 413);
		}
		return $node;
	}

	private function bytes(File $file, bool $mustBePdf): string {
		$h = $file->fopen('rb');
		if ($h === false) {
			throw new UserError('errGeneric');
		}
		$data = stream_get_contents($h, ZuvoClient::MAX_BYTES + 1);
		fclose($h);
		if (!is_string($data) || strlen($data) > ZuvoClient::MAX_BYTES) {
			throw new UserError('errTooBig', 413);
		}
		if ($mustBePdf && !str_starts_with($data, '%PDF-')) {
			throw new UserError('errNotPdf');
		}
		return $data;
	}

	/** This server and person, as ZuvoSign's external_id: nc:<16 hex>:<file id> (never a name or path). */
	public function reference(string $uid, int $fileId): string {
		$instance = (string)$this->system->getSystemValueString('instanceid', '');
		return 'nc:' . substr(hash('sha256', $instance . "\0" . $uid), 0, 16) . ':' . $fileId;
	}

	/**
	 * @param array{title?: mixed, message?: mixed, signers?: mixed} $form
	 * @return array{title: string, message: string, signers: list<array{name: string, email: string}>}
	 */
	public static function checkForm(array $form): array {
		$title = trim((string)($form['title'] ?? ''));
		if ($title === '') {
			throw new UserError('errTitle');
		}
		if (mb_strlen($title) > 150) {
			throw new UserError('errTitleLong');
		}
		$signers = [];
		$seen = [];
		foreach (array_slice(is_array($form['signers'] ?? null) ? $form['signers'] : [], 0, 50) as $s) {
			$name = trim((string)(is_array($s) ? ($s['name'] ?? '') : ''));
			$email = strtolower(trim((string)(is_array($s) ? ($s['email'] ?? '') : '')));
			if ($name === '' && $email === '') {
				continue;
			}
			if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || preg_match('/[\x00-\x1f<>]/', $name) === 1) {
				throw new UserError('errName');
			}
			if (preg_match(self::EMAIL, $email) !== 1 || strlen($email) > 200) {
				throw new UserError('errEmail');
			}
			if (isset($seen[$email])) {
				throw new UserError('errTwice');
			}
			$seen[$email] = true;
			$signers[] = ['name' => $name, 'email' => $email];
		}
		if ($signers === []) {
			throw new UserError('errNoSigner');
		}
		if (count($signers) > self::MAX_SIGNERS) {
			throw new UserError('errTooMany');
		}
		$message = trim((string)($form['message'] ?? ''));
		if (mb_strlen($message) > 2000) {
			throw new UserError('errMessage');
		}
		return ['title' => $title, 'message' => $message, 'signers' => $signers];
	}

	public function send(string $uid, int $fileId, array $form): array {
		$v = self::checkForm($form);
		$key = $this->key($uid);
		$file = $this->file($uid, $fileId);
		$pdf = $this->bytes($file, true);
		$body = [
			'title' => $v['title'],
			'external_id' => $this->reference($uid, $fileId),
			'metadata' => ['source' => 'nextcloud'],
			'documents' => [['file_name' => self::cleanName($file->getName()), 'content_base64' => base64_encode($pdf)]],
			'recipients' => array_map(fn ($s) => ['name' => $s['name'], 'email' => $s['email'], 'role' => 'signer'], $v['signers']),
			'auto_fields' => 'last_page',
			'send' => true,
		];
		if ($v['message'] !== '') {
			$body['message'] = $v['message'];
		}
		$r = $this->zuvo->create($key, $body);
		$id = (string)($r['json']['id'] ?? '');
		if (($r['status'] !== 201 && $r['status'] !== 200) || preg_match('/^env_[0-9a-f]{32}$/D', $id) !== 1) {
			throw new UserError(ZuvoClient::errorKey($r), $r['status'] === 0 ? 502 : 400);
		}
		$row = new Request();
		$row->setUserId($uid);
		$row->setFileId($fileId);
		$row->setEnvelopeId($id);
		$row->setStatus((string)($r['json']['status'] ?? 'sent'));
		$now = $this->time->getTime();
		$row->setCreatedAt($now);
		$row->setUpdatedAt($now);
		$this->mapper->insert($row);
		return $row->jsonSerialize();
	}

	/** This person's requests for one file, with fresh states for those still waiting (at most 5 looked up). */
	public function list(string $uid, int $fileId): array {
		$this->file($uid, $fileId, true);
		$key = $this->config->apiKey($uid);
		$rows = $this->mapper->forFile($uid, $fileId);
		$asked = 0;
		foreach ($rows as $row) {
			if ($key !== null && !$row->isFinal() && $asked < 5) {
				$asked++;
				$this->refresh($uid, $key, $row);
			}
		}
		return array_map(fn (Request $r) => $r->jsonSerialize() + ['link' => self::appLink($r->getEnvelopeId())], $rows);
	}

	public function remind(string $uid, string $envelopeId): void {
		if (preg_match('/^env_[0-9a-f]{32}$/D', $envelopeId) !== 1 || ($row = $this->mapper->mine($uid, $envelopeId)) === null) {
			throw new UserError('errGone', 404);
		}
		$r = $this->zuvo->remind($this->key($uid), $row->getEnvelopeId());
		if ($r['status'] >= 300 || $r['status'] === 0) {
			throw new UserError(ZuvoClient::errorKey($r));
		}
	}

	/** Looks at one request again; saves the signed copy when it is done. */
	public function refresh(string $uid, string $key, Request $row): void {
		$r = $this->zuvo->get($key, $row->getEnvelopeId());
		$row->setUpdatedAt($this->time->getTime());
		if ($r['status'] === 404) {
			$row->setStatus('voided');
			$this->mapper->update($row);
			return;
		}
		$status = (string)($r['json']['status'] ?? '');
		if ($r['status'] !== 200 || !in_array($status, ['draft', 'sent', 'completed', 'declined', 'voided', 'expired'], true)) {
			$this->mapper->update($row);
			return;
		}
		$row->setStatus($status);
		if ($status === 'completed' && $row->getSignedFileId() === null && $this->config->saveSigned()) {
			$saved = $this->saveSigned($uid, $key, $row, (string)($r['json']['title'] ?? ''));
			if ($saved !== null) {
				$row->setSignedFileId($saved);
			}
		}
		$this->mapper->update($row);
	}

	/** The signed PDF next to the original (or in the person's home folder when they may not write there). */
	private function saveSigned(string $uid, string $key, Request $row, string $title): ?int {
		$d = $this->zuvo->download($key, $row->getEnvelopeId(), 'signed');
		if ($d['status'] !== 200 || !str_starts_with($d['body'], '%PDF-') || strlen($d['body']) > 4 * ZuvoClient::MAX_BYTES) {
			$this->logger->info('ZuvoSign: the signed copy could not be fetched yet (status ' . $d['status'] . ').', ['app' => 'zuvosign']);
			return null;
		}
		$home = $this->root->getUserFolder($uid);
		$original = $home->getFirstNodeById($row->getFileId());
		$folder = $original instanceof File ? $original->getParent() : $home;
		if (!($folder instanceof Folder) || !$folder->isCreatable()) {
			$folder = $home;
		}
		$base = $original instanceof File ? preg_replace('/\.pdf$/i', '', $original->getName()) : self::cleanName($title, 'document');
		$l = $this->l10nFactory->get('zuvosign', $this->l10nFactory->getUserLanguage($home->getOwner()));
		$name = $folder->getNonExistingName(self::cleanName($base . ' (' . $l->t('signed') . ')'));
		$new = $folder->newFile($name, $d['body']);
		return $new->getId();
	}

	/** @return array{overall: string, signers: list<array{name: string, time: ?string}>} */
	public function verify(string $uid, int $fileId): array {
		$key = $this->key($uid);
		$file = $this->file($uid, $fileId, true);
		$bytes = $this->bytes($file, false);
		$r = $this->zuvo->verify($key, self::cleanName($file->getName()), $bytes);
		if ($r['status'] !== 200 || !is_array($r['json'])) {
			throw new UserError(ZuvoClient::errorKey($r), 400);
		}
		$overall = (string)($r['json']['overall'] ?? 'unknown');
		$signers = [];
		foreach (array_slice((array)($r['json']['report']['signatures'] ?? []), 0, 20) as $s) {
			$subject = (string)($s['signerCertificate']['subject'] ?? '');
			$name = preg_match('/(?:^|,\s*)CN=([^,]{1,120})/', $subject, $m) === 1 ? $m[1] : '';
			if ($name !== '') {
				$signers[] = ['name' => $name, 'time' => isset($s['signingTime']) ? (string)$s['signingTime'] : null];
			}
		}
		return ['overall' => in_array($overall, ['intact', 'changed', 'not_signed', 'cannot_check'], true) ? $overall : 'cannot_check', 'signers' => $signers];
	}

	public static function cleanName(string $name, string $fallback = 'document'): string {
		$n = (string)preg_replace('/[\x00-\x1f\x7f\/\\\\:*?"<>|]+/u', ' ', \Normalizer::normalize($name) ?: $name);
		$n = trim((string)preg_replace('/\s+/u', ' ', $n));
		$n = trim((string)preg_replace('/^[.\s]+/u', '', $n));
		$n = mb_substr($n, 0, 120);
		if ($n === '') {
			$n = $fallback;
		}
		return preg_match('/\.(pdf|p7m|p7s)$/iD', $n) === 1 ? $n : $n . '.pdf';
	}

	public static function appLink(string $id): string {
		if (preg_match('/^env_([0-9a-f]{8})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{12})$/D', $id, $m) === 1) {
			return 'https://zuvosign.com/app/documents?id=' . implode('-', array_slice($m, 1));
		}
		return 'https://zuvosign.com/app/documents';
	}
}
