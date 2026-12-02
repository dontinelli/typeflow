(function (root, factory) {
	'use strict';

	const api = factory();
	if (typeof module === 'object' && module.exports) {
		module.exports = api;
	} else {
		root.TypeFlowKeyMatching = api;
	}
})(typeof window === 'undefined' ? globalThis : window, function () {
	'use strict';

	return {
		matches(event, expectedCharacter, expectedCode) {
			return event.key === expectedCharacter && event.code === expectedCode;
		},
	};
});
