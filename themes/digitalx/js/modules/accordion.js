export function initAccordion({
	rootSelector,
	itemSelector,
	triggerSelector,
	panelSelector,
	openClass = 'is-open',
	singleOpen = true,
}) {
	const roots = document.querySelectorAll(rootSelector);
	if (!roots.length) return;

	roots.forEach((root) => {
		const items = Array.from(root.querySelectorAll(itemSelector));

		const setItemState = (item, shouldOpen) => {
			const trigger = item.querySelector(triggerSelector);
			const panel = item.querySelector(panelSelector);

			item.classList.toggle(openClass, shouldOpen);
			trigger?.setAttribute('aria-expanded', String(shouldOpen));
			panel?.setAttribute('aria-hidden', String(!shouldOpen));
		};

		items.forEach((item) => {
			const trigger = item.querySelector(triggerSelector);
			if (!trigger) return;

			trigger.addEventListener('click', () => {
				const isCurrentlyOpen = item.classList.contains(openClass);

				if (singleOpen && !isCurrentlyOpen) {
					items.forEach((otherItem) => {
						if (otherItem !== item && otherItem.classList.contains(openClass)) {
							setItemState(otherItem, false);
						}
					});
				}

				setItemState(item, !isCurrentlyOpen);
			});
		});
	});
}
