'use strict';

const assert = require('node:assert/strict');
const {
	flattenExercises,
	createAdaptiveSession,
	selectAdaptiveLine,
	recordAdaptiveMistake,
	findLineForBlock,
	isValidCheckpoint,
	restoreSessionResults,
	passesCheck,
	isPhaseUnlocked,
} = require('../js/learning-path.js');

const check = {
	kind: 'check',
	pass: { minAccuracy: 0.95, minOnBeat: 0.95 },
};

assert.deepEqual(
	flattenExercises({
		exercises: [
			{ type: 'new', lines: ['ffff', 'jjjj'] },
			{ type: 'words', lines: ['fish'] },
		],
	}),
	[
		{ text: 'ffff', type: 'new', blockIndex: 0 },
		{ text: 'jjjj', type: 'new', blockIndex: 0 },
		{ text: 'fish', type: 'words', blockIndex: 1 },
	],
);
assert.deepEqual(
	flattenExercises({ exercises: ['asdf', 'jklö'] }),
	[
		{ text: 'asdf', type: 'practice', blockIndex: 0 },
		{ text: 'jklö', type: 'practice', blockIndex: 1 },
	],
);
const adaptiveSession = createAdaptiveSession({
	lines: 3,
	pool: { words: ['ab', 'cd'], sentences: [] },
}, () => 0.5);
assert.equal(selectAdaptiveLine(adaptiveSession).text, 'cd');
recordAdaptiveMistake(adaptiveSession, 'a');
assert.equal(selectAdaptiveLine(adaptiveSession).text, 'ab');
assert.equal(adaptiveSession.generatedCount, 2);
const numberSession = createAdaptiveSession({
	lines: 1,
	pool: { words: [], sentences: [], numbers: ['123'] },
}, () => 0);
assert.deepEqual(selectAdaptiveLine(numberSession), {
	text: '123',
	type: 'numbers',
	blockIndex: 0,
});
const lines = flattenExercises({
	exercises: [
		{ type: 'new', lines: ['ffff', 'jjjj'] },
		{ type: 'words', lines: ['fish'] },
	],
});
assert.equal(findLineForBlock(lines, 1), 2);
const checkpoint = {
	nextBlockIndex: 1,
	correctCount: 6,
	onBeatCount: 5,
	totalCharacters: 8,
};
assert.equal(isValidCheckpoint(checkpoint, 2), true);
assert.equal(isValidCheckpoint({ ...checkpoint, nextBlockIndex: 2 }, 2), false);
assert.deepEqual(restoreSessionResults(checkpoint), [
	{ correct: true, onBeat: true },
	{ correct: true, onBeat: true },
	{ correct: true, onBeat: true },
	{ correct: true, onBeat: true },
	{ correct: true, onBeat: true },
	{ correct: true, onBeat: false },
	{ correct: false, onBeat: false },
	{ correct: false, onBeat: false },
]);
assert.equal(passesCheck(check, 95, 95, 100), true);
assert.equal(passesCheck(check, 94, 100, 100), false);
assert.equal(passesCheck(check, 100, 94, 100), false);

const learningPath = {
	phases: [{ id: 'home' }, { id: 'top' }, { id: 'bottom' }],
	lessons: [
		{ id: 'home-check', phase: 'home', kind: 'check' },
		{ id: 'top-check', phase: 'top', kind: 'check' },
	],
};
assert.equal(isPhaseUnlocked(learningPath, {}, 'home'), true);
assert.equal(isPhaseUnlocked(learningPath, {}, 'top'), false);
assert.equal(isPhaseUnlocked(learningPath, { 'home-check': { passed: false } }, 'top'), false);
assert.equal(isPhaseUnlocked(learningPath, { 'home-check': { passed: true } }, 'top'), true);
assert.equal(isPhaseUnlocked(learningPath, { 'home-check': { passed: true } }, 'bottom'), false);
assert.equal(isPhaseUnlocked(learningPath, {
	'home-check': { passed: true },
	'top-check': { passed: true },
}, 'bottom'), true);

console.log('Learning path tests passed.');
