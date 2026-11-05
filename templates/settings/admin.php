<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
$l = $_['l'];
?>

<div id="ldapadsync-settings" class="section"
	data-i18n-saving="<?php p($l->t('Saving…')); ?>"
	data-i18n-saved="<?php p($l->t('Saved ✓')); ?>"
	data-i18n-save-error="<?php p($l->t('Error saving')); ?>"
	data-i18n-running="<?php p($l->t('Running, this may take a while…')); ?>"
	data-i18n-done="<?php p($l->t('Done: checked')); ?>"
	data-i18n-disabled="<?php p($l->t('disabled')); ?>"
	data-i18n-candidates="<?php p($l->t('candidates for disabling')); ?>"
	data-i18n-run-error="<?php p($l->t('Run failed — see nextcloud.log')); ?>"
>
	<h2><?php p($l->t('LDAP AD Disabled Users Sync')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('Synchronizes the Active Directory account status (userAccountControl) with the user status in Nextcloud.')); ?>
	</p>

	<p>
		<input type="checkbox" id="ldapadsync-report-only" class="checkbox"
			<?php if ($_['reportOnly']) { print_unescaped('checked'); } ?>>
		<label for="ldapadsync-report-only">
			<?php p($l->t('Report only — do not disable users, just record who would be disabled')); ?>
		</label>
	</p>

	<p>
		<input type="checkbox" id="ldapadsync-enable-back" class="checkbox"
			<?php if ($_['enableBack']) { print_unescaped('checked'); } ?>>
		<label for="ldapadsync-enable-back">
			<?php p($l->t('Re-enable users who were unblocked in AD')); ?>
		</label>
	</p>

	<p>
		<label for="ldapadsync-interval"><?php p($l->t('Background check interval (hours, 1–24):')); ?></label><br>
		<input type="number" id="ldapadsync-interval" min="1" max="24"
			   value="<?php p((int)$_['intervalHours']); ?>" style="width: 80px;">
	</p>

	<p>
		<label for="ldapadsync-whitelist">
			<?php p($l->t('Exclusions (UIDs separated by comma or new line — never disabled):')); ?>
		</label><br>
		<textarea id="ldapadsync-whitelist" rows="3" style="width: 100%; max-width: 500px;"
			><?php p($_['whitelist']); ?></textarea>
	</p>

	<p>
		<button id="ldapadsync-save" class="button"><?php p($l->t('Save')); ?></button>
		<button id="ldapadsync-run" class="button primary"><?php p($l->t('Run check now')); ?></button>
		<span id="ldapadsync-status" style="margin-left: 10px;"></span>
	</p>

	<?php if (!empty($_['lastRun'])): $r = $_['lastRun']; ?>
	<h3><?php p($l->t('Last run')); ?></h3>
	<p>
		<?php p($l->t('Time:')); ?> <strong><?php p($r['time'] ?? '—'); ?></strong>
		<?php if (!empty($r['report_only'])): ?><?php p($l->t('(report-only mode)')); ?><?php endif; ?><br>
		<?php p($l->t('Checked:')); ?> <?php p($r['checked'] ?? 0); ?>,
		<?php p($l->t('disabled:')); ?> <?php p($r['disabled'] ?? 0); ?>,
		<?php p($l->t('re-enabled:')); ?> <?php p($r['enabled'] ?? 0); ?>,
		<?php p($l->t('skipped:')); ?> <?php p($r['skipped'] ?? 0); ?>,
		<?php p($l->t('whitelisted:')); ?> <?php p($r['whitelisted'] ?? 0); ?>
	</p>
	<?php if (!empty($r['would_disable'])): ?>
		<p><?php p($l->t('Would be disabled:')); ?></p>
		<ul style="columns: 2; max-width: 800px;">
			<?php foreach ($r['would_disable'] as $candidate): ?>
				<li>
					<?php if (is_array($candidate)): ?>
						<?php p($candidate['name']); ?> <code style="font-size: 0.85em;"><?php p($candidate['uid']); ?></code>
					<?php else: ?>
						<code><?php p((string)$candidate); ?></code>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if (!empty($r['errors'])): ?>
		<p style="color: var(--color-error);"><?php p($l->t('Errors:')); ?><br><?php p(implode("\n", $r['errors'])); ?></p>
	<?php endif; ?>
	<?php endif; ?>
</div>
