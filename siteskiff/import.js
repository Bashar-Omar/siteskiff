(() => {
	'use strict';
	const translate = label => window.SiteSkiffStrings?.[label] ?? label;
	const panel = document.getElementById('ssi');
	if (!panel) return;
	const el = id => document.getElementById('ssi-' + id);
	const size = n => (n / 1048576).toFixed(2) + ' MiB';
	const hash = async data => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', data)),
		x => x.toString(16).padStart(2,'0')).join('');
	let job = {phase:'empty'}, busy = false, stop = false;
	const messages = {
		unlock:translate('Unable to unlock. Check the recovery key, package, PHP sodium and HTTPS.'),
		stale: translate('The inbox changed. Refresh and select the original file again.'),
		mismatch: translate('This file does not match the received bytes. Select the original file.'),
		busy: translate('The inbox is busy. Refresh when the current request finishes.'),
		denied: translate('Access expired. Sign in again.'),
		space: translate('Free space is insufficient or unknown. Check the private storage volume.'),
		storage: translate('A private storage location outside the web root is required.'),
		https: translate('The browser needs HTTPS or localhost to verify upload chunks.')
	};
	async function request(command, extra = {}) {
		const body = new FormData();
		const fields = {action:'siteskiff_import', command, token:panel.dataset.token, id:job.id || '', revision:job.revision || 0, ...extra};
		for (const [key, value] of Object.entries(fields)) body.append(key, value);
		const response = await fetch(window.ajaxurl, {method:'POST', credentials:'same-origin', body});
		const result = await response.json();
		if (!result.success) throw new Error(result.data);
		job = result.data;
	}
	function render() {
		const phase = job.phase, report = job.report;
		const receiving = phase === 'receiving';
		el('local').hidden = busy || !job.local;
		if (job.local) el('local').textContent = translate('Use server package · ') + job.local.slice(0,10);
		el('picker').hidden = !receiving && phase !== 'empty';
		el('upload').disabled = busy || !el('file').files.length;
		el('file').disabled = el('refresh').disabled = busy;
		el('upload').textContent = receiving ? translate('Verify file and resume') : translate('Upload');
		el('inspect').hidden = busy || phase !== 'uploaded';
		el('clear').hidden = busy || phase === 'empty' || !!job.restore;
		el('progress').hidden = !receiving;
		el('progress').value = receiving ? job.received / job.size : 0;
		el('pause').hidden = !receiving || !busy;
		el('card').hidden = !report;
		el('unlock').hidden = phase !== 'encrypted' || busy;
		el('open').disabled = location.protocol !== 'https:' || busy;
		const labels = {
			empty:translate('Inbox empty. Unfinished uploads expire after 24 hours of inactivity.'),
			receiving: receiving ? translate(busy ? 'Receiving' : 'Upload paused') + ' · ' +
				Math.floor(job.received / job.size * 10) * 10 + '%' : '',
			encrypted:translate('Encrypted package received. A matching recovery key is required.'),
			uploaded:translate('Upload complete. Select Inspect to check every part and preview changes.'),
			invalid:translate('Package rejected. Remove it and retry with a valid portable export.'),
			inspected:translate('Verified package · best-effort capture')
		};
		const notice = labels[phase] || translate(phase);
		if (el('status').textContent !== notice) el('status').textContent = notice;
		if (receiving) el('progress').setAttribute('aria-valuetext', size(job.received) + translate(' of ') + size(job.size));
		if (!report) return;
		const fields = [
			[translate('Source'),job.source.home], [translate('Destination'),job.destination.home],
			[translate('WordPress install'),job.source.siteurl + ' → ' + job.destination.siteurl],
			[translate('Local content'),report.files + translate(' files · ') + size(report.bytes)],
			[translate('Database'),report.tables + translate(' tables · ') + report.rows + translate(' rows')],
			[translate('URL matches'),report.old_urls + translate(' source · ') + report.new_urls + translate(' destination')],
			['Prefix keys',report.prefix_keys],['Values needing review',report.unsupported],
			[translate('Storage estimate'),size(report.estimated_bytes) + ' · ' + translate(report.storage.replaceAll('_',' '))],
			['Database reserve',size(report.db_reserve_estimate)],[translate('Core version'),report.core_match ? translate('Matches') : translate('Different')]
		];
		if (job.restore) {
			const run = job.restore;
			fields.push(['Restore phase',translate(run.phase)],['Scope',translate(run.scope)],['Staged content',run.tables + translate(' tables · ') + run.images + translate(' images')]);
		}
		el('preview').replaceChildren(...fields.map(([key,value]) => {
			const card = document.createElement('div');
			const label = document.createElement('small');
			label.textContent = translate(key);
			const text = document.createElement('strong');
			text.dir = 'auto';
			text.textContent = value;
			card.append(label,text);
			return card;
		}));
		el('inspect').hidden = true;
	}
	async function run(action) {
		if (busy) return;
		const owner = document.activeElement;
		const initiated = panel.contains(owner) && owner.tagName === 'BUTTON';
		busy = true;
		stop = false;
		el('error').textContent = '';
		render();
		try {
			await action();
		} catch (e) {
			el('error').textContent = messages[e.message] || translate('Interrupted. Refresh to recover the last confirmed position.');
		} finally {
			const restore = initiated && panel.open && [owner,document.body,el('pause')].includes(document.activeElement);
			busy = false;
			render();
			if (restore) {
				const next = el('error').textContent ? 'error' : job.phase === 'uploaded' ? 'inspect' :
					job.phase === 'encrypted' ? 'key' : job.phase === 'empty' ? 'file' :
					job.phase === 'receiving' && !el('upload').disabled ? 'upload' : 'status';
				el(next).focus();
			}
		}
	}
	async function upload() {
		const file = el('file').files[0];
		if (!window.crypto?.subtle) throw new Error('https');
		await request('status');
		if (job.phase === 'empty') await request('begin', {size:file.size});
		if (job.phase !== 'receiving' || file.size !== job.size) throw new Error('mismatch');
		render();
		if (panel.open && document.activeElement === document.body) el('pause').focus();
		const digest = async piece => hash(await piece.arrayBuffer());
		const chain = async (prior, next) => hash(new TextEncoder().encode(prior + next));
		let proof = '';
		if (job.received) el('status').textContent = translate('Verifying the local file against acknowledged chunks…');
		for (let at = 0; at < job.received; at += job.chunk) {
			if (stop) return;
			proof = await chain(proof, await digest(file.slice(at, at + job.chunk)));
		}
		if (proof !== job.chain) throw new Error('mismatch');
		while (!stop && job.phase === 'receiving') {
			const offset = job.received;
			const piece = file.slice(offset, offset + job.chunk);
			const sum = await digest(piece);
			proof = await chain(proof, sum);
			await request('chunk', {piece, offset, digest:sum});
			if (job.chain !== proof || job.received !== offset + piece.size) throw new Error('stale');
			render();
		}
	}
	el('open').onclick = () => run(async () => {
		const file = el('key').files[0];
		el('key').value = '';
		if (!file || file.size > 256 || location.protocol !== 'https:') throw new Error('unlock');
		await request('unlock', {key:await file.text()});
	});
	el('local').onclick = () => run(() => request('local', {source:job.local}));
	el('file').onchange = render;
	el('upload').onclick = () => run(upload);
	el('pause').onclick = () => { stop = true; };
	el('inspect').onclick = () => run(async () => {
		el('status').textContent = translate('Verifying parts, file boundaries and table records…');
		await request('inspect');
	});
	el('clear').onclick = () => {
		if (window.confirm(translate('Remove this private copy and its inspection report?'))) run(async () => {
			await request('discard');
			await request('status');
			el('file').value = '';
		});
	};
	el('report').onclick = () => {
		const link = document.createElement('a');
		link.download = 'siteskiff-inspection.json';
		link.href = URL.createObjectURL(new Blob([JSON.stringify(job.report,null,2)], {type:'application/json'}));
		link.click();
		setTimeout(() => URL.revokeObjectURL(link.href),5000);
	};
	el('refresh').onclick = () => run(() => request('status'));
	panel.ontoggle = () => { if (panel.open) el('refresh').click(); else stop = true; };
})();
