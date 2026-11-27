(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var clearForm = document.getElementById('wpfh-aal-clear-form');
		if (clearForm) {
			clearForm.addEventListener('submit', function (event) {
				if (!window.confirm('Clear all stored audit log entries?')) {
					event.preventDefault();
				}
			});
		}
	});
})();
