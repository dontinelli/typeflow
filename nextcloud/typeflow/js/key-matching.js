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
		isWithinTimingWindow(actualTime, expectedTime, beatDuration, tolerance = 0.2) {
			return Math.abs(actualTime - expectedTime) <= beatDuration * tolerance;
		},
		isWithinLateTimingTolerance(actualTime, expectedTime, beatDuration, tolerance = 0.2) {
			return actualTime <= expectedTime + beatDuration * tolerance;
		},
		calculateScores(results) {
			if (results.length === 0) {
				return { accuracy: 0, onBeat: 0 };
			}
			const correct = results.filter((result) => result.correct).length;
			const onBeat = results.filter((result) => result.onBeat).length;
			return {
				accuracy: Math.round((correct / results.length) * 100),
				onBeat: Math.round((onBeat / results.length) * 100),
			};
		},
	};
});
