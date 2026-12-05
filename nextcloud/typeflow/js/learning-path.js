(function (root, factory) {
	'use strict';

	const api = factory();
	if (typeof module === 'object' && module.exports) {
		module.exports = api;
	} else {
		root.TypeFlowLearningPath = api;
	}
})(typeof window === 'undefined' ? globalThis : window, function () {
	'use strict';

	function flattenExercises(lesson) {
		if (!Array.isArray(lesson.exercises)) {
			throw new TypeError('Lesson exercises must be an array.');
		}

		return lesson.exercises.flatMap((exercise, blockIndex) => {
			if (typeof exercise === 'string') {
				return [{ text: exercise, type: 'practice', blockIndex }];
			}
			if (!exercise || typeof exercise !== 'object' || !Array.isArray(exercise.lines)) {
				throw new TypeError('Each exercise must be a string or contain lines.');
			}
			return exercise.lines.map((text) => ({ text, type: exercise.type, blockIndex }));
		});
	}

	function findLineForBlock(lines, blockIndex) {
		return lines.findIndex((line) => line.blockIndex >= blockIndex);
	}

	function isValidCheckpoint(checkpoint, blockCount) {
		return Boolean(checkpoint)
			&& Number.isInteger(checkpoint.nextBlockIndex)
			&& checkpoint.nextBlockIndex > 0
			&& checkpoint.nextBlockIndex < blockCount
			&& Number.isInteger(checkpoint.totalCharacters)
			&& checkpoint.totalCharacters > 0
			&& Number.isInteger(checkpoint.correctCount)
			&& checkpoint.correctCount >= 0
			&& checkpoint.correctCount <= checkpoint.totalCharacters
			&& Number.isInteger(checkpoint.onBeatCount)
			&& checkpoint.onBeatCount >= 0
			&& checkpoint.onBeatCount <= checkpoint.totalCharacters;
	}

	function restoreSessionResults(checkpoint) {
		return Array.from({ length: checkpoint.totalCharacters }, (_, index) => ({
			correct: index < checkpoint.correctCount,
			onBeat: index < checkpoint.onBeatCount,
		}));
	}

	function passesCheck(lesson, correctCount, onBeatCount, totalCharacters) {
		if (lesson.kind !== 'check' || !lesson.pass || totalCharacters <= 0) {
			return false;
		}
		return correctCount / totalCharacters >= lesson.pass.minAccuracy
			&& onBeatCount / totalCharacters >= lesson.pass.minOnBeat;
	}

	function isPhaseUnlocked(learningPath, progress, phaseId) {
		const phases = learningPath.phases || [];
		if (phases.length === 0) {
			return true;
		}
		const targetIndex = phases.findIndex((phase) => phase.id === phaseId);
		if (targetIndex === -1) {
			return false;
		}

		return phases.slice(0, targetIndex).every((phase) => {
			const check = learningPath.lessons.find(
				(lesson) => lesson.phase === phase.id && lesson.kind === 'check',
			);
			return !check || progress[check.id]?.passed === true;
		});
	}

	return {
		flattenExercises,
		findLineForBlock,
		isValidCheckpoint,
		restoreSessionResults,
		passesCheck,
		isPhaseUnlocked,
	};
});
