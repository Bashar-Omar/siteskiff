(() => {
	'use strict';
	const panel = document.getElementById('ss-routes');
	const button = panel?.querySelector('[data-download]');
	if (!button) return;
	const ar = panel.lang === 'ar';
	const folder = panel.querySelector('[data-folder]');
	const database = panel.querySelector('[data-database]');
	const rows = [...panel.querySelectorAll('[data-site]')];
	const origins = new Set(rows.map(row => {
		const value = row.closest('label').querySelector('bdi').textContent.split(' · ')[1];
		try { return new URL(value.includes('://') ? value : 'https://' + value).hostname; }
		catch { return ''; }
	}));
	function collect() {
		const errors = new Set();
		const sites = {};
		const used = new Map();
		if (!/^[a-z][a-z0-9_-]{2,48}$/.test(folder.value)) errors.add(folder);
		if (!/^ssk_clone_[a-z0-9_]{1,48}$/.test(database.value)) errors.add(database);
		for (const row of rows) {
			const value = row.value.replace(/\/+$/, '');
			const match = /^https?:\/\/((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+test)((?:\/[a-zA-Z0-9_-]+)*)$/.exec(value);
			if (!match || match[1].length > 253 || origins.has(match[1]) || (row.dataset.main === '1' && match[2])) {
				errors.add(row);
				continue;
			}
			const route = (match[1] + match[2]).toLowerCase();
			if (used.has(route)) {
				errors.add(used.get(route));
				errors.add(row);
			}
			used.set(route, row);
			sites[row.dataset.site] = value;
		}
		for (const input of [folder, database, ...rows]) input.setAttribute('aria-invalid', String(errors.has(input)));
		button.disabled = errors.size > 0;
		panel.querySelector('[data-status]').textContent = button.disabled
			? (ar ? 'راجع الحقول المميزة. العنوان الرئيسي بدون مسار، وكل وجهة لازم تكون مختلفة عن المصدر.' : 'Review the marked fields. Use a fresh host, keep the main URL at its root and avoid duplicate routes.')
			: (ar ? 'عدد المواقع في الخريطة ' : 'Sites in map · ') + rows.length;
		return { database: database.value, folder: folder.value, sites };
	}
	panel.addEventListener('input', collect);
	button.addEventListener('click', () => {
		const map = collect();
		if (button.disabled) return;
		const link = document.createElement('a');
		link.download = 'map.json';
		link.href = URL.createObjectURL(new Blob([JSON.stringify(map, null, 2)], { type: 'application/json' }));
		link.click();
		setTimeout(() => URL.revokeObjectURL(link.href), 10000);
	});
	collect();
})();
