import './lib/swiper.js';
import { initLangSwitcher } from './modules/lang-switcher.js';
import { initMobileMenu } from './modules/mobile-menu.js';
import { initScrollTop } from './modules/scroll-top.js';
import { initAccordion } from './modules/accordion.js';
import { initSectionSlider } from './modules/section-slider.js';
import { initFileDropzone } from './modules/file-dropzone.js';
import { initContactSubmit } from './modules/contact-submit.js';
import { initProcessScroll } from './modules/process-scroll.js';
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
		pinSelector: '[data-process-pin]',
		pinStickySelector: '.process-pin__sticky',
		stageStickySelector: '.process__sticky',
		innerSelector: '.process__inner',
		itemSelector: '[data-process-item]',
		activeClass: 'is-active',
		progressVar: '--process-progress',
		overflowVar: '--process-overflow',
	});

	initScrollReveal({
		groups: [
			{ selector: '.highlights__card', stagger: 130 },
			{ selector: '.about .section-head' },
			{ selector: '.about__card', stagger: 160 },
			{ selector: '.services .section-head' },
			{ selector: '.services__item', stagger: 130 },
			{ selector: '.products .section-head' },
			{ selector: '.products__slider' },
			{ selector: '.manifesto__overline, .manifesto__title, .manifesto__caption', stagger: 150 },
			{ selector: '.process__head' },
			{ selector: '.blog .section-head' },
			{ selector: '.blog__slider' },
			{ selector: '.contact__card' },
		],
		revealClass: 'is-reveal',
		visibleClass: 'is-visible',
		doneClass: 'is-reveal-done',
		delayVar: '--reveal-delay',
	});
});
