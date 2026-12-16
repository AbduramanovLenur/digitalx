function formatFileSize(bytes) {
	if (bytes < 1024) return `${bytes} B`;
	if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
	return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function initFileDropzone({
	dropzoneSelector,
	fileInputSelector,
	fileTitleSelector,
	fileHintSelector,
	fileRemoveSelector,
	dragOverClass,
	hasFileClass,
}) {
	const dropzones = document.querySelectorAll(dropzoneSelector);
	if (!dropzones.length) return;

	dropzones.forEach((dropzone) => {
		const fileInput = dropzone.querySelector(fileInputSelector);
		if (!fileInput) return;

		const titleEl = dropzone.querySelector(fileTitleSelector);
		const hintEl = dropzone.querySelector(fileHintSelector);
		const removeBtn = fileRemoveSelector
			? dropzone.querySelector(fileRemoveSelector)
			: null;
		const defaultTitleHtml = titleEl ? titleEl.innerHTML : '';
		const defaultHint = hintEl ? hintEl.textContent : '';

		const updateFileView = (file) => {
			if (file) {
				dropzone.classList.add(hasFileClass);
				if (titleEl) titleEl.textContent = file.name;
				if (hintEl) hintEl.textContent = formatFileSize(file.size);
			} else {
				dropzone.classList.remove(hasFileClass);
				if (titleEl) titleEl.innerHTML = defaultTitleHtml;
				if (hintEl) hintEl.textContent = defaultHint;
			}
		};

		fileInput.addEventListener('change', () => {
			updateFileView(fileInput.files[0] || null);
		});

		if (removeBtn) {
			removeBtn.addEventListener('click', (event) => {
				event.preventDefault();
				event.stopPropagation();
				fileInput.value = '';
				updateFileView(null);
			});
		}

		dropzone.addEventListener('dragover', (event) => {
			event.preventDefault();
			dropzone.classList.add(dragOverClass);
		});

		dropzone.addEventListener('dragleave', () => {
			dropzone.classList.remove(dragOverClass);
		});

		dropzone.addEventListener('drop', (event) => {
			event.preventDefault();
			dropzone.classList.remove(dragOverClass);
			const file = event.dataTransfer?.files?.[0];
			if (!file) return;

			const dt = new DataTransfer();
			dt.items.add(file);
			fileInput.files = dt.files;
			updateFileView(file);
		});
	});
}
