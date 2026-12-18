function clamp(value, min, max) {
	return Math.min(Math.max(value, min), max);
}

export function initProcessScroll({
	sectionSelector,
	pinSelector,
	pinStickySelector,
	stageStickySelector,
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
		const pinEl = (pinSelector && section.closest(pinSelector)) || section;
		const pinStickyEl = pinStickySelector ? pinEl.querySelector(pinStickySelector) : null;
		const stageStickyEl = stageStickySelector ? section.querySelector(stageStickySelector) : null;
		const innerEl = innerSelector ? section.querySelector(innerSelector) : null;
		const items = Array.from(section.querySelectorAll(itemSelector));
		if (!pinStickyEl || !items.length) return;

		const thresholds = items.map((item, index) => {
			const parsed = Number.parseFloat(item.dataset.threshold || '');
			return Number.isFinite(parsed) ? parsed : (index + 1) / items.length;
		});

		const updateOverflow = () => {
			if (!innerEl || !overflowVar) return;
			const visibleHeight = stageStickyEl ? stageStickyEl.clientHeight : window.innerHeight;
			const overflow = Math.max(0, innerEl.offsetHeight - visibleHeight);
			section.style.setProperty(overflowVar, `${overflow}px`);
		};

		const render = (progress) => {
			section.style.setProperty(progressVar, progress.toFixed(4));
			items.forEach((item, index) => {
				const isActive = progress >= thresholds[index] || progress >= 0.995;
				item.classList.toggle(activeClass, isActive);
			});
		};

		const scrollToPinnedTarget = (target, behavior = 'smooth') => {
			const stickyTop = Number.parseFloat(getComputedStyle(pinStickyEl).top) || 0;
			const pinTop = pinEl.getBoundingClientRect().top + window.scrollY;
			const scrollable = Math.max(0, pinEl.offsetHeight - pinStickyEl.offsetHeight);
			const targetOffset = target.getBoundingClientRect().top - pinStickyEl.getBoundingClientRect().top;
			window.scrollTo({
				top: pinTop + scrollable + targetOffset - stickyTop,
				behavior,
			});
		};

		const findNestedAnchorTarget = (hash) => {
			if (!hash || hash.length < 2) return null;
			const id = decodeURIComponent(hash.slice(1));
			const target = document.getElementById(id);
			if (!target) return null;
			if (!pinStickyEl.contains(target) || section.contains(target)) return null;
			return target;
		};

		document.addEventListener('click', (event) => {
			const link = event.target.closest('a[href*="#"]');
			if (!link) return;
			let url;
			try {
				url = new URL(link.href, window.location.href);
			} catch {
				return;
			}
			if (url.origin !== window.location.origin || url.pathname !== window.location.pathname) return;
			const target = findNestedAnchorTarget(url.hash);
			if (!target) return;
			event.preventDefault();
			history.pushState(null, '', url.hash);
			scrollToPinnedTarget(target, 'smooth');
		});

		if (reducedMotion) {
			render(1);
			return;
		}

		let current = 0;
		let target = 0;
		let rafId = 0;

		const computeTarget = () => {
			const stickyTop = Number.parseFloat(getComputedStyle(pinStickyEl).top) || 0;
			const rect = pinEl.getBoundingClientRect();
			const scrollable = pinEl.offsetHeight - pinStickyEl.offsetHeight;
			if (scrollable <= 0) return 1;
			return clamp((stickyTop - rect.top) / (scrollable * 0.92), 0, 1);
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
		window.addEventListener(
			'load',
			() => {
				onResize();
				const hashTarget = findNestedAnchorTarget(window.location.hash);
				if (hashTarget) {
					scrollToPinnedTarget(hashTarget, 'auto');
				}
			},
			{ once: true }
		);
	});
}
