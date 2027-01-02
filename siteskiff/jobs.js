(() => {
	'use strict';
	const translate = label => window.SiteSkiffStrings?.[label] ?? label;
	const root = document.getElementById('ss');
	if (!root) return;
	const el = name => document.getElementById('ss-' + name);
	const form = el('files');
	if (!form) return;
	const selected = () => [...form.querySelectorAll('input:checked')].map(node => node.value);
	const doctor = JSON.parse(el('info').textContent);
	const bytes = n => (n / 1048576).toFixed(2) + ' MiB';
	const messages = {
		package_error: translate('Packaging failed. Check disk space, ZIP support and time limits. Discard this copy before retrying.'),
		database_failed: translate('Table capture failed. Review table availability, storage and server limits. Discard and retry.'),
		denied: translate('Session expired or access denied. Reload and sign in again.'),
		selection: translate('Select listed items and check the file filters.'),
		storage: translate('Check private storage permissions and file locking.'),
		io: translate('Storage or connection interrupted. Check free space, then reload to continue.'),
		source_changed: translate('Source changed or became unreadable. Discard and create a fresh snapshot.'),
		empty: translate('No eligible files in this selection. Discard and choose another folder.'),
		busy: translate('Another request is active. Wait for it to finish and retry.'),
		existing: translate('An existing job is available. Reload to see it.'),
		stale: translate('This job has changed. Reload to check the current snapshot.'),
		corrupt: translate('Verification failed. Discard this snapshot and retry.'),
		truncated: translate('Storage is incomplete. Discard this snapshot and retry.')
	};
	let folder = '', generation = 0;
	function announce(message) {
		const status = el('announce');
		if (status.textContent !== message) status.textContent = message;
	}
	let job = { phase: 'idle' }, running = false, busy = false, pause = false;
	const filters = () => Object.fromEntries(['extensions','minimum','maximum','since'].map(key => [key, el(key).value]));
	const parents = () => [...form.querySelectorAll('input:checked')].map(box => box.dataset.parent).filter(k => k && !selected().includes(k));
	el('add').onclick = () => {
		reset();
		const extra = parents();
		for (const box of form.querySelectorAll('input[type=checkbox]')) if (extra.includes(box.value)) box.checked = true;
		selection();
	};
	const picker = el('portable');
	let plan = null, review = 0;
	const groups = () => [...el('groups').querySelectorAll(':checked')].map(c => c.value);
	function allowScan() {
		if (picker) el('bundle').disabled = busy || !plan || !!plan.blockers.length || !el('private').checked || root.dataset.ready !== '1';
	}
	function invalidate() {
		++review;
		plan = null;
		el('preview').hidden = true;
		el('private').checked = false;
		el('plan-note').textContent = '';
		allowScan();
	}
	if (picker) {
		const boxes = [...el('groups').querySelectorAll('input')];
		el('groups').onchange = invalidate;
		el('private').onchange = allowScan;
		el('plan').onclick = async () => {
			invalidate();
			const request = review;
			const note = el('plan-note');
			if (!groups().length) { note.textContent = translate('Choose at least one content group.'); return; }
			note.textContent = translate('Resolving local folders and eligible tables…');
			try {
				const data = await lookup('plan', {groups:JSON.stringify(groups())});
				if (review !== request) return;
				plan = data;
				for (const [id, items] of [['included', plan.include], ['tables', plan.tables], ['excluded', plan.omit]]) {
					el(id).replaceChildren(...items.map(value => {
						const li = document.createElement('li');
						li.textContent = value;
						return li;
					}));
				}
				el('preview').hidden = false;
				note.textContent = plan.blockers.length ? translate('Cannot start · ') + plan.blockers.join(', ').replaceAll('_', ' ') :
					'WordPress ' + plan.wordpress + ' · ' + plan.tables.length + translate(' tables · roughly ') + bytes(plan.estimate) + translate(' in database storage. File sizes will be measured next.');
				allowScan();
			} catch (_) {
				if (review === request) note.textContent = translate('Could not load the plan. Check access and reload.');
			}
		};
		el('bundle').onclick = () => execute('bundle');
		el('save').onclick = () => {
			if (!groups().length) { el('plan-note').textContent = translate('Choose at least one content group.'); return; }
			const a = document.createElement('a');
			a.download = 'siteskiff-recipe.json';
			a.href = URL.createObjectURL(new Blob([JSON.stringify({format:'ssk-recipe/1', groups:groups()})], {type:'application/json'}));
			a.click();
			setTimeout(() => URL.revokeObjectURL(a.href), 5000);
		};
		el('load').onclick = () => el('recipe').click();
		el('recipe').onchange = async event => {
			const file = event.target.files[0];
			event.target.value = '';
			if (!file) return;
			invalidate();
			const request = review;
			try {
				if (file.size > 4096) throw new Error();
				const value = JSON.parse(await file.text());
				if (request !== review) return;
				const list = value.groups;
				if (Object.keys(value).length !== 2 || value.format !== 'ssk-recipe/1' || !Array.isArray(list) || !list.length ||
					new Set(list).size !== list.length || list.some(g => !boxes.some(b => b.value === g))) throw new Error();
				for (const box of boxes) box.checked = list.includes(box.value);
				el('plan-note').textContent = translate('Recipe loaded. Review the current site before starting.');
			} catch (_) { el('plan-note').textContent = translate('Invalid recipe. No changes applied.'); }
		};
	}
	function selection() {
		const missing = [...new Set(parents())];
		el('parent').textContent = missing.length ? translate('Child themes may require ') + missing.join(', ') : '';
		el('add').hidden = !missing.length;
		const keys = selected();
		el('start').disabled = busy || !keys.length || root.dataset.ready !== '1';
		if (el('quick')) el('quick').disabled = busy || !!folder || !keys.length || Object.values(filters()).some(Boolean) || keys.some(k => k.startsWith('uploads/'));
	}
	function render() {
		const idle = job.phase === 'idle', ready = job.phase === 'ready';
		el('job').hidden = idle;
		if (picker) {
			picker.hidden = !idle;
			allowScan();
		}
		el('create').hidden = el('select').hidden = !idle;
		selection();
		if (idle) return;
		const phases = { scan: translate('Indexing files'), capture: translate('Writing snapshot'), verify: translate('Verifying stored parts'), review:translate('Review before capture'), database:translate('Capturing InnoDB tables'), package:translate('Building and verifying the ZIP'), ready: job.portable ? translate('Verified · portable package') : translate('Verified · file snapshot') };
		const phase = job.error ? translate('Stopped') : (job.paused && job.phase !== 'review' ? translate('Paused') : phases[job.phase]);
		if (el('phase').textContent !== phase) el('phase').textContent = phase;
		const progress = el('progress');
		progress.max = 1;
		if (['scan','database','package'].includes(job.phase)) progress.removeAttribute('value');
		else progress.value = ready ? 1 : job.phase === 'verify' ? job.checked / (job.written || 1) : job.bytes / (job.total || 1);
		el('count').textContent = job.phase === 'review' ? job.files + translate(' files · ') + bytes(job.total) + translate(' before compression') :
			job.phase === 'scan' ? job.files + translate(' files found · total pending') :
			job.done + ' / ' + job.files + translate(' files · ') + bytes(job.bytes) + ' / ' + bytes(job.total) + ' · ' + job.parts + translate(' parts');
		const measured = progress.hasAttribute('value') && ['capture','verify'].includes(job.phase);
		const milestone = measured && running && !job.paused ? Math.floor(progress.value * 4) * 25 : 0;
		progress.setAttribute('aria-valuetext', measured ? phase + ' · ' + Math.round(progress.value * 100) + '%' : phase);
		if (!job.error && !pause && !el('alert').textContent) announce(phase + (milestone ? ' · ' + milestone + '%' : ''));
		el('scope').hidden = !job.portable;
		if (job.portable) {
			el('scope').textContent = job.tables + translate(' tables · ') + job.groups.join(', ') + ' · ' +
				(ready ? bytes(job.package_size) + translate(' download. Verify with tools/portable.py.') :
				translate('Review exclusions before continuing. Database and ZIP each require one uninterrupted request.'));
		}
		el('review').hidden = !job.review;
		if (job.review) el('review').href = job.review;
		el('resume').textContent = job.phase === 'review' ? translate('Create portable backup') : translate('Continue');
		el('download').textContent = job.portable ? translate('Download .ssk.zip') : translate('Download .ssk');
		const reasons = Object.entries(job.skipped).map(([key,n]) => key + ' × ' + n);
		el('skips').hidden = !reasons.length;
		el('skips').querySelector('pre').textContent = [...reasons, ...job.examples].join('\n');
		el('download').hidden = !ready;
		if (ready) el('download').href = job.url;
		el('pause').hidden = ready || !running || !!job.error;
		el('resume').hidden = ready || running || !!job.error;
		el('discard').disabled = running || busy;
		if (job.error) el('alert').textContent = messages[job.error] || translate('Snapshot stopped. Discard and retry.');
	}
	async function send(command) {
		const body = new URLSearchParams({ action: 'siteskiff_job', token: root.dataset.token, job: job.id || '', revision: String(job.revision || 0), command });
		if (command === 'bundle') {
			body.set('groups', JSON.stringify(groups()));
			body.set('binding', plan.binding);
			body.set('private_backup', el('private').checked ? '1' : '0');
		}
		if (command === 'start') { body.set('folder', folder); body.set('keys', JSON.stringify(selected())); body.set('filter', JSON.stringify(filters())); }
		const response = await fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body });
		const result = await response.json();
		if (!result.success) throw new Error(result.data || 'denied');
		job = result.data;
		if (picker && ['bundle','discard'].includes(command)) invalidate();
	}
	async function execute(command) {
		if (busy) return;
		const owner = document.activeElement;
		const follow = () => command !== 'status' && [owner, document.body, el('pause')].includes(document.activeElement);
		busy = true;
		running = ['start','resume','bundle'].includes(command);
		pause = false;
		el('alert').textContent = '';
		render();
		try {
			await send(command);
			if (command === 'discard') announce(translate('Snapshot discarded. Original files are unchanged.'));
			if (running && !job.paused && !job.error) {
				render();
				if (follow() && !el('pause').hidden) el('pause').focus();
			}
			while (running && !job.paused && !job.error && !['ready','idle'].includes(job.phase)) {
				render();
				if (pause) { await send('pause'); break; }
				await send('tick');
			}
		} catch (e) {
			el('alert').textContent = messages[e.message] || messages.io;
		} finally {
			const restore = follow();
			busy = running = pause = false;
			render();
			if (restore) {
				if (el('alert').textContent) el('alert').focus();
				else if (job.phase === 'ready') el('download').focus();
				else if (job.phase === 'idle') {
					const next = picker ? el('plan') : el('start');
					(next.disabled ? form.querySelector('#ss-select input:enabled') : next)?.focus();
				}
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
		el('browser').querySelector('summary').textContent = translate('Choose a single subfolder');
		el('children').replaceChildren();
		selection();
	}
	async function openFolder(id = '', offset = 0) {
		const request = ++generation;
		if (selected().length !== 1) { el('path').textContent = translate('Select exactly one component first.'); return; }
		try {
			const page = await lookup('folders', {root:selected()[0], folder:id, offset});
			if (generation !== request) return;
			folder = id;
			el('browser').querySelector('summary').textContent = id ? 'Selected folder · ' + page.label : translate('Choose a single subfolder');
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
	el('pause').onclick = () => {
		pause = true;
		announce(translate('Pausing after the current step…'));
	};
	el('discard').onclick = () => {
		if (window.confirm(translate('Remove this local snapshot and all its checkpoints? Original files will stay in place.'))) execute('discard');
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
	const translate = label => window.SiteSkiffStrings?.[label] ?? label;
	const db = document.getElementById('ss-db');
	if (!db) return;
	const tables = [...db.querySelectorAll('[data-table]:enabled')];
	function update() {
		const names = tables.filter(c => c.checked).map(c => c.value);
		db.elements.selected_tables.value = JSON.stringify(names);
		db.querySelector('button[type=submit]').disabled = !names.length || !db.elements.private_backup.checked;
		document.getElementById('ss-related').textContent = names.length + translate(' selected. ') +
			(names.length < tables.length ? translate('Partial export. Check linked tables, including metadata and order items.') : translate('Check any disabled or custom tables separately.'));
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
