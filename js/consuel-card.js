/* SPDX-License-Identifier: GPL-3.0-or-later */
(function ($) {
	'use strict';
	if (!$) return;
	$(function () {
		// Reflect server-side attachment restrictions in Dolibarr's generic controls.
		const upload = $('#formuserfile input[type=file]');
		if (upload.length) {
			upload.attr('accept', '.pdf,application/pdf');
			$('input[name=shareenabled], #formuserfile input[name=overwritefile]').prop('disabled', true);
		}
		if (!$.fn.dialog) return;
		// Dolibarr uses jQuery UI for confirmations. Keep a real multipart form for the optional file.
		$('[data-pv-dialog]').each(function () {
			const link = $(this);
			const key = link.attr('data-pv-dialog');
			const panel = $('#pv-dialog-' + key);
			if (!panel.length) return;
			panel.removeAttr('hidden').dialog({
				modal: true, autoOpen: false, resizable: true,
				width: Math.min(key === 'versions' ? 1060 : 560, window.innerWidth - 28),
				maxHeight: window.innerHeight - 36,
				close: function () { link.trigger('focus'); }
			});
			link.on('click', function (event) {
				event.preventDefault();
				panel.dialog('open');
			});
			panel.find('[data-pv-cancel]').on('click', function (event) {
				event.preventDefault();
				panel.dialog('close');
			});
			if (panel.attr('data-pv-open')) panel.dialog('open');
		});
	});
})(window.jQuery);
