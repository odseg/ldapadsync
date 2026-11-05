(function () {
	'use strict';

	const root = document.getElementById('ldapadsync-settings');
	if (!root) {
		return;
	}

	const i18n = {
		saving: root.dataset.i18nSaving || 'Saving…',
		saved: root.dataset.i18nSaved || 'Saved ✓',
		saveError: root.dataset.i18nSaveError || 'Error saving',
		running: root.dataset.i18nRunning || 'Running, this may take a while…',
		done: root.dataset.i18nDone || 'Done: checked',
		disabled: root.dataset.i18nDisabled || 'disabled',
		candidates: root.dataset.i18nCandidates || 'candidates for disabling',
		runError: root.dataset.i18nRunError || 'Run failed — see nextcloud.log'
	};

	const status = document.getElementById('ldapadsync-status');

	async function post(url, body) {
		const resp = await fetch(OC.generateUrl(url), {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'requesttoken': OC.requestToken
			},
			body: JSON.stringify(body)
		});
		if (!resp.ok) {
			throw new Error('HTTP ' + resp.status);
		}
		return resp.json();
	}

	document.getElementById('ldapadsync-save').addEventListener('click', async () => {
		status.textContent = i18n.saving;
		try {
			await post('/apps/ldapadsync/settings', {
				reportOnly: document.getElementById('ldapadsync-report-only').checked,
				enableBack: document.getElementById('ldapadsync-enable-back').checked,
				intervalHours: parseInt(document.getElementById('ldapadsync-interval').value, 10) || 1,
				whitelist: document.getElementById('ldapadsync-whitelist').value
			});
			status.textContent = i18n.saved;
		} catch (e) {
			status.textContent = i18n.saveError;
		}
		setTimeout(() => { status.textContent = ''; }, 4000);
	});

	document.getElementById('ldapadsync-run').addEventListener('click', async () => {
		status.textContent = i18n.running;
		try {
			const data = await post('/apps/ldapadsync/run', {});
			const s = data.stats || {};
			status.textContent =
				i18n.done + ' ' + (s.checked ?? 0) +
				', ' + i18n.disabled + ' ' + (s.disabled ?? 0) +
				((s.would_disable && s.would_disable.length)
					? ', ' + i18n.candidates + ': ' + s.would_disable.length : '');
			setTimeout(() => location.reload(), 2000);
		} catch (e) {
			status.textContent = i18n.runError;
		}
	});
})();
