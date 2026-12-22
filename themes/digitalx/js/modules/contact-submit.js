export function initContactSubmit({
	formSelector,
	submitSelector,
	statusSelector,
	requiredGroupSelector,
	fileRemoveSelector,
	loadingClass,
	successClass,
	errorClass,
}) {
	const forms = document.querySelectorAll(formSelector);
	if (!forms.length) return;

	forms.forEach((form) => {
		const submitBtn = form.querySelector(submitSelector);
		const statusEl = form.querySelector(statusSelector);
		const requiredGroups = requiredGroupSelector
			? Array.from(form.querySelectorAll(requiredGroupSelector))
			: [];

		const syncRequiredGroups = () => {
			requiredGroups.forEach((group) => {
				const inputs = Array.from(group.querySelectorAll('input[type="checkbox"]'));
				if (!inputs.length) return;

				const hasChecked = inputs.some((input) => input.checked);
				inputs.forEach((input, index) => {
					input.required = !hasChecked && index === 0;
				});
			});
		};

		requiredGroups.forEach((group) => {
			const inputs = group.querySelectorAll('input[type="checkbox"]');
			inputs.forEach((input) => input.addEventListener('change', syncRequiredGroups));
		});
		syncRequiredGroups();

		const setStatus = (message, type) => {
			if (!statusEl) return;
			statusEl.textContent = message || '';
			statusEl.classList.remove(successClass, errorClass);
			if (type === 'success') statusEl.classList.add(successClass);
			if (type === 'error') statusEl.classList.add(errorClass);
		};

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			syncRequiredGroups();

			if (!form.reportValidity()) return;

			setStatus('', '');
			if (submitBtn) {
				submitBtn.disabled = true;
				submitBtn.classList.add(loadingClass);
			}

			try {
				const endpoint = form.getAttribute('action');
				const response = await fetch(endpoint, {
					method: 'POST',
					body: new FormData(form),
					credentials: 'same-origin',
				});

				const payload = await response.json().catch(() => null);
				const message = payload?.data?.message || '';

				if (response.ok && payload?.success) {
					setStatus(message, 'success');
					form.reset();

					const removeBtn = fileRemoveSelector
						? form.querySelector(fileRemoveSelector)
						: null;
					if (removeBtn) removeBtn.click();

					syncRequiredGroups();
				} else {
					setStatus(message || 'Error', 'error');
				}
			} catch {
				setStatus('Network error', 'error');
			} finally {
				if (submitBtn) {
					submitBtn.disabled = false;
					submitBtn.classList.remove(loadingClass);
				}
			}
		});
	});
}
