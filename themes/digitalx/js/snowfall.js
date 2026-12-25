import { initSnowfall } from './modules/snowfall.js';

document.addEventListener('DOMContentLoaded', () => {
	initSnowfall({
		canvasSelector: '[data-snowfall]',
	});
});
