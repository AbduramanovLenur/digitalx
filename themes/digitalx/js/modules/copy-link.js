export function initCopyLink({
	triggerSelector,
	feedbackSelector,
	visibleClass,
	duration = 2000,
} = {}) {
	const triggers = document.querySelectorAll(triggerSelector);
	if (!triggers.length) return;

	triggers.forEach((trigger) => {
		let timeoutId = null;

		trigger.addEventListener('click', async () => {
			const url = trigger.getAttribute('data-copy-link') || window.location.href;
			const label = trigger.getAttribute('data-copy-label') || '';
			const container = trigger.closest('.blog-single__share') || trigger.parentElement;
			const feedbackEl = container ? container.querySelector(feedbackSelector) : null;

			try {
				await navigator.clipboard.writeText(url);
			} catch {
				const textarea = document.createElement('textarea');
				textarea.value = url;
				textarea.setAttribute('readonly', '');
				textarea.style.position = 'absolute';
				textarea.style.left = '-9999px';
				document.body.appendChild(textarea);
				textarea.select();
				document.execCommand('copy');
				document.body.removeChild(textarea);
			}

			if (feedbackEl && label) {
				feedbackEl.textContent = label;
				feedbackEl.classList.add(visibleClass);
				clearTimeout(timeoutId);
				timeoutId = setTimeout(() => {
					feedbackEl.classList.remove(visibleClass);
				}, duration);
			}
		});
	});
}
