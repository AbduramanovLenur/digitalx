function clamp(value, min, max) {
	return Math.min(Math.max(value, min), max);
}

export function initProcessScroll({
	sectionSelector,
	stickySelector,
	innerSelector,
	itemSelector,
	activeClass,
	progressVar,
	overflowVar,
}) {
	const sections = document.querySelectorAll(sectionSelector);
	if (!sections.length) return;

	const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	sections.forEach((section) => {
		const stickyEl = section.querySelector(stickySelector);
		const innerEl = innerSelector ? section.querySelector(innerSelector) : null;
		const items = Array.from(section.querySelectorAll(itemSelector));
		if (!stickyEl || !items.length) return;

		const thresholds = items.map((item, index) => {
			const parsed = Number.parseFloat(item.dataset.threshold || '');
			return Number.isFinite(parsed) ? parsed : (index + 1) / items.length;
		});

		const updateOverflow = () => {
			if (!innerEl || !overflowVar) return;
			const stickyTop = Number.parseFloat(getComputedStyle(stickyEl).top) || 0;
			const availableHeight = window.innerHeight - stickyTop;
			const overflow = Math.max(0, innerEl.offsetHeight - availableHeight);
			section.style.setProperty(overflowVar, `${overflow}px`);
		};

		const render = (progress) => {
			section.style.setProperty(progressVar, progress.toFixed(4));
			items.forEach((item, index) => {
				const isActive = progress >= thresholds[index] || progress >= 0.995;
				item.classList.toggle(activeClass, isActive);
			});
		};

		if (reducedMotion) {
			render(1);
			return;
		}

		let current = 0;
		let target = 0;
		let rafId = 0;

		const computeTarget = () => {
			const stickyTop = Number.parseFloat(getComputedStyle(stickyEl).top) || 0;
			const rect = section.getBoundingClientRect();
			const scrollable = section.offsetHeight - stickyEl.offsetHeight;
			if (scrollable <= 0) return 1;
			return clamp((stickyTop - rect.top) / scrollable, 0, 1);
		};

		const tick = () => {
			const diff = target - current;
			if (Math.abs(diff) < 0.0008) {
				current = target;
				render(current);
				rafId = 0;
				return;
			}
			current += diff * 0.14;
			render(current);
			rafId = requestAnimationFrame(tick);
		};

		const onScroll = () => {
			target = computeTarget();
			if (!rafId) {
				rafId = requestAnimationFrame(tick);
			}
		};

		const onResize = () => {
			updateOverflow();
			onScroll();
		};

		updateOverflow();
		target = computeTarget();
		current = target;
		render(current);

		window.addEventListener('scroll', onScroll, { passive: true });
		window.addEventListener('resize', onResize, { passive: true });
		window.addEventListener('load', onResize, { once: true });
	});
}
