<?php
// SPDX-FileCopyrightText: 2026 ZuvoSign
// SPDX-License-Identifier: AGPL-3.0-or-later
/** @var \OCP\IL10N $l */
/** @var array $_ */
?>
<div id="zuvosign-admin" class="section zuvosign-settings">
	<h2>ZuvoSign</h2>
	<form id="zuvosign-admin-form" novalidate>
		<p>
			<input type="checkbox" class="checkbox" id="zuvosign-enabled" name="enabled" <?php if ($_['enabled']) { print_unescaped('checked'); } ?>>
			<label for="zuvosign-enabled"><?php p($l->t('Let people in this organisation use ZuvoSign')); ?></label>
		</p>
		<fieldset>
			<legend><?php p($l->t('Only these groups (empty: everyone)')); ?></legend>
			<div class="zuvosign-groups">
				<?php foreach ($_['allGroups'] as $g): ?>
					<p>
						<input type="checkbox" class="checkbox" id="zuvosign-g-<?php p(md5($g['id'])); ?>" name="groups" value="<?php p($g['id']); ?>" <?php if (in_array($g['id'], $_['groups'], true)) { print_unescaped('checked'); } ?>>
						<label for="zuvosign-g-<?php p(md5($g['id'])); ?>"><?php p($g['name']); ?></label>
					</p>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<p>
			<input type="checkbox" class="checkbox" id="zuvosign-save-signed" name="saveSigned" <?php if ($_['saveSigned']) { print_unescaped('checked'); } ?>>
			<label for="zuvosign-save-signed"><?php p($l->t('Save the signed copy next to the original when everyone has signed')); ?></label>
		</p>
		<p class="settings-hint"><?php p($l->t('Each person uses their own ZuvoSign account, so nobody sees another person’s documents.')); ?></p>
		<button type="submit" class="button primary"><?php p($l->t('Save')); ?></button>
		<p id="zuvosign-admin-status" role="status" aria-live="polite"></p>
	</form>
</div>
