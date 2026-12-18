export function initScrollReveal({
	groups = [],
	revealClass = 'is-reveal',
	visibleClass = 'is-visible',
	doneClass = 'is-reveal-done',
	delayVar = '--reveal-delay',
	rootMargin = '0px 0px -64px 0px',
	threshold = 0.08,
} = {}) {
	if (!groups.length) return;

	const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	if (reducedMotion || typeof IntersectionObserver === 'undefined') return;

	const targets = [];

	groups.forEach(({ selector, stagger = 0, maxStaggerIndex = 4 }) => {
		const nodes = document.querySelectorAll(selector);
		nodes.forEach((node, index) => {
			if (node.classList.contains(revealClass)) return;
			node.classList.add(revealClass);

			if (stagger > 0) {
				const step = Math.min(index, maxStaggerIndex);
				node.style.setProperty(delayVar, `${step * stagger}ms`);
			}

			targets.push(node);
		});
	});

	if (!targets.length) return;

	const revealElement = (el) => {
		el.classList.add(visibleClass);
		el.addEventListener(
			'transitionend',
			(event) => {
				if (event.target !== el) return;
				el.classList.add(doneClass);
				el.style.removeProperty(delayVar);
			},
			{ once: true }
		);
	};

	const observer = new IntersectionObserver(
		(entries, obs) => {
			entries.forEach((entry) => {
				if (!entry.isIntersecting) return;
				revealElement(entry.target);
				obs.unobserve(entry.target);
			});
		},
		{ rootMargin, threshold }
	);

	requestAnimationFrame(() => {
		requestAnimationFrame(() => {
			targets.forEach((el) => observer.observe(el));
		});
	});
}
