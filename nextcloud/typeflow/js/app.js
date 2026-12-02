(function () {
	'use strict';

	const app = document.getElementById('typeflow-app');
	if (!app) {
		return;
	}

	const packages = JSON.parse(app.dataset.packages);
	const layoutSelect = document.getElementById('typeflow-layout');
	const lessonTitle = document.getElementById('typeflow-lesson-title');
	const progress = document.getElementById('typeflow-progress');
	const exerciseElement = document.getElementById('typeflow-exercise');
	const status = document.getElementById('typeflow-status');
	const keyboard = document.getElementById('typeflow-keyboard');
	const restartButton = document.getElementById('typeflow-restart');
	const language = app.dataset.language === 'de' ? 'de' : 'en';

	let selectedPackage = null;
	let exercises = [];
	let lessonIndex = 0;
	let exerciseIndex = 0;
	let characterIndex = 0;

	function translated(value) {
		return value[language] || value.en;
	}

	function currentLesson() {
		return selectedPackage.learningPath.lessons[lessonIndex];
	}

	function currentExercise() {
		return exercises[exerciseIndex] || '';
	}

	function renderKeyboard() {
		keyboard.replaceChildren();
		if (!selectedPackage) {
			return;
		}

		const keysByCode = new Map(
			selectedPackage.layout.keys.map((key) => [key.code, key]),
		);
		for (const row of selectedPackage.layout.rows) {
			const rowElement = document.createElement('div');
			rowElement.className = 'typeflow-key-row';
			for (const code of row) {
				const key = keysByCode.get(code);
				const keyElement = document.createElement('span');
				keyElement.className = 'typeflow-key';
				keyElement.dataset.code = code;
				keyElement.textContent = key.base;
				rowElement.appendChild(keyElement);
			}
			keyboard.appendChild(rowElement);
		}
	}

	function renderExercise() {
		const exercise = currentExercise();
		exerciseElement.replaceChildren();
		if (!exercise) {
			return;
		}

		for (const [index, character] of Array.from(exercise).entries()) {
			const characterElement = document.createElement('span');
			characterElement.className = 'typeflow-character';
			characterElement.textContent = character;
			if (index < characterIndex) {
				characterElement.classList.add('is-complete');
			} else if (index === characterIndex) {
				characterElement.classList.add('is-current');
			}
			exerciseElement.appendChild(characterElement);
		}

		progress.textContent = app.dataset.messageProgress
			.replace('%1$s', String(lessonIndex + 1))
			.replace('%2$s', String(selectedPackage.learningPath.lessons.length))
			.replace('%3$s', String(exerciseIndex + 1))
			.replace('%4$s', String(exercises.length));

		const expectedCharacter = Array.from(exercise)[characterIndex];
		const expectedKey = selectedPackage.layout.keys.find(
			(key) => key.base === expectedCharacter || key.shift === expectedCharacter,
		);
		for (const keyElement of keyboard.querySelectorAll('.typeflow-key')) {
			keyElement.classList.toggle(
				'is-current',
				expectedKey !== undefined && keyElement.dataset.code === expectedKey.code,
			);
		}
		lessonTitle.textContent = translated(currentLesson().title);
	}

	function finishLesson() {
		exerciseElement.textContent = '';
		progress.textContent = '';
		status.textContent = app.dataset.messageComplete;
		keyboard.querySelectorAll('.typeflow-key').forEach((key) => {
			key.classList.remove('is-current');
		});
		restartButton.hidden = false;
	}

	function startLesson() {
		if (!selectedPackage) {
			return;
		}
		lessonIndex = 0;
		exercises = currentLesson().exercises;
		exerciseIndex = 0;
		characterIndex = 0;
		restartButton.hidden = true;
		status.textContent = app.dataset.messageReady;
		renderExercise();
	}

	layoutSelect.addEventListener('change', () => {
		selectedPackage =
			packages.find((item) => item.layout.id === layoutSelect.value) || null;
		exerciseElement.replaceChildren();
		progress.textContent = '';
		keyboard.replaceChildren();
		lessonTitle.textContent = '';
		restartButton.hidden = true;

		if (!selectedPackage) {
			status.textContent = app.dataset.messageChoose;
			return;
		}

		status.textContent = app.dataset.messageReady;
		renderKeyboard();
		startLesson();
		app.focus();
	});

	restartButton.addEventListener('click', () => {
		startLesson();
		app.focus();
	});

	document.addEventListener('keydown', (event) => {
		if (!selectedPackage || restartButton.hidden === false || event.repeat) {
			return;
		}
		if (event.target instanceof HTMLElement && event.target.matches('input, select, textarea, button')) {
			return;
		}

		const exercise = currentExercise();
		const expectedCharacter = Array.from(exercise)[characterIndex];
		const expectedKey = selectedPackage.layout.keys.find(
			(key) => key.base === expectedCharacter || key.shift === expectedCharacter,
		);
		if (!expectedKey) {
			return;
		}

		event.preventDefault();
		if (!TypeFlowKeyMatching.matches(event, expectedCharacter, expectedKey.code)) {
			status.textContent = app.dataset.messageWrong;
			return;
		}

		status.textContent = app.dataset.messageCorrect;
		characterIndex += 1;
		if (characterIndex >= Array.from(exercise).length) {
			exerciseIndex += 1;
			characterIndex = 0;
			if (exerciseIndex >= exercises.length) {
				lessonIndex += 1;
				if (lessonIndex >= selectedPackage.learningPath.lessons.length) {
					finishLesson();
					return;
				}
				exercises = currentLesson().exercises;
				exerciseIndex = 0;
			}
		}
		renderExercise();
	});
})();
