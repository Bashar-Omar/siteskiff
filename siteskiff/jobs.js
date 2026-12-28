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
	let job = { phase: 'idle' }, running = false, busy = false, pause = false;
	const filters = () => Object.fromEntries(['extensions','minimum','maximum','since'].map(key => [key, el(key).value]));
	const parents = () => [...form.querySelectorAll('input:checked')].map(box => box.dataset.parent).filter(k => k && !selected().includes(k));
	el('add').onclick = () => {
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
		if (el('quick')) el('quick').disabled = busy || !keys.length || Object.values(filters()).some(Boolean) || keys.some(k => k.startsWith('uploads/'));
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
		const body = new URLSearchParams({ action: 'siteskiff_job', token: root.dataset.token, job: job.id || '', command });
		if (command === 'start') { body.set('keys', JSON.stringify(selected())); body.set('filter', JSON.stringify(filters())); }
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
		}
	}
	form.addEventListener('change', selection);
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
