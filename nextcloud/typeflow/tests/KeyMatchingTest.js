'use strict';

const assert = require('node:assert/strict');
const {
	matches,
	isWithinTimingWindow,
	isWithinLateTimingTolerance,
	calculateScores,
} = require('../js/key-matching.js');

assert.equal(matches({ key: 'ö', code: 'Semicolon' }, 'ö', 'Semicolon'), true);
assert.equal(matches({ key: 'o', code: 'Semicolon' }, 'ö', 'Semicolon'), false);
assert.equal(matches({ key: 'ö', code: 'KeyO' }, 'ö', 'Semicolon'), false);

assert.equal(isWithinTimingWindow(800, 1000, 1000), true);
assert.equal(isWithinTimingWindow(1200, 1000, 1000), true);
assert.equal(isWithinTimingWindow(799, 1000, 1000), false);
assert.equal(isWithinTimingWindow(1201, 1000, 1000), false);

assert.equal(isWithinLateTimingTolerance(100, 1000, 1000), true);
assert.equal(isWithinLateTimingTolerance(1200, 1000, 1000), true);
assert.equal(isWithinLateTimingTolerance(1201, 1000, 1000), false);

assert.deepEqual(
	calculateScores([
		{ correct: true, onBeat: true },
		{ correct: false, onBeat: true },
		{ correct: true, onBeat: false },
	]),
	{ accuracy: 67, onBeat: 67 },
);
assert.deepEqual(calculateScores([]), { accuracy: 0, onBeat: 0 });

console.log('Key matching tests passed.');
