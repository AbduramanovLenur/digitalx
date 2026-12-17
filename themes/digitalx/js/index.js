import './lib/swiper.js';
import { initLangSwitcher } from './modules/lang-switcher.js';
import { initMobileMenu } from './modules/mobile-menu.js';
import { initScrollTop } from './modules/scroll-top.js';
import { initAccordion } from './modules/accordion.js';
import { initSectionSlider } from './modules/section-slider.js';
import { initFileDropzone } from './modules/file-dropzone.js';
import { initContactSubmit } from './modules/contact-submit.js';
import { initProcessScroll } from './modules/process-scroll.js';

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

	initSectionSlider({
		sectionSelector: '[data-section-slider]',
		containerSelector: '[data-slider-container]',
		prevSelector: '[data-slider-prev]',
		nextSelector: '[data-slider-next]',
		counterSelector: '[data-slider-counter]',
		spaceBetween: 24,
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

	initContactSubmit({
		formSelector: '[data-contact-form]',
		submitSelector: '[data-contact-submit]',
		statusSelector: '[data-contact-status]',
		requiredGroupSelector: '[data-contact-required-group]',
		fileRemoveSelector: '[data-contact-file-remove]',
		loadingClass: 'is-loading',
		successClass: 'is-success',
		errorClass: 'is-error',
	});

	initProcessScroll({
		sectionSelector: '[data-process]',
		stickySelector: '.process__sticky',
		itemSelector: '[data-process-item]',
		activeClass: 'is-active',
		progressVar: '--process-progress',
	});
});
