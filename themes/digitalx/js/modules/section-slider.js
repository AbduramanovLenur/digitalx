import Swiper from '../lib/swiper.js';

function formatNumber(num) {
	return String(num).padStart(2, '0');
}

export function initSectionSlider({
	sectionSelector,
	containerSelector,
	prevSelector,
	nextSelector,
	counterSelector,
	spaceBetween = 24,
} = {}) {
	const sections = document.querySelectorAll(sectionSelector);
	if (!sections.length) return;

	sections.forEach((section) => {
		const container = section.querySelector(containerSelector);
		if (!container) return;

		const prevEl = section.querySelector(prevSelector);
		const nextEl = section.querySelector(nextSelector);
		const counterEl = section.querySelector(counterSelector);

		const updateCounter = (swiper) => {
			if (!counterEl) return;
			const total = swiper.slides.length;
			if (!total) return;
			const current = Math.min(swiper.realIndex + 1, total);
			counterEl.textContent = `${formatNumber(current)} / ${formatNumber(total)}`;
		};

		new Swiper(container, {
			slidesPerView: 'auto',
			spaceBetween,
			speed: 550,
			freeMode: true,
			grabCursor: true,
			watchOverflow: true,
			navigation: {
				prevEl,
				nextEl,
			},
			breakpoints: {
				0: {
					spaceBetween: 16,
				},
				769: {
					spaceBetween,
				},
			},
			on: {
				init(swiper) {
					updateCounter(swiper);
				},
				slideChange(swiper) {
					updateCounter(swiper);
				},
			},
		});
	});
}
