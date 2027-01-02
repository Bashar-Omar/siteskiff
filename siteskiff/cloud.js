(() => {
	'use strict';
	const translate = label => window.SiteSkiffStrings?.[label] ?? label;
	const el = id => document.getElementById('ssc-' + id);
	if (!el('form')) return;
	const panel = document.getElementById('ss-cloud');
	const action = name => panel.querySelector('[data-cloud="' + name + '"]');
	const messages = {
		settings:translate('Check private Drive configuration and the original storage key.'),
		quota:translate('Drive storage is full. Make room, then retry. Your encrypted copy is retained.'),
		reconnect:translate('Reconnect to the original Google account and retry.'),
		retry:translate('Temporary network or rate limit. The queue will retry with backoff.'),
		integrity:translate('Verification failed. Check the original backup before continuing.'),
		stale:translate('The selected item changed. Refresh to continue.'),
		drive:translate('Drive rejected the request. Check API configuration and access.'),
		space:translate('Insufficient or unknown private disk space.'),
		account:translate('Select the Google account first used for this queue.'),
		queue:translate('The eight-copy queue is full. Complete or remove pending copies.'),
		inbox:translate('Review the current Import inbox before receiving another package.'),
		envelope:translate('Enter the public key only.'),
		busy:translate('Another worker is active. Refresh to see its progress.'),
		revoke:translate('Google did not confirm revocation. Revoke access in Google Account settings.')
	};
	let state, running = false, stop = false;
	const size = n => (n / 1048576).toFixed(2) + ' MiB';
	async function request(command, params = {}) {
		const body = new URLSearchParams({command, action:'siteskiff_drive',nonce:panel.dataset.nonce,...params});
		const response = await fetch(window.ajaxurl, {method:'POST', credentials:'same-origin', body});
		const result = await response.json();
		if (!result.success) throw new Error(result.data);
		return result.data;
	}
	function draw(cloud) {
		if (!cloud) return;
		state = cloud;
		const first = cloud.queue[0];
		el('connected').hidden = !cloud.connected;
		if (el('forget-client')) el('forget-client').hidden = cloud.connected;
		action('connect').textContent = cloud.connected ? translate('Reconnect Google Drive') : translate('Connect Google Drive');
		action('upload').hidden = !el('package').value;
		action('schedule').textContent = cloud.auto ? translate('Disable scheduled delivery') : translate('Enable scheduled delivery');
		action('tick').hidden = !first || !cloud.connected;
		action('drop').hidden = !first;
		el('progress').hidden = !first;
		el('progress').value = first ? first.offset / first.size : 0;
		el('state').textContent = [
			cloud.connected ? translate('Connected') : translate('Disconnected'),cloud.queue.length + translate(' pending'),
			first && first.kind + ' · ' + size(first.offset) + translate(' of ') + size(first.size),
			cloud.last_schedule && translate('Latest scheduled delivery · ') + cloud.last_schedule,
			cloud.error && (messages[cloud.error] || cloud.error),
			cloud.after > Date.now()/1000 && translate('Retry after ') + new Date(cloud.after*1000).toLocaleTimeString()
		].filter(Boolean).join(' · ');
		el('history').replaceChildren(...cloud.history.map(item => {
			const line = document.createElement('p');
			line.textContent = translate('Verified') + ' · ' + item.name + ' · ' + size(item.size) + ' ';
			if (item.kind === 'portable' && cloud.connected) {
				const pick = document.createElement('button');
				pick.textContent = translate('Receive in inbox');
				pick.onclick = () => run('receive', item.id);
				line.append(pick);
			}
			return line;
		}));
	}
	async function refresh() {
		const result = await request('status');
		el('package').value = result.package;
		el('download').disabled = !result.package;
		el('ready').textContent = result.package ? translate('Ready · ') + result.package.slice(0,10) : translate('Finish a portable package, then refresh.');
		draw(result.cloud);
	}
	async function run(op, id) {
		if (running) return;
		if ((op === 'upload' || (op === 'schedule' && !state.auto)) && !el('recipient').reportValidity()) return;
		if (op === 'forget' && !confirm(translate('Remove credentials locally? Revoke this app separately in your Google account.'))) return;
		if (op === 'disconnect' && !confirm(translate('Revoke Drive access for this application? Other connections to the same app may be affected.'))) return;
		if (op === 'drop' && !confirm(translate('Remove only the first encrypted queue copy? This cannot be undone.'))) return;
		stop = false;
		running = true;
		el('error').textContent = '';
		panel.querySelectorAll('[data-cloud]').forEach(b => b.disabled = true);
		try {
			if (op === 'status') return await refresh();
			if (op === 'connect') return location.assign((await request(op)).url);
			if (op === 'receive') {
				el('stop').hidden = false;
				do {
					const box = await request(op, {id});
					el('progress').hidden = false;
					el('progress').value = box.received / box.size;
					el('state').textContent = translate('Receiving · ') + size(box.received) + translate(' of ') + size(box.size);
					if (box.phase === 'encrypted') {
						location.assign(panel.dataset.inbox);
						el('state').textContent = translate('Received. Unlock in Import a backup.');
						break;
					}
				} while (!stop);
				return;
			}
			if (op !== 'tick') {
				const params = {};
				if (op === 'disconnect' && el('keep')?.checked) params.keep = '1';
				if (op === 'drop') params.id = state.queue[0].id;
				if (op === 'upload') params.id = el('package').value;
				if (op === 'schedule') params.enable = state.auto ? '0' : '1';
				if (op === 'upload' || params.enable === '1') params.recipient = el('recipient').value;
				draw(await request(op, params));
				if (panel.dataset.client === '1' && ['disconnect','forget'].includes(op)) {
					const url = new URL(location.href);
					url.searchParams.delete('client_setup');
					url.searchParams.delete('drive');
					url.hash = 'ss-cloud';
					history.replaceState(null, '', url);
					location.reload();
					return;
				}
			}
			if (['upload','tick'].includes(op)) {
				el('stop').hidden = false;
				while (state.queue.length && !stop && state.after <= Date.now()/1000) draw(await request('tick'));
			}
		} catch (err) {
			el('error').textContent = messages[err.message] || translate('Interrupted. Refresh and resume.');
			try { await refresh(); } catch { /* Preserve the original error. */ }
		} finally {
			running = false;
			if (el('stop')) el('stop').hidden = true;
			panel.querySelectorAll('[data-cloud]').forEach(b => b.disabled = false);
		}
	}
	panel.querySelectorAll('[data-cloud]').forEach(b => b.onclick = () => run(b.dataset.cloud));
	if (el('stop')) el('stop').onclick = () => { stop = true; };
	panel.ontoggle = () => { if (panel.open) run('status'); else stop = true; };
	if (location.hash === '#ss-cloud') {
		panel.open = true;
		const outcome = new URLSearchParams(location.search).get('drive');
		if (outcome && outcome !== 'connected') el('error').textContent = messages[outcome] || translate('Could not connect.');
	}
})();
