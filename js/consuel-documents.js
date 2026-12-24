/* SPDX-License-Identifier: GPL-3.0-or-later */
(function ($) {
	'use strict';
	if (!$) return;

	$(function () {
		let active = null;
		function close() {
			if (!active) return;
			active.find('ul').removeClass('open');
			active.find('dt a').attr('aria-expanded', 'false');
			active = null;
		}

		// Avoid clipping by responsive tables, including the last row of a short list.
		function position() {
			if (!active) return;
			const button = active.find('dt a')[0].getBoundingClientRect();
			const list = active.find('ul');
			const above = button.top - 64;
			const below = window.innerHeight - button.bottom - 8;
			list.css({position: 'fixed', maxWidth: window.innerWidth - 16, maxHeight: Math.min(360, Math.max(above, below)), left: 0, top: 0});
			list.css({
				left: Math.max(8, Math.min(button.left, window.innerWidth - list.outerWidth() - 8)),
				top: list.outerHeight() > below && above > below ? button.top - list.outerHeight() : button.bottom
			});
		}
		$(window).on('resize', position);
		document.addEventListener('scroll', function (event) {
			if (active && !active[0].contains(event.target)) close();
		}, true);
		$(document).on('click', function (event) {
			if (active && !active[0].contains(event.target)) close();
		});

		$('.pvconsuel-documents').each(function () {
			const box = $(this);
			const button = box.find('dt a');
			const list = box.find('ul');
			const fallback = list.html();
			let timer, pending;

			function open() {
				clearTimeout(timer);
				if (active === box) return;
				close();
				active = box;
				button.attr('aria-expanded', 'true');
				list.html(fallback).addClass('open');
				position();
				if (pending) return;
				list.attr('aria-busy', 'true');
				pending = $.getJSON(box.attr('data-url')).done(function (result) {
					if (active !== box || typeof result.html !== 'string') return;
					list.html(result.html);
					position();
				}).always(function () {
					pending = null;
					list.removeAttr('aria-busy');
				});
			}

			button.attr('aria-expanded', 'false').on('click', function (event) {
				// Keep Dolibarr's delegated dropdown handler and the no-JS link to the card.
				event.preventDefault();
				open();
			});
			box.on('mouseenter', function () {
				clearTimeout(timer);
				timer = setTimeout(open, 180);
			}).on('mouseleave', function () {
				clearTimeout(timer);
				timer = setTimeout(function () { if (active === box) close(); }, 300);
			}).on('keydown', function (event) {
				if (event.key === 'Escape') {
					close();
					button.trigger('focus');
				} else if (event.target === button[0] && ['ArrowDown', ' '].includes(event.key)) {
					event.preventDefault();
					open();
					$.when(pending).then(function () { list.find('a:visible').first().trigger('focus'); });
				}
			}).on('focusout', function (event) {
				if (active === box && !this.contains(event.relatedTarget)) close();
			});

			// lib_foot binds previews at page load, before these AJAX links exist.
			list.on('click', 'a', function (event) {
				close();
				if (this.classList.contains('documentpreview') && typeof window.document_preview === 'function') {
					event.preventDefault();
					window.document_preview(this.href, this.getAttribute('mime'), this.textContent.trim());
				}
			});
		});
	});
})(window.jQuery);
