'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
	constructor() {
		this.children = [];
		this.dataset = {};
		this.style = {};
		this.classList = {
			add: (...names) => names.forEach((name) => {
				this.className += ` ${name}`;
			}),
		};
	}

	replaceChildren(...children) {
		this.children = children;
	}

	append(...children) {
		this.children.push(...children);
	}

	appendChild(child) {
		this.children.push(child);
	}

	setAttribute() {}
}

const window = {};
const document = { createElement: () => new Element() };
vm.runInNewContext(
	fs.readFileSync(require.resolve('../js/keyboard.js'), 'utf8'),
	{ window, document },
);

const layout = {
	rows: [['KeyA', 'KeyQ', 'KeyK', 'KeyP', 'Space', 'Tab']],
	keys: [
		{ code: 'KeyA', base: 'a', shift: 'A', finger: 'left-pinky' },
		{ code: 'KeyQ', base: 'q', shift: 'Q', finger: 'right-pinky' },
		{ code: 'KeyK', base: 'k', shift: 'K', finger: 'left-middle' },
		{ code: 'KeyP', base: 'p', shift: 'P', finger: 'right-middle' },
		{ code: 'Space', base: ' ', shift: ' ', finger: 'thumb', label: { en: 'Space' } },
		{ code: 'Tab', label: { en: 'Tab' } },
	],
};
const container = new Element();
window.TypeFlowKeyboard.render(container, layout, 'en');

const fingers = container.children[0].children.map((key) => key.dataset.finger);
assert.deepEqual(fingers, ['pinky', 'pinky', 'middle', 'middle', 'thumb', undefined]);

console.log('Keyboard rendering tests passed.');
