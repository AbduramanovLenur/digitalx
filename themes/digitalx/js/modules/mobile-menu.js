export function initMobileMenu({
	modalSelector,
	triggerSelector,
	headerSelector,
	modalOpenClass = 'is-open',
	triggerActiveClass = 'is-active',
	headerOpenClass = 'is-menu-open',
}) {
	const modal = document.querySelector(modalSelector);
	const trigger = document.querySelector(triggerSelector);
	const header = headerSelector ? document.querySelector(headerSelector) : null;

	if (!modal || !trigger) return;

	const open = () => {
		if (header) {
			modal.style.setProperty('--header-height', `${header.offsetHeight}px`);
		}
		modal.classList.add(modalOpenClass);
		modal.setAttribute('aria-hidden', 'false');
		trigger.classList.add(triggerActiveClass);
		trigger.setAttribute('aria-expanded', 'true');
		header?.classList.add(headerOpenClass);
		document.body.style.overflow = 'hidden';
	};

	const close = () => {
		modal.classList.remove(modalOpenClass);
		modal.setAttribute('aria-hidden', 'true');
		trigger.classList.remove(triggerActiveClass);
		trigger.setAttribute('aria-expanded', 'false');
		header?.classList.remove(headerOpenClass);
		document.body.style.overflow = '';
	};

	const toggle = () => {
		if (modal.classList.contains(modalOpenClass)) {
			close();
		} else {
			open();
		}
	};

	trigger.addEventListener('click', toggle);

	modal.querySelectorAll('a').forEach((link) => {
		link.addEventListener('click', close);
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && modal.classList.contains(modalOpenClass)) {
			close();
		}
	});
}
