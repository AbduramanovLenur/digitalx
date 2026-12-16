import { initLangSwitcher } from './modules/lang-switcher.js';
import { initMobileMenu } from './modules/mobile-menu.js';
import { initScrollTop } from './modules/scroll-top.js';
import { initAccordion } from './modules/accordion.js';
import { initFileDropzone } from './modules/file-dropzone.js';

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

	initAccordion({
		rootSelector: '[data-accordion]',
		itemSelector: '[data-accordion-item]',
		triggerSelector: '[data-accordion-trigger]',
		panelSelector: '.services__panel',
		openClass: 'is-open',
		singleOpen: true,
	});

	initFileDropzone({
		dropzoneSelector: '[data-contact-dropzone]',
		fileInputSelector: '[data-contact-file-input]',
		fileTitleSelector: '[data-contact-file-title]',
		fileHintSelector: '[data-contact-file-hint]',
		fileRemoveSelector: '[data-contact-file-remove]',
		dragOverClass: 'is-dragover',
		hasFileClass: 'has-file',
	});
});
