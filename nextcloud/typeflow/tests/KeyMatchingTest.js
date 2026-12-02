'use strict';

const assert = require('node:assert/strict');
const { matches } = require('../js/key-matching.js');

assert.equal(matches({ key: 'ö', code: 'Semicolon' }, 'ö', 'Semicolon'), true);
assert.equal(matches({ key: 'o', code: 'Semicolon' }, 'ö', 'Semicolon'), false);
assert.equal(matches({ key: 'ö', code: 'KeyO' }, 'ö', 'Semicolon'), false);

console.log('Key matching tests passed.');
