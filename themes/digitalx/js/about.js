import { initLangSwitcher } from './modules/lang-switcher.js';
import { initMobileMenu } from './modules/mobile-menu.js';
import { initScrollTop } from './modules/scroll-top.js';
import { initScrollReveal } from './modules/scroll-reveal.js';

document.addEventListener('DOMContentLoaded', () => {
	document.body.classList.add('is-loaded');

	initLangSwitcher({
		switcherSelector: '[data-lang-switcher]',
		toggleSelector: '[data-lang-toggle]',
		activeClass: 'is-open',
	});

	initMobileMenu({
		modalSelector: '[data-mobile-menu]',
		triggerSelector: '[data-mobile-menu-open]',
		headerSelector: '[data-header]',
		modalOpenClass: 'is-open',
		triggerActiveClass: 'is-active',
		headerOpenClass: 'is-menu-open',
	});

	initScrollTop({
		triggerSelector: '[data-scroll-top]',
	});

	initScrollReveal({
		groups: [
			{ selector: '.about-hero__intro-left, .about-hero__intro-text', stagger: 150 },
			{ selector: '.about-approach__overline, .about-approach__title', stagger: 150 },
			{ selector: '.about-approach__card', stagger: 140 },
			{ selector: '.cta-banner__card' },
		],
		revealClass: 'is-reveal',
		visibleClass: 'is-visible',
		doneClass: 'is-reveal-done',
		delayVar: '--reveal-delay',
	});
});
