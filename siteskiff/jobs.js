(() => {
	'use strict';
	const root = document.getElementById('ss');
	if (!root) return;
	const el = name => document.getElementById('ss-' + name);
	const form = root.querySelector('form');
	const selected = () => [...form.querySelectorAll('input:checked')].map(node => node.value);
	const doctor = JSON.parse(el('info').textContent);
	const bytes = n => (n / 1048576).toFixed(2) + ' MiB';
	const messages = {
		denied: 'Session expired or access denied. Reload and sign in again.',
		selection: 'Select listed items and check the file filters.',
		storage: 'Check private storage permissions and file locking.',
		io: 'Storage or connection interrupted. Check free space, then reload to continue.',
		source_changed: 'Source changed or became unreadable. Discard and create a fresh snapshot.',
		empty: 'No eligible files in this selection. Discard and choose another folder.',
		busy: 'Another request is active. Wait for it to finish and retry.',
		existing: 'An existing job is available. Reload to see it.',
		stale: 'This job has changed. Reload to check the current snapshot.',
		corrupt: 'Verification failed. Discard this snapshot and retry.',
		truncated: 'Storage is incomplete. Discard this snapshot and retry.'
	};
	let folder = '', generation = 0;
	let job = { phase: 'idle' }, running = false, busy = false, pause = false;
	const filters = () => Object.fromEntries(['extensions','minimum','maximum','since'].map(key => [key, el(key).value]));
	const parents = () => [...form.querySelectorAll('input:checked')].map(box => box.dataset.parent).filter(k => k && !selected().includes(k));
	el('add').onclick = () => {
		reset();
		const extra = parents();
		for (const box of form.querySelectorAll('input[type=checkbox]')) if (extra.includes(box.value)) box.checked = true;
		selection();
	};
	function selection() {
		const missing = [...new Set(parents())];
		el('parent').textContent = missing.length ? 'Child themes may require ' + missing.join(', ') : '';
		el('add').hidden = !missing.length;
		const keys = selected();
		el('start').disabled = busy || !keys.length || root.dataset.ready !== '1';
		if (el('quick')) el('quick').disabled = busy || !!folder || !keys.length || Object.values(filters()).some(Boolean) || keys.some(k => k.startsWith('uploads/'));
	}
	function render() {
		const idle = job.phase === 'idle', ready = job.phase === 'ready';
		el('job').hidden = idle;
		el('create').hidden = el('select').hidden = !idle;
		selection();
		if (idle) return;
		const phases = { scan: 'Indexing files', capture: 'Writing snapshot', verify: 'Verifying stored parts', ready: 'Verified · file snapshot' };
		const phase = job.error ? 'Stopped' : (job.paused ? 'Paused' : phases[job.phase]);
		if (el('phase').textContent !== phase) el('phase').textContent = phase;
		const progress = el('progress');
		progress.max = 1;
		if (job.phase === 'scan') progress.removeAttribute('value');
		else progress.value = ready ? 1 : job.phase === 'verify' ? job.checked / job.written : job.bytes / (job.total || 1);
		el('count').textContent = job.phase === 'scan' ? job.files + ' files found · total pending' :
			job.done + ' / ' + job.files + ' files · ' + bytes(job.bytes) + ' / ' + bytes(job.total) + ' · ' + job.parts + ' parts';
		const reasons = Object.entries(job.skipped).map(([key,n]) => key + ' × ' + n);
		el('skips').hidden = !reasons.length;
		el('skips').querySelector('pre').textContent = [...reasons, ...job.examples].join('\n');
		el('download').hidden = !ready;
		if (ready) el('download').href = job.url;
		el('pause').hidden = ready || !running || !!job.error;
		el('resume').hidden = ready || running || !!job.error;
		el('discard').disabled = running || busy;
		if (job.error) el('alert').textContent = messages[job.error] || 'Snapshot stopped. Discard and retry.';
	}
	async function send(command) {
		const body = new URLSearchParams({ action: 'siteskiff_job', token: root.dataset.token, job: job.id || '', revision: String(job.revision || 0), command });
		if (command === 'start') { body.set('folder', folder); body.set('keys', JSON.stringify(selected())); body.set('filter', JSON.stringify(filters())); }
		const response = await fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body });
		const result = await response.json();
		if (!result.success) throw new Error(result.data || 'denied');
		job = result.data;
	}
	async function execute(command) {
		if (busy) return;
		busy = true;
		running = ['start','resume'].includes(command);
		pause = false;
		el('alert').textContent = '';
		render();
		try {
			await send(command);
			if (running && document.activeElement === document.body) el('pause').focus();
			while (running && !job.error && !['ready','idle'].includes(job.phase)) {
				render();
				if (pause) { await send('pause'); break; }
				await send('tick');
			}
		} catch (e) {
			el('alert').textContent = messages[e.message] || messages.io;
		} finally {
			busy = running = false;
			render();
			if (command !== 'status' && (document.activeElement === document.body || document.activeElement === el('pause'))) {
				if (job.phase === 'ready') el('download').focus();
				else if (job.phase === 'idle') el('start').focus();
				else (job.error ? el('discard') : el('resume')).focus();
			}
		}
	}
	async function lookup(command, extra) {
		const body = new URLSearchParams({ action:'siteskiff_job', token:root.dataset.token, command, ...extra });
		const response = await fetch(window.ajaxurl, {method:'POST', credentials:'same-origin', body});
		const result = await response.json();
		if (!result.success) throw new Error('Unavailable. Select one valid directory or reload.');
		return result.data;
	}
	function reset() {
		generation++;
		folder = '';
		el('path').textContent = '';
		el('browser').querySelector('summary').textContent = 'Choose a single subfolder';
		el('children').replaceChildren();
		selection();
	}
	async function openFolder(id = '', offset = 0) {
		const request = ++generation;
		if (selected().length !== 1) { el('path').textContent = 'Select exactly one component first.'; return; }
		try {
			const page = await lookup('folders', {root:selected()[0], folder:id, offset});
			if (generation !== request) return;
			folder = id;
			el('browser').querySelector('summary').textContent = id ? 'Selected folder · ' + page.label : 'Choose a single subfolder';
			el('path').textContent = 'Snapshot scope · ' + page.label;
			el('children').replaceChildren();
			function choice(label, callback) {
				const button = document.createElement('button');
				button.type = 'button';
				button.textContent = label;
				button.onclick = callback;
				el('children').append(button);
			}
			for (const child of page.children) choice(child.label, () => openFolder(child.id));
			if (page.next !== null) choice('Next page →', () => openFolder(id, page.next));
			selection();
		} catch (_) {
			if (request === generation) { reset(); el('path').textContent = 'Cannot browse. Select a directory and retry.'; }
		}
	}
	el('browse').onclick = () => openFolder();
	el('reset').onclick = reset;
	el('media').onclick = async () => {
		el('media').disabled = true;
		let offset = 0, checked = 0, missing = 0, examples = [];
		try {
			do {
				const batch = await lookup('media', {offset});
				offset = batch.next;
				checked += batch.checked;
				missing += batch.missing.length;
				examples = [...examples, ...batch.missing].slice(0, 12);
				el('media-result').textContent = checked + ' originals checked · ' + missing + ' missing or offloaded' +
					(examples.length ? ' · Example IDs ' + examples.join(', ') : '') + (offset === null ? ' · Complete' : '');
			} while (offset !== null);
		} catch (_) { el('media-result').textContent = 'Check incomplete. Retry after checking access.'; }
		finally { el('media').disabled = false; }
	};
	form.addEventListener('change', event => {
		if (event.target.type === 'checkbox') reset();
		else selection();
	});
	form.addEventListener('input', selection);
	el('start').onclick = () => execute('start');
	el('resume').onclick = () => execute('resume');
	el('pause').onclick = () => { pause = true; };
	el('discard').onclick = () => {
		if (window.confirm('Remove this local snapshot and all its checkpoints? Original files will stay in place.')) execute('discard');
	};
	el('report').onclick = () => {
		const report = { doctor, phase: job.phase, files: job.files, parts: job.parts, bytes: job.bytes, error: job.error, skipped: job.skipped };
		const a = document.createElement('a');
		a.download = 'siteskiff-report.json';
		a.href = URL.createObjectURL(new Blob([JSON.stringify(report,null,2)], { type: 'application/json' }));
		a.click();
		setTimeout(() => URL.revokeObjectURL(a.href), 5000);
	};
	if (root.dataset.ready === '1') execute('status');
	else selection();
})();
(() => {
	'use strict';
	const db = document.getElementById('ss-db');
	if (!db) return;
	const tables = [...db.querySelectorAll('[data-table]:enabled')];
	function update() {
		const names = tables.filter(c => c.checked).map(c => c.value);
		db.elements.selected_tables.value = JSON.stringify(names);
		db.querySelector('button[type=submit]').disabled = !names.length || !db.elements.private_backup.checked;
		document.getElementById('ss-related').textContent = names.length + ' selected. ' +
			(names.length < tables.length ? 'Partial export. Check linked tables, including metadata and order items.' : 'Check any disabled or custom tables separately.');
	}
	db.addEventListener('change', update);
	for (const id of ['ss-all', 'ss-none']) {
		document.getElementById(id).onclick = () => {
			for (const c of tables) c.checked = id === 'ss-all';
			update();
		};
	}
	update();
})();
