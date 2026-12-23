/* SPDX-License-Identifier: GPL-3.0-or-later */
jQuery(function ($) {
	'use strict';
	const form = document.getElementById('pvworksheet');
	if (!form) return;
	const control = key => form.elements.namedItem('pv_' + key);
	const choose = (key, value) => {
		const el = control(key);
		if (!el || el.value !== '' || typeof value !== 'string' || value.length > 160) return;
		if (el.tagName === 'SELECT' && !Array.from(el.options).some(o => o.value === value)) return;
		$(el).val(value).trigger('change');
	};
	const rows = Array.from(form.querySelectorAll('tr[data-when]'), row => [row, Object.entries(JSON.parse(row.dataset.when))]);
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
	const local = document.getElementById('pvlocal');
	if (!local) return;
	const list = document.getElementById('pvchoice');
	const status = document.getElementById('pvstatus');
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
			if (Array.isArray(data)) {
				items = data.filter(x => x && typeof x.nom === 'string' && x.specs && ['panneau','onduleur','micro','batterie'].includes(x.type));
			} else {
				items = data.dossiers.filter(x => x && x.tool === form.dataset.model && x.values && typeof x.client === 'string');
			}
			if (!items.length || items.length > 5000) throw Error();
			items.forEach((item, index) => list.add(new Option(String(item.nom || [item.numero,item.client,item.commune].join(' • ')).slice(0,200), String(index))));
			$(list).val(null).trigger('change');
		} catch {
			items = [];
			status.textContent = status.dataset.error;
		}
	});
	document.getElementById('pvapply').addEventListener('click', () => {
		const item = items[list.value];
		if (!item) return;
		status.textContent = status.dataset.ok;
		if (item.values) {
			// Import only known data fields, never signatures, legal commitments or a case from another project.
			const keys = ['client','email','adresse','code_postal','commune','telephone','entreprise','installateur','telephone_technique','marque_modele','marque_modele_5a','reference_ensemble_batterie','reference_onduleur_chargeur','nb_onduleurs','nb_generateurs','nb_sous_ensembles','energie_unitaire','tension_dc_batterie'];
			for (const key of keys) choose(key, item.values.t?.[key]);
			for (const key of ['onduleur_type','onduleur_type_5a','position_champ','batterie_famille']) choose(key, item.values.r?.[key]);
		} else if (item.type === 'panneau') {
			status.textContent = ['Pmax (W)',item.specs.pmax,'Voc (V)',item.specs.voc,'Isc (A)',item.specs.isc].join(' ');
		} else if (item.type === 'batterie') {
			choose('reference_ensemble_batterie', item.nom);
			choose('energie_unitaire', item.specs.energie_kwh);
			choose('onduleur_batterie_type', item.specs.phase);
			status.textContent += ' • Udc (V) ' + String(item.specs.tension_dc || '—');
		} else {
			choose('marque_modele', item.nom);
			choose('marque_modele_5a', item.nom);
			choose('onduleur_type', item.specs.phase);
			choose('onduleur_type_5a', item.specs.phase);
		}
	});
});
