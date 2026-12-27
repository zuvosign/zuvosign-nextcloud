<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The app's rules without a server: php tests/run.php (exit 1 on the first failure).

spl_autoload_register(function (string $class): void {
	$prefix = 'OCA\\ZuvoSign\\';
	if (str_starts_with($class, $prefix)) {
		$file = __DIR__ . '/../lib/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
		if (is_file($file)) {
			require $file;
		}
	}
});

use OCA\ZuvoSign\Service\Config;
use OCA\ZuvoSign\Service\RequestService;
use OCA\ZuvoSign\Service\Signature;
use OCA\ZuvoSign\Service\UserError;
use OCA\ZuvoSign\Service\ZuvoClient;

$passed = 0;
function check(bool $ok, string $what): void {
	global $passed;
	if (!$ok) {
		fwrite(STDERR, "FAIL: $what\n");
		exit(1);
	}
	$passed++;
}
function fails(callable $fn): ?string {
	try {
		$fn();
	} catch (UserError $e) {
		return $e->key;
	}
	return null;
}

// Keys.
check(Config::keyShapeOk('zs_live_abcdefghjkmn_' . str_repeat('Ab1', 13) . 'X'), 'a live key');
foreach (['', 'zs_live_short', 'zs_prod_abcdefghjkmn_' . str_repeat('A', 40), "zs_live_abcdefghjkmn_" . str_repeat('A', 40) . "\n", 'zs_live_ABCDEFGHJKMN_' . str_repeat('A', 40)] as $bad) {
	check(!Config::keyShapeOk($bad), 'refused key ' . json_encode($bad));
}

// Webhook signatures.
$body = '{"id":"evt_1","type":"envelope.completed","data":{"envelope":{"id":"env_' . str_repeat('ab', 16) . '"}}}';
$t = time();
$sig = fn (string $s, int $tt = 0, string $b = '') => hash_hmac('sha256', ($tt ?: $t) . '.' . ($b ?: $body), $s);
check(Signature::valid($body, "t=$t,v1=" . $sig('whsec_a'), 'whsec_a'), 'right signature');
check(Signature::valid($body, "t=$t,v1=" . $sig('whsec_old') . ",v1=" . $sig('whsec_a'), 'whsec_a'), 'rolled secret');
check(!Signature::valid($body, "t=$t,v1=" . $sig('whsec_b'), 'whsec_a'), 'wrong secret');
check(!Signature::valid($body . ' ', "t=$t,v1=" . $sig('whsec_a'), 'whsec_a'), 'changed body');
check(!Signature::valid($body, 't=' . ($t - 301) . ',v1=' . $sig('whsec_a', $t - 301), 'whsec_a'), 'too old');
check(!Signature::valid($body, 'v1=' . $sig('whsec_a'), 'whsec_a'), 'no time');
check(!Signature::valid($body, "t=$t,v1=" . $sig(''), ''), 'empty secret');
check(!Signature::valid($body, str_repeat('t=1,', 600), 'whsec_a'), 'huge header');
check(!Signature::valid($body, "t={$t}x,v1=" . $sig('whsec_a'), 'whsec_a'), 'a time that is not a number');
check(Signature::valid($body, " t=$t , v1=" . $sig('whsec_a') . ' ', 'whsec_a'), 'spaces around the parts are allowed');

// The form.
$ok = RequestService::checkForm(['title' => ' Lease ', 'signers' => [['name' => 'Lena Ortiz', 'email' => 'Lena@Example.com']]]);
check($ok['title'] === 'Lease' && $ok['signers'][0]['email'] === 'lena@example.com', 'a good form');
check(fails(fn () => RequestService::checkForm(['title' => '', 'signers' => []])) === 'errTitle', 'no title');
check(fails(fn () => RequestService::checkForm(['title' => str_repeat('x', 151), 'signers' => []])) === 'errTitleLong', 'long title');
check(fails(fn () => RequestService::checkForm(['title' => 'T', 'signers' => []])) === 'errNoSigner', 'no signer');
check(fails(fn () => RequestService::checkForm(['title' => 'T', 'signers' => [['name' => '<b>', 'email' => 'a@example.com']]])) === 'errName', 'markup in a name');
check(fails(fn () => RequestService::checkForm(['title' => 'T', 'signers' => [['name' => 'Ann Lee', 'email' => 'a@b']]])) === 'errEmail', 'bad address');
check(fails(fn () => RequestService::checkForm(['title' => 'T', 'signers' => [['name' => 'Ann Lee', 'email' => 'a@example.com'], ['name' => 'Ann B', 'email' => 'A@example.com']]])) === 'errTwice', 'twice');
$six = array_map(fn ($i) => ['name' => "Person $i", 'email' => "p$i@example.com"], range(1, 6));
check(fails(fn () => RequestService::checkForm(['title' => 'T', 'signers' => $six])) === 'errTooMany', 'six people');
check(fails(fn () => RequestService::checkForm(['title' => 'T', 'signers' => [['name' => 'Ann Lee', 'email' => 'a@example.com']], 'message' => str_repeat('m', 2001)])) === 'errMessage', 'long message');
check(fails(fn () => RequestService::checkForm(['title' => 'T', 'signers' => 'not a list'])) === 'errNoSigner', 'signers not a list');

// Hostile names.
check(RequestService::cleanName('../../etc/passwd') === 'etc passwd.pdf', 'path in a name');
check(RequestService::cleanName("a\u{0000}b<c>.pdf") === 'a b c .pdf', 'control and markup');
check(RequestService::cleanName('...') === 'document.pdf', 'only dots');
check(mb_strlen(RequestService::cleanName(str_repeat('ü', 500))) <= 124, 'long name');
check(RequestService::cleanName('Vertrag.p7m') === 'Vertrag.p7m', 'p7m kept');

// Links and errors.
check(RequestService::appLink('env_' . str_repeat('0123456789abcdef', 2)) === 'https://zuvosign.com/app/documents?id=01234567-89ab-cdef-0123-456789abcdef', 'app link');
check(RequestService::appLink('javascript:alert(1)') === 'https://zuvosign.com/app/documents', 'odd id');
check(ZuvoClient::errorKey(['status' => 403, 'json' => ['error' => ['code' => 'integration_paused']]]) === 'errPaused', 'paused');
check(ZuvoClient::errorKey(['status' => 401, 'json' => null]) === 'errKeyBad', 'bad key');
check(ZuvoClient::errorKey(['status' => 0, 'json' => null]) === 'errNetwork', 'network');

echo "tests/run.php: $passed passed\n";
