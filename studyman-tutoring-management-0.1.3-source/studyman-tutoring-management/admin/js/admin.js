/* StudyMan Tutoring Management: admin helpers (scope builder, confirmations). No dependencies. */
(function () {
	'use strict';

	document.addEventListener('click', function (e) {
		var t = e.target;
		if (!t || !t.classList) {
			return;
		}

		/* Select all / none inside one checklist column. */
		if (t.classList.contains('smtm-all')) {
			e.preventDefault();
			var col = t.closest('.smtm-col');
			var state = t.getAttribute('data-state') === '1';
			if (col) {
				var boxes = col.querySelectorAll('input[type="checkbox"]');
				for (var i = 0; i < boxes.length; i++) {
					boxes[i].checked = state;
				}
			}
			return;
		}

		/* Add another scope group from the template. */
		if (t.id === 'smtm-add-group') {
			e.preventDefault();
			var container = document.getElementById('smtm-scope-groups');
			var tpl = document.getElementById('smtm-group-template');
			if (!container || !tpl) {
				return;
			}
			var next = parseInt(container.getAttribute('data-next'), 10);
			if (isNaN(next)) {
				next = container.querySelectorAll('.smtm-group').length;
			}
			container.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__INDEX__/g, String(next)));
			container.setAttribute('data-next', String(next + 1));
			return;
		}

		/* Remove a scope group. */
		if (t.classList.contains('smtm-remove-group')) {
			e.preventDefault();
			var group = t.closest('.smtm-group');
			if (group && window.confirm('Remove this group? Click Update afterwards to save.')) {
				group.parentNode.removeChild(group);
			}
		}
	});

	/* Confirmation prompts for destructive forms. */
	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (form && form.getAttribute && form.getAttribute('data-confirm')) {
			if (!window.confirm(form.getAttribute('data-confirm'))) {
				e.preventDefault();
			}
		}
	});
})();
