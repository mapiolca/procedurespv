/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
document.addEventListener('DOMContentLoaded', function () {
	const form = document.getElementById('consuel-draft-form');
	if (!form) {
		return;
	}

	const rows = Array.from(form.querySelectorAll('[data-consuel-when]'), function (row) {
		return [row, Object.entries(JSON.parse(row.dataset.consuelWhen))];
	});
	const notices = Array.from(form.querySelectorAll('[data-consuel-notice]'), function (notice) {
		return [notice, notice.dataset.consuelNotice.split(':')];
	});
	const sections = form.querySelectorAll('[data-consuel-section]');
	const refresh = function () {
		for (const [row, conditions] of rows) {
			row.hidden = !conditions.every(function ([name, expected]) {
				const value = form.elements.namedItem(name).value;
				return expected.startsWith('!') ? value !== '' && value !== expected.slice(1) : value === expected;
			});
		}
		for (const [notice, [name, expected]] of notices) {
			const control = form.elements.namedItem(name);
			notice.hidden = control.closest('tr').hidden || control.value !== expected;
		}
		for (const section of sections) {
			section.hidden = !section.querySelector('tr:not(.liste_titre):not([hidden])');
		}
	};

	form.addEventListener('change', refresh);
	refresh();
});
