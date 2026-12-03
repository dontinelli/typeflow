'use strict';

const assert = require('node:assert/strict');
const {
	flattenExercises,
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
		{ text: 'ffff', type: 'new' },
		{ text: 'jjjj', type: 'new' },
		{ text: 'fish', type: 'words' },
	],
);
assert.deepEqual(
	flattenExercises({ exercises: ['asdf', 'jklö'] }),
	[
		{ text: 'asdf', type: 'practice' },
		{ text: 'jklö', type: 'practice' },
	],
);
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
