(function () {
	'use strict';

	const app = document.getElementById('typeflow-app');
	if (!app) {
		return;
	}

	const layout = JSON.parse(app.dataset.layout);
	const learningPath = JSON.parse(app.dataset.learningPath);
	if (!layout || !learningPath || !window.TypeFlowLearningPath) {
		return;
	}

	const lessonProgress = JSON.parse(app.dataset.progress);
	const overview = document.getElementById('typeflow-overview');
	const setupScreen = document.getElementById('typeflow-setup');
	const practiceScreen = document.getElementById('typeflow-practice');
	const practiceContent = document.getElementById('typeflow-practice-content');
	const countdownOverlay = document.getElementById('typeflow-countdown-overlay');
	const countdownContent = document.getElementById('typeflow-countdown-content');
	const countdown = document.getElementById('typeflow-countdown');
	const resultContent = document.getElementById('typeflow-result-content');
	const resultScore = document.getElementById('typeflow-result-score');
	const resultStatus = document.getElementById('typeflow-result-status');
	const resultTitle = document.getElementById('typeflow-result-title');
	const setupStatus = document.getElementById('typeflow-setup-status');
	const checkCriteria = document.getElementById('typeflow-check-criteria');
	const lessonTitle = document.getElementById('typeflow-lesson-title');
	const lessonIntro = document.getElementById('typeflow-lesson-intro');
	const progress = document.getElementById('typeflow-progress');
	const exerciseType = document.getElementById('typeflow-exercise-type');
	const exerciseElement = document.getElementById('typeflow-exercise');
	const status = document.getElementById('typeflow-status');
	const score = document.getElementById('typeflow-score');
	const keyboard = document.getElementById('typeflow-keyboard');
	const tempoControl = document.getElementById('typeflow-tempo');
	const tempoValue = document.getElementById('typeflow-tempo-value');
	const soundControl = document.getElementById('typeflow-sound');
	const confirmButton = document.getElementById('typeflow-confirm-start');
	const setupBackButton = document.getElementById('typeflow-setup-back');
	const backButton = document.getElementById('typeflow-back-overview');
	const actionButton = document.getElementById('typeflow-finish-action');
	const beatIndicator = document.getElementById('typeflow-beat');
	const language = app.dataset.language === 'de' ? 'de' : 'en';
	const timingTolerance = 0.2;

	let selectedLesson = null;
	let practiceLines = [];
	let lineIndex = 0;
	let characterIndex = 0;
	let typedCharacters = [];
	let sessionResults = [];
	let lessonKeyCount = 0;
	let lessonStartedAt = 0;
	let nextBeatAt = 0;
	let beatTimer = null;
	let countdownTimer = null;
	let isRunning = false;
	let bpm = 60;
	let audioContext = null;
	let audioUnavailable = false;
	let pendingProgress = null;

	function translated(value) {
		return value[language] || value.en;
	}

	function currentExercise() {
		return practiceLines[lineIndex]?.text || '';
	}

	function keyForCharacter(character) {
		return layout.keys.find(
			(key) => key.base === character || key.shift === character,
		);
	}

	function renderKeyboard() {
		TypeFlowKeyboard.render(keyboard, layout, language);
	}

	function renderKeyboardTarget(character) {
		if (!character) {
			TypeFlowKeyboard.highlight(keyboard, []);
			return;
		}
		const expectedKey = keyForCharacter(character);
		if (!expectedKey) {
			TypeFlowKeyboard.highlight(keyboard, []);
			return;
		}

		const highlightedCodes = [expectedKey.code];
		if (character === expectedKey.shift && character !== expectedKey.base) {
			const shiftCode = expectedKey.finger.startsWith('left-') ? 'ShiftRight' : 'ShiftLeft';
			highlightedCodes.push(shiftCode);
		}
		TypeFlowKeyboard.highlight(keyboard, highlightedCodes);
	}

	function renderResults() {
		if (sessionResults.length === 0) {
			score.textContent = '';
			return null;
		}

		const result = TypeFlowKeyMatching.calculateScores(sessionResults);
		score.textContent = `${app.dataset.labelAccuracy}: ${result.accuracy}% · ${app.dataset.labelOnBeat}: ${result.onBeat}%`;
		return result;
	}

	function renderExercise() {
		const exercise = currentExercise();
		const expectedCharacters = Array.from(exercise);
		const currentLine = practiceLines[lineIndex];
		exerciseElement.replaceChildren();
		if (!exercise || !selectedLesson) {
			return;
		}

		expectedCharacters.forEach((expectedCharacter, index) => {
			const typed = typedCharacters[index];
			const characterElement = document.createElement('span');
			characterElement.className = 'typeflow-character';
			const displayCharacter = typed ? typed.character : expectedCharacter;
			characterElement.textContent = displayCharacter === ' ' ? '\u00a0' : displayCharacter;

			if (typed) {
				characterElement.classList.add(typed.correct ? 'is-correct' : 'is-incorrect');
			} else if (index === characterIndex) {
				characterElement.classList.add('is-current');
			}
			exerciseElement.appendChild(characterElement);
		});

		const lessonIndex = learningPath.lessons.indexOf(selectedLesson);
		progress.textContent = app.dataset.messageProgress
			.replace('%1$s', String(lessonIndex + 1))
			.replace('%2$s', String(learningPath.lessons.length))
			.replace('%3$s', String(lineIndex + 1))
			.replace('%4$s', String(practiceLines.length));
		lessonTitle.textContent = translated(selectedLesson.title);
		const exerciseTypeLabels = {
			new: app.dataset.labelExerciseNew,
			sequence: app.dataset.labelExerciseSequence,
			mix: app.dataset.labelExerciseMix,
			words: app.dataset.labelExerciseWords,
			sentences: app.dataset.labelExerciseSentences,
			test: app.dataset.labelExerciseTest,
		};
		exerciseType.textContent = exerciseTypeLabels[currentLine?.type] || '';
		exerciseType.hidden = !exerciseType.textContent;
		lessonIntro.textContent = selectedLesson.intro ? translated(selectedLesson.intro) : '';
		lessonIntro.hidden = !selectedLesson.intro;

		renderKeyboardTarget(expectedCharacters[characterIndex] || null);
	}

	function stopMetronome() {
		isRunning = false;
		if (beatTimer !== null) {
			window.clearTimeout(beatTimer);
			beatTimer = null;
		}
		beatIndicator.classList.remove('is-beat');
	}

	function stopCountdown() {
		if (countdownTimer !== null) {
			window.clearInterval(countdownTimer);
			countdownTimer = null;
		}
		countdownOverlay.hidden = true;
	}

	function playTick() {
		if (!soundControl.checked || !audioContext || audioContext.state !== 'running') {
			return;
		}

		const oscillator = audioContext.createOscillator();
		const gain = audioContext.createGain();
		const now = audioContext.currentTime;
		oscillator.frequency.value = 880;
		gain.gain.setValueAtTime(0.0001, now);
		gain.gain.exponentialRampToValueAtTime(0.06, now + 0.005);
		gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.08);
		oscillator.connect(gain);
		gain.connect(audioContext.destination);
		oscillator.start(now);
		oscillator.stop(now + 0.09);
	}

	function scheduleBeat() {
		if (!isRunning) {
			return;
		}

		beatTimer = window.setTimeout(() => {
			beatIndicator.classList.remove('is-beat');
			void beatIndicator.offsetWidth;
			beatIndicator.classList.add('is-beat');
			playTick();

			const interval = 60000 / bpm;
			nextBeatAt += interval;
			while (nextBeatAt <= performance.now()) {
				nextBeatAt += interval;
			}
			scheduleBeat();
		}, Math.max(0, nextBeatAt - performance.now()));
	}

	function pulseAtCurrentTempo() {
		const now = performance.now();
		const interval = 60000 / bpm;
		lessonStartedAt = now - lessonKeyCount * interval;
		nextBeatAt = now + interval;
		if (beatTimer !== null) {
			window.clearTimeout(beatTimer);
		}
		scheduleBeat();
	}

	async function enableAudio() {
		const AudioContextConstructor = window.AudioContext || window.webkitAudioContext;
		if (!AudioContextConstructor) {
			throw new Error('Web Audio is not available.');
		}
		if (!audioContext) {
			audioContext = new AudioContextConstructor();
		}
		if (audioContext.state !== 'running') {
			await audioContext.resume();
		}
		audioUnavailable = false;
		setupStatus.textContent = '';
	}

	function handleAudioError(error) {
		console.error('Unable to start the metronome sound.', error);
		soundControl.checked = false;
		audioUnavailable = true;
		setupStatus.textContent = app.dataset.messageAudioUnavailable;
		status.textContent = app.dataset.messageAudioUnavailable;
	}

	function updateLessonCard(lessonId, result) {
		const card = Array.from(document.querySelectorAll('.typeflow-lesson-card'))
			.find((item) => item.dataset.lessonId === lessonId);
		if (!card) {
			return;
		}
		const lesson = learningPath.lessons.find((item) => item.id === lessonId);
		card.querySelector('.typeflow-lesson-state').textContent = lesson?.kind === 'check'
			? (result.passed ? app.dataset.labelCheckPassed : app.dataset.labelCheckFailed)
			: app.dataset.labelCompleted;
		card.querySelector('.typeflow-lesson-score').textContent =
			`${app.dataset.labelAccuracy}: ${result.accuracy}% · ${app.dataset.labelOnBeat}: ${result.onBeat}%`;
	}

	function updateLessonLocks() {
		document.querySelectorAll('.typeflow-lesson-card').forEach((card) => {
			const lesson = learningPath.lessons.find((item) => item.id === card.dataset.lessonId);
			const button = card.querySelector('.typeflow-start-lesson');
			if (!lesson || !button) {
				return;
			}
			const locked = !TypeFlowLearningPath.isPhaseUnlocked(
				learningPath,
				lessonProgress,
				lesson.phase,
			);
			button.disabled = locked;
			card.classList.toggle('is-locked', locked);
			if (locked) {
				card.querySelector('.typeflow-lesson-state').textContent = app.dataset.labelLocked;
			} else if (!lessonProgress[lesson.id]?.completed) {
				card.querySelector('.typeflow-lesson-state').textContent = app.dataset.labelNotStarted;
			} else if (lesson.kind === 'check') {
				card.querySelector('.typeflow-lesson-state').textContent =
					lessonProgress[lesson.id].passed ? app.dataset.labelCheckPassed : app.dataset.labelCheckFailed;
			} else {
				card.querySelector('.typeflow-lesson-state').textContent = app.dataset.labelCompleted;
			}
		});
	}

	async function saveLessonProgress() {
		if (!pendingProgress) {
			return;
		}
		actionButton.disabled = true;
		resultStatus.textContent = app.dataset.messageSaving;
		try {
			const response = await fetch(OC.generateUrl('/apps/typeflow/api/progress'), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					requesttoken: OC.requestToken,
				},
				body: JSON.stringify(pendingProgress),
			});
			if (!response.ok) {
				throw new Error(`Request failed (${response.status}).`);
			}

			const responseData = await response.json();
			const saved = pendingProgress;
			pendingProgress = null;
			const passed = typeof responseData.passed === 'boolean' ? responseData.passed : null;
			lessonProgress[saved.lessonId] = {
				completed: true,
				accuracy: saved.accuracy,
				onBeat: saved.onBeat,
				passed,
			};
			updateLessonCard(saved.lessonId, { ...saved, passed });
			updateLessonLocks();
			if (selectedLesson?.kind === 'check') {
				resultTitle.textContent = passed ? app.dataset.labelCheckPassed : app.dataset.labelCheckFailed;
				resultStatus.textContent = passed
					? app.dataset.messageCheckPassed
					: app.dataset.messageCheckFailed;
			} else {
				resultStatus.textContent = app.dataset.messageSaved;
			}
			actionButton.textContent = selectedLesson?.kind === 'check' && !passed
				? app.dataset.labelRetryCheck
				: app.dataset.labelBack;
			actionButton.disabled = false;
		} catch (error) {
			console.error('Unable to save TypeFlow lesson progress.', error);
			resultStatus.textContent = app.dataset.messageSaveFailed;
			actionButton.textContent = app.dataset.labelRetry;
			actionButton.disabled = false;
		}
	}

	async function finishLesson() {
		stopMetronome();
		progress.textContent = '';
		status.textContent = app.dataset.messageComplete;
		TypeFlowKeyboard.highlight(keyboard, []);
		const result = renderResults();
		score.textContent = '';
		const correctCount = sessionResults.filter((item) => item.correct).length;
		const onBeatCount = sessionResults.filter((item) => item.onBeat).length;
		const totalCharacters = sessionResults.length;
		const passed = selectedLesson.kind === 'check'
			? TypeFlowLearningPath.passesCheck(selectedLesson, correctCount, onBeatCount, totalCharacters)
			: null;
		resultTitle.textContent = selectedLesson.kind === 'check'
			? (passed ? app.dataset.labelCheckPassed : app.dataset.labelCheckFailed)
			: app.dataset.messageComplete;
		resultScore.textContent = [
			`${app.dataset.labelAccuracy}: ${result.accuracy}%`,
			`${app.dataset.labelOnBeat}: ${result.onBeat}%`,
		].join(' · ');
		resultStatus.textContent = selectedLesson.kind === 'check'
			? (passed ? app.dataset.messageCheckPassed : app.dataset.messageCheckFailed)
			: '';
		pendingProgress = {
			layoutId: layout.id,
			pathId: learningPath.id,
			pathVersion: learningPath.version,
			lessonId: selectedLesson.id,
			accuracy: result.accuracy,
			onBeat: result.onBeat,
			correctCount,
			onBeatCount,
			totalCharacters,
		};
		backButton.hidden = true;
		countdownContent.hidden = true;
		resultContent.hidden = false;
		countdownOverlay.hidden = false;
		actionButton.hidden = false;
		actionButton.disabled = true;
		actionButton.textContent = selectedLesson.kind === 'check' && !passed
			? app.dataset.labelRetryCheck
			: app.dataset.labelBack;
		await saveLessonProgress();
	}

	function chooseLesson(lessonId) {
		stopMetronome();
		stopCountdown();
		selectedLesson = learningPath.lessons.find((lesson) => lesson.id === lessonId) || null;
		if (!selectedLesson) {
			return;
		}
		if (!TypeFlowLearningPath.isPhaseUnlocked(learningPath, lessonProgress, selectedLesson.phase)) {
			return;
		}

		overview.hidden = true;
		setupScreen.hidden = false;
		practiceScreen.hidden = true;
		practiceContent.hidden = true;
		keyboard.hidden = selectedLesson.kind === 'check';
		practiceLines = TypeFlowLearningPath.flattenExercises(selectedLesson);
		lineIndex = 0;
		characterIndex = 0;
		typedCharacters = [];
		sessionResults = [];
		lessonKeyCount = 0;
		pendingProgress = null;
		audioUnavailable = false;
		bpm = selectedLesson.defaultTempoBpm;
		tempoControl.value = String(bpm);
		tempoValue.value = `${bpm} BPM`;
		setupStatus.textContent = '';
		checkCriteria.hidden = selectedLesson.kind !== 'check';
		checkCriteria.textContent = selectedLesson.kind === 'check'
			? app.dataset.messageCheckCriteria
				.replace('%1$s', String(Math.round(selectedLesson.pass.minAccuracy * 100)))
				.replace('%2$s', String(Math.round(selectedLesson.pass.minOnBeat * 100)))
			: '';
		actionButton.hidden = true;
		resultContent.hidden = true;
		countdownContent.hidden = false;
		score.textContent = '';
		setupScreen.focus();
	}

	function startPractice() {
		if (!selectedLesson) {
			return;
		}

		stopCountdown();
		practiceContent.hidden = false;
		sessionResults = [];
		lineIndex = 0;
		characterIndex = 0;
		typedCharacters = [];
		lessonKeyCount = 0;
		const interval = 60000 / bpm;
		lessonStartedAt = performance.now() - interval;
		nextBeatAt = lessonStartedAt + interval;
		isRunning = true;
		backButton.hidden = false;
		status.textContent = audioUnavailable
			? app.dataset.messageAudioUnavailable
			: app.dataset.messageReady;
		renderResults();
		renderKeyboard();
		renderExercise();
		scheduleBeat();
		app.focus();
	}

	async function confirmPractice() {
		const lesson = selectedLesson;
		if (!lesson) {
			return;
		}
		confirmButton.disabled = true;
		setupStatus.textContent = '';
		if (soundControl.checked) {
			try {
				await enableAudio();
			} catch (error) {
				handleAudioError(error);
			}
		}
		if (selectedLesson !== lesson) {
			confirmButton.disabled = false;
			return;
		}

		setupScreen.hidden = true;
		practiceScreen.hidden = false;
		practiceContent.hidden = false;
		sessionResults = [];
		lineIndex = 0;
		characterIndex = 0;
		typedCharacters = [];
		lessonKeyCount = 0;
		renderResults();
		renderKeyboard();
		renderExercise();
		backButton.hidden = false;
		actionButton.hidden = true;
		resultContent.hidden = true;
		countdownContent.hidden = false;
		countdownOverlay.hidden = false;
		let secondsRemaining = 5;
		countdown.textContent = String(secondsRemaining);
		countdown.focus();
		countdownTimer = window.setInterval(() => {
			secondsRemaining -= 1;
			if (secondsRemaining === 0) {
				startPractice();
				return;
			}
			countdown.textContent = String(secondsRemaining);
		}, 1000);
		confirmButton.disabled = false;
	}

	function showOverview() {
		stopMetronome();
		stopCountdown();
		setupScreen.hidden = true;
		practiceScreen.hidden = true;
		overview.hidden = false;
		practiceContent.hidden = true;
		selectedLesson = null;
		app.focus();
	}

	overview.addEventListener('click', (event) => {
		const button = event.target.closest('.typeflow-start-lesson');
		if (button) {
			chooseLesson(button.dataset.lessonId);
		}
	});

	confirmButton.addEventListener('click', confirmPractice);
	setupBackButton.addEventListener('click', showOverview);
	backButton.addEventListener('click', showOverview);
	actionButton.addEventListener('click', () => {
		if (pendingProgress) {
			saveLessonProgress();
		} else if (selectedLesson?.kind === 'check' && lessonProgress[selectedLesson.id]?.passed !== true) {
			chooseLesson(selectedLesson.id);
		} else {
			showOverview();
		}
	});

	tempoControl.addEventListener('input', () => {
		bpm = Number(tempoControl.value);
		tempoValue.value = `${bpm} BPM`;
		if (isRunning) {
			pulseAtCurrentTempo();
		}
	});
	soundControl.addEventListener('change', async () => {
		if (soundControl.checked) {
			try {
				await enableAudio();
			} catch (error) {
				handleAudioError(error);
			}
		} else {
			audioUnavailable = false;
			setupStatus.textContent = '';
		}
	});

	document.addEventListener('keydown', (event) => {
		if (!isRunning || event.repeat || event.ctrlKey || event.metaKey || event.altKey) {
			return;
		}
		if (event.target instanceof HTMLElement && event.target.matches('input, select, textarea, button')) {
			return;
		}
		if (Array.from(event.key).length !== 1) {
			return;
		}

		const expectedCharacter = Array.from(currentExercise())[characterIndex];
		const expectedKey = keyForCharacter(expectedCharacter);
		if (!expectedKey) {
			return;
		}

		event.preventDefault();
		const actualTime = performance.now();
		const expectedTime = lessonStartedAt + (lessonKeyCount + 1) * (60000 / bpm);
		const beatDuration = 60000 / bpm;
		const onBeat = selectedLesson.kind === 'check'
			? TypeFlowKeyMatching.isWithinLateTimingTolerance(
				actualTime,
				expectedTime,
				beatDuration,
				timingTolerance,
			)
			: TypeFlowKeyMatching.isWithinTimingWindow(
				actualTime,
				expectedTime,
				beatDuration,
				timingTolerance,
			);
		const correct = TypeFlowKeyMatching.matches(event, expectedCharacter, expectedKey.code);
		typedCharacters.push({ character: event.key, correct });
		sessionResults.push({ correct, onBeat });
		lessonKeyCount += 1;
		characterIndex += 1;
		status.textContent = correct ? app.dataset.messageCorrect : app.dataset.messageWrong;
		renderResults();

		if (characterIndex >= Array.from(currentExercise()).length) {
			if (lineIndex === practiceLines.length - 1) {
				renderExercise();
				finishLesson();
				return;
			}
			lineIndex += 1;
			characterIndex = 0;
			typedCharacters = [];
		}
		renderExercise();
	});

	updateLessonLocks();
})();
