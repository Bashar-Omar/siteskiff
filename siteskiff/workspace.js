(() => {
	'use strict';
	const root = document.querySelector('#ss[data-view]');
	if (!root) return;
	const nav = root.querySelector('.ss-nav');
	const toggle = root.querySelector('.sk-switch');
	const expand = open => toggle.setAttribute('aria-expanded', String(open));
	toggle.hidden = false;
	toggle.onclick = () => expand(toggle.getAttribute('aria-expanded') !== 'true');
	nav.addEventListener('keydown', event => {
		if (event.key === 'Escape' && toggle.offsetWidth) {
			expand(false);
			toggle.focus();
		}
	});
	const current = root.querySelector('.ss-modes [aria-current]');
	if (current) {
		const bar = current.parentElement;
		bar.scrollLeft += current.getBoundingClientRect().left - bar.getBoundingClientRect().left -
			(bar.clientWidth - current.offsetWidth) / 2;
	}
	// Let tool scripts register their native toggle handlers first.
	const screen = root.querySelector('.ss-work > details');
	if (screen) document.addEventListener('DOMContentLoaded', () => { screen.open = true; }, {once:true});
})();
