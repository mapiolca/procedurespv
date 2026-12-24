/* SPDX-License-Identifier: GPL-3.0-or-later */
(function ($) {
	'use strict';
	// Use the same functions as ajax_constantonoff. A model change needs the
	// module controller to keep document_model and the default in sync.
	$(function () {
		if (typeof window.setConstant !== 'function' || typeof window.delConstant !== 'function') return;
		$('a[data-consuel-model]').on('click', function (event) {
			event.preventDefault();
			const link = new URL(this.href);
			const action = link.searchParams.get('action');
			const name = link.searchParams.get('value');
			const entity = link.searchParams.get('entitycheck');
			const token = link.searchParams.get('token');
			const url = link.pathname + '?modelajax=' + action;
			// Native reload refreshes mutually exclusive choices and clears the configuration cache.
			if (action === 'del' || action === 'unsetdoc') {
				window.delConstant(url, name, {}, entity, 0, 1, this.dataset.userid, token);
			} else {
				window.setConstant(url, name, {}, entity, 0, 1, this.dataset.userid, token, 1);
			}
		});
	});
})(window.jQuery);
