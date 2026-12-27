<?php
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var \OCP\IL10N $l */
/** @var array $_ */
?>
<div id="zuvosign-personal" class="section zuvosign-settings">
	<h2>ZuvoSign</h2>
	<?php if (!$_['allowed']): ?>
		<p><?php p($l->t('Your admin has not opened ZuvoSign for you.')); ?></p>
	<?php else: ?>
		<p class="settings-hint"><?php p($l->t('Each person uses their own ZuvoSign account, so nobody sees another person’s documents.')); ?></p>
		<form id="zuvosign-key-form" novalidate>
			<label for="zuvosign-key"><?php p($l->t('ZuvoSign API key')); ?></label>
			<input id="zuvosign-key" name="apiKey" type="password" autocomplete="off" spellcheck="false" maxlength="80"
				aria-describedby="zuvosign-key-help zuvosign-key-status"
				placeholder="<?php p($_['hint'] ?? 'zs_live_…'); ?>">
			<p id="zuvosign-key-help" class="settings-hint"><?php p($l->t('Make a key in ZuvoSign under Developers. It needs the read, files, write and send permissions. It starts with zs_live_ or zs_test_.')); ?></p>
			<?php if ($_['hint'] !== null): ?>
				<p class="settings-hint"><?php p($l->t('A key is saved. Type a new one to replace it.')); ?></p>
			<?php endif; ?>
			<div class="zuvosign-buttons">
				<button type="submit" class="button primary"><?php p($l->t('Save')); ?></button>
				<?php if ($_['hint'] !== null): ?>
					<button type="button" id="zuvosign-test" class="button"><?php p($l->t('Check the key')); ?></button>
					<button type="button" id="zuvosign-remove" class="button"><?php p($l->t('Remove the key')); ?></button>
				<?php endif; ?>
			</div>
			<p id="zuvosign-key-status" role="status" aria-live="polite"></p>
		</form>
	<?php endif; ?>
</div>
