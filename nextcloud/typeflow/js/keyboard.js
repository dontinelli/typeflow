(function () {
	'use strict';

	function translated(value, language) {
		return value[language] || value.en;
	}

	function render(container, layout, language) {
		container.replaceChildren();
		const keysByCode = new Map(layout.keys.map((key) => [key.code, key]));
		for (const row of layout.rows) {
			const rowElement = document.createElement('div');
			rowElement.className = 'typeflow-key-row';
			for (const code of row) {
				const key = keysByCode.get(code);
				const keyElement = document.createElement('span');
				keyElement.className = 'typeflow-key';
				keyElement.dataset.code = code;
				if (key.finger) {
					keyElement.dataset.finger = key.finger.replace(/^(left|right)-/, '');
				}
				keyElement.style.flexGrow = String(key.width || 1);
				keyElement.setAttribute(
					'aria-label',
					key.label ? translated(key.label, language) : `${key.base} / ${key.shift}`,
				);

				if (key.base !== undefined && code !== 'Space') {
					const shiftLabel = document.createElement('span');
					shiftLabel.className = 'typeflow-key-shift';
					shiftLabel.textContent = key.shift;
					const baseLabel = document.createElement('span');
					baseLabel.className = 'typeflow-key-base';
					baseLabel.textContent = key.base;
					keyElement.append(shiftLabel, baseLabel);
				} else {
					keyElement.classList.add('typeflow-key-special');
					keyElement.textContent = translated(key.label, language);
				}
				rowElement.appendChild(keyElement);
			}
			container.appendChild(rowElement);
		}
	}

	function highlight(container, codes) {
		container.querySelectorAll('.typeflow-key').forEach((key) => {
			key.classList.toggle('is-current', codes.includes(key.dataset.code));
		});
	}

	window.TypeFlowKeyboard = { render, highlight };
})();
