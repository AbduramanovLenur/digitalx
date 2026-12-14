export function initLangSwitcher({ switcherSelector, toggleSelector, activeClass = 'is-open' }) {
	const langSwitcher = document.querySelector(switcherSelector);
	const langToggle = langSwitcher?.querySelector(toggleSelector);

	if (!langSwitcher || !langToggle) return;

	const close = () => {
		langSwitcher.classList.remove(activeClass);
		langToggle.setAttribute('aria-expanded', 'false');
	};

	langToggle.addEventListener('click', (event) => {
		event.stopPropagation();
		const isOpen = langSwitcher.classList.toggle(activeClass);
		langToggle.setAttribute('aria-expanded', String(isOpen));
	});

	document.addEventListener('click', (event) => {
		if (!langSwitcher.contains(event.target)) {
			close();
		}
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape') {
			close();
		}
	});
}
