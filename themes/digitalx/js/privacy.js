import { initLangSwitcher } from './modules/lang-switcher.js';
import { initMobileMenu } from './modules/mobile-menu.js';
import { initScrollTop } from './modules/scroll-top.js';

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
});
