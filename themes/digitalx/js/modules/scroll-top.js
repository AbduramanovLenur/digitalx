export function initScrollTop({ triggerSelector }) {
	const trigger = document.querySelector(triggerSelector);
	if (!trigger) return;

	trigger.addEventListener('click', () => {
		window.scrollTo({
			top: 0,
			behavior: 'smooth',
		});
	});
}
