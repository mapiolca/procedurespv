/* SPDX-License-Identifier: GPL-3.0-or-later */
jQuery(function ($) {
	'use strict';
	const byId = id => document.getElementById(id);
	const form = byId('pvworksheet');
	if (!form) return;
	const control = key => form.elements.namedItem('pv_' + key);
	const model = form.dataset.model;
	const rows = Array.from(form.querySelectorAll('tr[data-when]'), row => [row, Object.entries(JSON.parse(row.dataset.when))]);
	const tools = form.querySelector('[data-library]');
	const library = JSON.parse(tools?.dataset.library || '[]');
	const keys = [...rows.map(([row]) => row.dataset.field), 'panneau_modele','panneau_nb_serie','panneau_voc','panneau_isc'];
	const refresh = () => {
		for (const [row, conditions] of rows) {
			row.hidden = !conditions.every(([key, required]) => {
				const value = control(key)?.value;
				return value && (required.startsWith('!') ? value !== required.slice(1) : value === required);
			});
		}
	};
	$(form).on('change.procedurespv', 'select', refresh);
	refresh();

	// Keep the decimal separator and precision of the manufacturer's Voc.
	function series(voc, n) {
		const match = /^(\d{1,6})(?:([,.])(\d{1,9}))?$/.exec(voc);
		if (!match || !/^[1-9]\d{0,4}$/.test(n)) return '';
		const digits = match[3] || '';
		const value = String(BigInt(match[1] + digits) * BigInt(n)).padStart(digits.length + 1, '0');
		if (!digits.length) return value;
		const fraction = value.slice(-digits.length).replace(/0+$/, '');
		return value.slice(0, -digits.length) + (fraction ? match[2] + fraction : '');
	}
	function calculate() {
		const voc = control('panneau_voc').value;
		const n = control('panneau_nb_serie').value;
		const isc = control('panneau_isc').value;
		const total = series(voc,n);
		byId('pvresult').textContent = [total && (n+' × '+voc+' V = '+total+' V'), isc && ('Isc '+isc+' A')].filter(Boolean).join(' · ');
		byId('pvcopy').disabled = !(total || isc);
		return {uocmax:total, iscmax:isc};
	}
	$(form).on('input', '.pvpanel input', calculate);
	calculate();

	// Constrain imports to controls for this model. Never reuse signatures or exceptional cases.
	function fill(fields) {
		let changed = 0;
		const connection = control('raccordement').value || fields.raccordement;
		for (const key of keys) {
			const el = control(key);
			const v = fields[key];
			if (!el || el.value !== '' || typeof v !== 'string' || !v || v.length > 160 || /[<>\x00-\x1f]/.test(v)) continue;
			if (key === 'cas_raccordement' && (connection !== 'autoconso' || form.elements.exception_case.value)) continue;
			if (el.tagName === 'SELECT' && !Array.from(el.options).some(o => o.value === v)) continue;
			if (key === 'date_ref') {
				const m = /^(\d\d)\/(\d\d)\/(\d{4})$/.exec(v);
				if (!m) continue;
				const date = new Date(+m[3],+m[2]-1,+m[1],12);
				if (date.getMonth() !== +m[2]-1 || date.getDate() !== +m[1]) continue;
				if ($.fn.datepicker && $(el).hasClass('hasDatepicker')) $(el).datepicker('setDate',date);
				else el.value = v;
				['day','month','year'].forEach((part,i) => { control('date_ref'+part).value = m[i+1]; });
			} else $(el).val(v).trigger('change');
			changed++;
		}
		if (fields.code_postal) searchZip();
		refresh();
		calculate();
		if (byId('pvchanged')) byId('pvchanged').textContent = byId('pvchanged').dataset.label + ' ' + changed;
		schedule();
	}
	byId('pvcopy').onclick = () => fill(calculate());
	if (byId('pvsource')) byId('pvsource').onclick = () => fill(JSON.parse(tools.dataset.source));
	function apply(item) {
		if (!item) return;
		if (item.values) {
			const fields = {...item.values.t, ...item.values.r};
			for (const [key,v] of Object.entries(item.values.c || {})) {
				if (typeof v === 'boolean') fields[key] = v ? '1' : '0';
			}
			delete fields.cas_raccordement;
			fill(fields);
			return;
		}
		const s = item.specs || {};
		const f = {};
		if (item.type === 'installer') return fill(s);
		if (item.type === 'panneau') {
			Object.assign(f,{panneau_modele:item.nom, panneau_voc:s.voc, panneau_isc:s.isc});
		}
		if ((model === 'c22' && item.type === 'micro') || (model === 'a5' && item.type === 'onduleur')) {
			Object.assign(f,{marque_modele:item.nom, onduleur_type:s.phase, decouplage:s.decouplage});
		}
		if (model === 'c5' && ['micro','onduleur'].includes(item.type)) {
			Object.assign(f,{marque_modele_5a:item.nom, onduleur_type_5a:s.phase, decouplage_5a:s.decouplage});
		}
		if (model === 'c22' && item.type === 'batterie') {
			Object.assign(f,{batterie:'oui',reference_ensemble_batterie:item.nom, onduleur_batterie_type:s.phase,
				decouplage_batterie:s.decouplage, energie_unitaire:s.energie_kwh, nb_sous_ensembles:s.nb_sous_ensembles});
		}
		if (model === 'c5' && (item.type === 'batterie' || (item.type === 'onduleur' && control('marque_modele_5a').value))) {
			Object.assign(f,{reference_onduleur_chargeur:item.nom, onduleur_type_5b:s.phase, decouplage_5b:s.decouplage});
		}
		if (f.reference_ensemble_batterie || f.reference_onduleur_chargeur) {
			f.protection_dc = {avec:'avec_isolation',sans:'sans_isolation'}[s.isolation];
			f.tension_dc_batterie = s.tension_dc;
		}
		fill(f);
	}
	if (byId('pvinstaller')) byId('pvinstaller').onclick = () => apply(library.find(item => item.type === 'installer'));
	const use = byId('pvuseproduct');
	if (use) {
		const info = byId('pvproductinfo');
		const summary = info.querySelector('span');
		let fields = {};
		$('#search_pvproduct').on('input', () => {
			fields = {};
			use.disabled = info.hidden = true;
		});
		$('#pvproductdata').on('change', function () {
			const product = JSON.parse(this.value || '{}');
			fields = product.fields || {};
			use.disabled = !Object.keys(fields).length;
			info.hidden = !product.url;
			info.querySelector('a').href = product.url || '';
			summary.textContent = [product.summary, use.disabled && summary.dataset.empty].filter(Boolean).join(' · ');
		});
		use.onclick = () => {
			const identity = ['panneau_modele','marque_modele','marque_modele_5a','reference_ensemble_batterie','reference_onduleur_chargeur','batterie_famille','batterie'];
			if (identity.some(key => fields[key] && control(key)?.value && control(key).value !== fields[key])) {
				byId('pvchanged').textContent = use.dataset.conflict;
				return;
			}
			fill(fields);
		};
	}
	const local = byId('pvlocal');
	if (local) {
		const list = byId('pvchoice');
		const status = byId('pvstatus');
		let items = [];
		if ($.fn.select2) $(list).select2({width:'resolve'});
		local.addEventListener('change', async () => {
			const file = local.files[0];
			items = [];
			list.replaceChildren();
			status.textContent = '';
			try {
				if (!file || file.size > 8388608) throw Error();
				const data = JSON.parse((await file.text()).replace(/^\uFEFF/, ''));
				if (local.files[0] !== file) return;
				const entries = Array.isArray(data) ? data : data.dossiers;
				items = entries.filter(x => x && (x.values ? x.tool === model && typeof x.client === 'string'
					: typeof x.nom === 'string' && x.specs && ['panneau','onduleur','micro','batterie'].includes(x.type)));
				if (!items.length || items.length > 5000) throw Error();
				items.forEach((item, index) => list.add(new Option(String(item.nom || [item.numero,item.client,item.commune].join(' • ')).slice(0,200), String(index))));
				$(list).val(items.length === 1 ? '0' : null).trigger('change');
			} catch {
				items = [];
				status.textContent = status.dataset.error;
			}
		});
		byId('pvapply').onclick = () => {
			if (!items[list.value]) return;
			apply(items[list.value]);
			status.textContent = status.dataset.ok;
		};
	}
	function download(blob, extension) {
		const url = URL.createObjectURL(blob);
		const link = document.createElement('a');
		link.href = url;
		link.download = form.dataset.ref + '-' + model + extension;
		link.click();
		setTimeout(() => URL.revokeObjectURL(url), 30000);
	}
	if (byId('pvjson')) byId('pvjson').onclick = () => {
		const values = {t:{}, r:{}, c:{}};
		for (const key of keys) {
			const el = control(key);
			if (!el?.value) continue;
			if (el.tagName !== 'SELECT') values.t[key] = el.value;
			else if (el.options.length === 3 && el.options[1].value === '0' && el.options[2].value === '1') values.c[key] = el.value === '1';
			else values.r[key] = el.value;
		}
		if (control('date_refyear').value) {
			values.t.date_ref = ['day','month','year'].map(part => control('date_ref'+part).value.padStart(2,'0')).join('/');
		}
		const dossier = {numero:form.dataset.number, date:new Date().toISOString(), tool:model,
			client:values.t.client || '', commune:values.t.commune || '', values};
		download(new Blob([JSON.stringify({version:1,dossiers:[dossier]},null,2)],{type:'application/json'}),'.json');
	};

	const postal = byId('pv_code_postal');
	const town = byId('pv_commune');
	const zipStatus = byId('pvzipstatus');
	const fullZip = () => /^\d{5}$/.test(postal.value);
	function searchZip() {
		if (postal && town && fullZip() && !town.value && $(postal).hasClass('ui-autocomplete-input')) {
			$(postal).autocomplete('search', postal.value);
		}
	}
	if (postal && town && zipStatus && $.fn.autocomplete) {
		let autoTown = '';
		// Native selection fills the pair. Auto-fill only a unique exact match into an empty field.
		$(postal).on('autocompleteresponse', (event, ui) => {
			if (!fullZip()) return;
			const matches = ui.content;
			if (matches.some(item => item.pv_code_postal !== postal.value)) {
				matches.length = 0;
				return;
			}
			if (!town.value && matches.length === 1) {
				autoTown = matches[0].pv_commune;
				$(town).val(autoTown).trigger('change');
				zipStatus.textContent = matches[0].source === 'gouv' ? 'geo.api.gouv.fr' : 'Dolibarr';
				matches.length = 0;
			} else if (!town.value) {
				zipStatus.textContent = matches.length ? zipStatus.dataset.choice : zipStatus.dataset.empty;
			}
			if (document.activeElement !== postal) matches.length = 0;
		}).on('input', () => {
			if (autoTown && town.value === autoTown) $(town).val('').trigger('change');
			autoTown = '';
			zipStatus.textContent = '';
		}).on('focus', searchZip);
		$(town).on('input', () => {
			autoTown = '';
			zipStatus.textContent = '';
		});
		$(postal).add(town).on('autocompleteselect', (event, ui) => {
			autoTown = ui.item.pv_commune;
			zipStatus.textContent = ui.item.source === 'gouv' ? 'geo.api.gouv.fr' : 'Dolibarr';
		});
		// Wait for the two native widgets, including when a linked plant only supplied the postcode.
		$(searchZip);
	}

	const viewer = byId('pvviewer');
	const message = byId('pvmessage');
	let page = 1, previewUrl = '', timer, request;
	function showPage(number) {
		page = Number(number);
		if (previewUrl) viewer.querySelector('iframe').src = previewUrl + '#page=' + page + '&zoom=page-width';
		for (const button of viewer.querySelectorAll('[data-index]')) button.setAttribute('aria-pressed', Number(button.dataset.index) === page);
	}
	async function render(mode) {
		const body = new FormData(form);
		// Image controls have no name and only participate in a confirmed, single-use export.
		if (mode === 'manual') {
			body.set('manual','1');
			body.set('confirm_marks', byId('pvconfirm').checked ? '1' : '0');
			body.set('mark_date',byId('pvmarkdate').value);
			for (const kind of ['signature','cachet']) {
				const file = byId('pv'+kind).files[0];
				if (file && byId('pvconfirm').checked) body.set(kind,file);
			}
		}
		const controller = new AbortController();
		if (mode === 'preview') {
			request?.abort();
			request = controller;
		}
		message.textContent = '…';
		try {
			const res = await fetch(form.dataset.url,{method:'POST',body,signal:controller.signal});
			if (!res.ok || !res.headers.get('Content-Type')?.includes('application/pdf')) {
				message.textContent = res.status === 422 ? await res.text() : message.dataset.error;
				return;
			}
			const blob = await res.blob();
			message.textContent = '';
			if (mode === 'preview') {
				if (viewer.hidden || request !== controller) return;
				if (previewUrl) URL.revokeObjectURL(previewUrl);
				previewUrl = URL.createObjectURL(blob);
				showPage(page);
			} else {
				download(blob,'.pdf');
				if (mode === 'manual') {
					byId('pvsignature').value = byId('pvcachet').value = '';
					byId('pvconfirm').checked = false;
				}
			}
		} catch (error) {
			if (error.name !== 'AbortError') message.textContent = message.dataset.error;
		}
	}
	function schedule() {
		clearTimeout(timer);
		if (!viewer.hidden) timer = setTimeout(() => render('preview'), 750);
	}
	if (byId('pvtoggle')) {
		byId('pvtoggle').onclick = () => {
			viewer.hidden = !viewer.hidden;
			byId('pvtoggle').setAttribute('aria-expanded',!viewer.hidden);
			byId('pvlayout').classList.toggle('withpreview', !viewer.hidden);
			clearTimeout(timer);
			if (!viewer.hidden) render('preview');
			else {
				request?.abort();
				message.textContent = '';
			}
		};
		byId('pvpdf').onclick = () => render('download');
		if (byId('pvmarked')) byId('pvmarked').onclick = () => render('manual');
		for (const button of viewer.querySelectorAll('[data-index]')) button.onclick = () => showPage(button.dataset.index);
		$(form).on('change input', '[name^=pv_], [name^=exception_]', schedule);
		form.addEventListener('focusin',event => {
			const next = event.target.closest('[data-page]')?.dataset.page;
			if (next && !viewer.hidden && Number(next) !== page) showPage(next);
		});
	}
});
