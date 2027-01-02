(() => {
	'use strict';
	const translate = label => window.SiteSkiffStrings?.[label] ?? label;
	const el = id => document.getElementById('ssp-' + id);
	const panel = document.getElementById('ssp');
	if (!el('connect') || !el('pace')) return;
	const button = op => panel.querySelector('[data-op="' + op + '"]');
	const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
	let store = {}, stop = false, running = false, lastNotice = '', expiry;
	function clearCodes() {
		clearTimeout(expiry);
		el('copied').textContent = '';
		el('output').value = el('code').value = '';
		el('share').hidden = true;
	}
	window.addEventListener('pagehide', clearCodes);
	const errors = {
		occupied:translate('This inbox already holds another package. Review it before pairing.'),
		busy:translate('Another transfer or worker is active. Refresh and retry.'),
		address:translate('Check the exact HTTPS WordPress addresses. The source must resolve to a public IPv4 address.'),
		package:translate('Finish a portable package and refresh first.'),
		pending:translate('Approve the matching fingerprint on the old site first.'),
		transport:translate('Check PHP cURL, DNS and outbound connection policy or use a file.'),
		space:translate('Check free space on the destination.'),
		blocked:translate('Connection refused. Check the firewall, invitation and grant on the source.'),
		denied:translate('Access changed or expired. Refresh before trying again.')
	};
	const describe = (job, side) => {
		if (job.phase === 'empty') return side === 'to' ? (store.package ? translate('Ready · ') + store.package.slice(0,10) : translate('Create a portable package first.')) : translate('Waiting for an invitation.');
		if (job.phase === 'occupied') return translate('Another administrator has an active invitation.');
		const sections = [translate(job.phase.replaceAll('_',' ')), job[side], (job.size / 1048576).toFixed(2) + ' MiB', job.fingerprint];
		if (!job.closed) sections.push(translate('Expires ') + new Date(job.expires * 1000).toLocaleTimeString());
		if (job.phase === 'closed_locally') sections.push(translate('Revoke on the source now and check the inbox.'));
		if (side === 'from' && job.phase === 'delivered') sections.push(translate('Open Import to review inspection.'));
		if (job.phase === 'pulling') sections.push(job.parts + translate(' parts received') + ' · ' + job.width + translate(' at a time'));
		return sections.filter(Boolean).join(' · ');
	};
	function render() {
		const {source, target} = store;
		const label = describe(source, 'to');
		if (el('source').textContent !== label) el('source').textContent = label;
		el('target').textContent = describe(target, 'from');
		el('offer').hidden = !store.package || (!source.closed && source.phase !== 'empty');
		el('connect').hidden = !target.closed && target.phase !== 'empty';
		button('approve').hidden = source.phase !== 'pending';
		button('revoke').hidden = !['issued','pending','approved'].includes(source.phase);
		el('pace-label').hidden = button('pull').hidden = button('cancel').hidden = !['pending','pulling'].includes(target.phase);
		button('pull').textContent = target.phase === 'pulling' ? translate('Resume pull') : translate('Confirm and pull');
		el('progress').hidden = target.phase !== 'pulling';
		el('progress').value = target.received / target.size || 0;
		const percent = Math.floor(el('progress').value * 100);
		el('progress').setAttribute('aria-valuetext', percent + '%');
		const notice = target.phase === 'pulling'
			? translate('pulling') + ' · ' + (percent - percent % 10) + '%'
			: el('target').textContent;
		if (notice !== lastNotice) el('announce').textContent = lastNotice = notice;
		if (source.phase !== 'issued' || el('output').dataset.id !== source.id) el('output').value = '';
		el('share').hidden = !el('output').value;
	}
	async function request(command, extra) {
		const body = new URLSearchParams({action:'siteskiff_pair', nonce:panel.dataset.nonce, command, ...extra});
		const response = await fetch(window.ajaxurl, {method:'POST', credentials:'same-origin', body});
		const r = await response.json();
		if (!r.success) throw new Error(r.data);
		return r.data;
	}
	async function run(op) {
		if (running) return;
		const owner = document.activeElement;
		const initiated = panel.contains(owner) && op !== 'status';
		running = true;
		stop = false;
		el('error').textContent = '';
		el('pause').hidden = op !== 'pull';
		if (initiated && op === 'pull') el('pause').focus();
		panel.querySelectorAll('[data-op]').forEach(b => b.disabled = true);
		try {
			if (op === 'status') store = await request(op);
			else if (op === 'issue') {
				store.source = await request(op, {to:el('to').value.trim(),package:store.package});
				el('copied').textContent = '';
				el('output').dataset.id = store.source.id;
				el('output').value = panel.open ? store.source.code : '';
				delete store.source.code;
				clearTimeout(expiry);
				expiry = setTimeout(clearCodes, Math.max(0, Math.min(600000, store.source.expires * 1000 - Date.now())));
			} else if (op === 'claim') {
				const code = el('code').value.trim();
				el('code').value = '';
				store.target = await request(op, {from:el('from').value.trim(), code});
			} else {
				const key = ['approve','revoke'].includes(op) ? 'source' : 'target';
				const {id, fingerprint} = store[key];
				let retries = 0;
				do {
					try {
						store[key] = await request(op, {id, fingerprint});
						render();
						retries = 0;
						if (op === 'pull' && !stop && !store.target.closed && el('pace').checked) {
							await wait(3000);
						}
					} catch (err) {
						if (op !== 'pull' || !['retry','busy'].includes(err.message) || ++retries > 3) throw err;
						await wait(500 * 2 ** retries + Math.random() * 500);
					}
				} while (!stop && op === 'pull' && !store.target.closed);
				if (store.target.closed) document.getElementById('ssi-refresh')?.click();
			}
			render();
		} catch (err) {
			el('error').textContent = errors[err.message] || translate('Transfer interrupted. Refresh and continue from the last saved part.');
		} finally {
			const restore = initiated && panel.open && [document.body,owner,el('pause')].includes(document.activeElement);
			running = false;
			el('pause').hidden = true;
			panel.querySelectorAll('[data-op]').forEach(b => b.disabled = false);
			if (restore) {
				const target = el('error').textContent ? el('error') :
					op === 'issue' && !el('share').hidden ? el('copy') :
					['issue','approve','revoke'].includes(op) ? el('source') :
					stop && !button('pull').hidden ? button('pull') : el('target');
				target.focus();
			}
		}
	}
	el('pause').onclick = () => { stop = true; };
	// Never announce a secret or automatically focus the text field.
	el('copy').onclick = async () => {
		const id = el('output').dataset.id;
		if (!panel.open || !el('output').value) return;
		let message;
		try {
			await navigator.clipboard.writeText(el('output').value);
			message = translate('Code copied. Clear your clipboard after pairing.');
		} catch {
			message = translate('Clipboard unavailable. Select and copy the code in the next field.');
		}
		if (panel.open && !el('share').hidden && id === el('output').dataset.id) el('copied').textContent = message;
	};
	el('output').onclick = () => el('output').select();
	panel.querySelectorAll('[data-op]').forEach(b => b.onclick = () => run(b.dataset.op));
	panel.ontoggle = () => { if (panel.open) run('status'); else { stop = true; clearCodes(); } };
})();
