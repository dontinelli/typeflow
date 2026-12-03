(function () {
	'use strict';

	const form = document.getElementById('typeflow-layout-settings');
	const select = document.getElementById('typeflow-layout-setting');
	const status = document.getElementById('typeflow-settings-status');
	const settings = document.getElementById('typeflow-personal-settings');
	const preview = document.getElementById('typeflow-layout-preview');
	const previewTitle = document.getElementById('typeflow-layout-preview-title');
	const keyboard = document.getElementById('typeflow-settings-keyboard');
	const testInput = document.getElementById('typeflow-layout-test');
	const emptyMessage = document.getElementById('typeflow-layout-empty');
	if (!form || !select || !status || !settings || !preview || !previewTitle
		|| !keyboard || !testInput || !emptyMessage) {
		return;
	}

	const layouts = JSON.parse(settings.dataset.layouts);
	const language = settings.dataset.language === 'de' ? 'de' : 'en';
	let selectedLayout = null;

	function renderSelectedLayout() {
		selectedLayout = layouts.find((layout) => layout.id === select.value) || null;
		preview.hidden = selectedLayout === null;
		emptyMessage.hidden = selectedLayout !== null;
		testInput.disabled = selectedLayout === null;
		testInput.value = '';
		TypeFlowKeyboard.highlight(keyboard, []);
		if (!selectedLayout) {
			return;
		}

		previewTitle.textContent = selectedLayout.label[language] || selectedLayout.label.en;
		TypeFlowKeyboard.render(keyboard, selectedLayout, language);
	}

	select.addEventListener('change', renderSelectedLayout);
	testInput.addEventListener('keydown', (event) => {
		if (!selectedLayout) {
			return;
		}
		const highlightedCodes = [event.code];
		if (event.shiftKey) {
			const key = selectedLayout.keys.find((candidate) => candidate.code === event.code);
			if (key?.finger?.startsWith('left-')) {
				highlightedCodes.push('ShiftRight');
			} else if (key?.finger?.startsWith('right-')) {
				highlightedCodes.push('ShiftLeft');
			}
		}
		TypeFlowKeyboard.highlight(keyboard, highlightedCodes);
	});

	renderSelectedLayout();

	form.addEventListener('submit', async (event) => {
		event.preventDefault();
		status.textContent = '';
		const button = form.querySelector('button[type="submit"]');
		button.disabled = true;

		try {
			const response = await fetch(OC.generateUrl('/apps/typeflow/api/settings/layout'), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
					requesttoken: OC.requestToken,
				},
				body: new URLSearchParams({ layoutId: select.value }),
			});
			if (!response.ok) {
				throw new Error(`HTTP ${response.status}`);
			}
			const body = await response.json();
			if (body.ok !== true) {
				throw new Error('Unexpected response from the server.');
			}
			status.textContent = form.dataset.savedMessage;
		} catch (error) {
			console.error('Unable to save the TypeFlow keyboard layout.', error);
			status.textContent = `${form.dataset.errorMessage} (${error.message})`;
		} finally {
			button.disabled = false;
		}
	});
})();
