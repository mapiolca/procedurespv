<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('DOL_DOCUMENT_ROOT') || !isset($canConfigure)) {
	exit;
}
$form = new Form($db);
$enabled = ModelePDFConsuel::enabled($db);
$availability = PvConsuelForm::availability();
$setupUrl = $root.'setup.php';
$hidden = static function (string $action, string $name) use ($conf): string {
	return '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="'.$action.'">'
		.'<input type="hidden" name="entitycheck" value="'.((int) $conf->entity).'"><input type="hidden" name="value" value="'.$name.'">';
};
$toggle = static function (string $name, bool $on, string $action, bool $default = false) use ($setupUrl, $langs, $canConfigure, $conf, $user): string {
	$title = $langs->trans($on ? 'Enabled' : 'Disabled');
	$picto = img_picto($title, ($default ? '' : 'switch_').($on ? 'on' : 'off'));
	if (!$canConfigure || !$action) {
		return $picto;
	}
	$hint = $langs->trans($default ? ($on ? 'PVUnsetDefault' : 'PVSetDefault') : ($on ? 'Disable' : 'Enable'));
	// Same model links and pictograms as the native proposal setup. Keep the link for non-AJAX clients.
	$url = $setupUrl.'?action='.$action.'&value='.urlencode($name).'&entitycheck='.(int) $conf->entity.'&token='.newToken();
	$ajax = !empty($conf->use_javascript_ajax) ? ' data-consuel-model="'.$name.'" data-userid="'.(int) $user->id.'"' : '';
	return '<a class="reposition" href="'.dol_escape_htmltag($url).'"'.$ajax
		.' title="'.dol_escape_htmltag($hint).'" aria-label="'.dol_escape_htmltag($hint.' '.$name).'">'.$picto.'</a>';
};
$heading = static function (string $key, array $columns) use ($langs): void {
	print load_fiche_titre($langs->trans($key).' – '.$langs->trans('PVConsuel'), '', '');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre">';
	foreach ($columns as $column) {
		print '<th class="'.(in_array($column, array('Name','Description','Example')) ? 'left' : 'center width75').'">'.$langs->trans($column).'</th>';
	}
	print '</tr>';
};
$heading('NumberingModules', array('Name','Description','Example','Status','ShortInfo'));
foreach (ModeleNumRefConsuel::models() as $name=>$generator) {
	$active = getDolGlobalString(ModeleNumRefConsuel::ADDON, ModeleNumRefConsuel::STANDARD) === $name;
	$example = $generator->getExample();
	print '<tr class="oddeven"><td>'.$generator->name.'</td><td>'.$generator->info($langs);
	if ($generator instanceof mod_consuel_advanced) {
		$mask = dol_escape_htmltag(getDolGlobalString(mod_consuel_advanced::MASK, mod_consuel_advanced::INITIAL));
		if ($canConfigure) {
			print '<form method="post" action="'.$setupUrl.'">'.$hidden('updateMask', $name)
				.'<label for="pvmask">'.$langs->trans('Mask').'</label> '
				.$form->textwithpicto('<input class="flat minwidth175" name="maskvalue" id="pvmask" maxlength="80" required value="'.$mask.'">', $langs->trans('PVMaskHelp'))
				.' <button class="button button-edit" type="submit">'.$langs->trans('Modify').'</button></form>';
		} else {
			print '<br>'.$mask;
		}
	}
	print '</td><td class="nowraponall">'.($example ? dol_escape_htmltag($example) : $langs->trans('NotConfigured')).'</td>';
	print '<td class="center">'.$toggle($name, $active, $active ? '' : 'setmod').'</td>';
	print '<td class="center">'.$form->textwithpicto('', $langs->trans('NextValue').' '.($example ?: $langs->trans('PVNumberError')), 1, 'info').'</td></tr>';
}
print '</table></div><br>';
$heading('DocumentModules', array('Name','Description','Status','Default','ShortInfo','Preview'));
foreach (ModelePDFConsuel::MODELS as $code=>$name) {
	$model = ModelePDFConsuel::model($db, $name);
	$active = isset($enabled[$code]);
	$default = getDolGlobalString(ModelePDFConsuel::ADDON) === $name;
	$ready = $code === 'diagram' || ($availability['PVEngine'] && $availability[$code]);
	print '<tr class="oddeven"><td class="nowraponall">'.img_picto('', 'pdf', 'class="pictofixedwidth"')
		.(PvConsuelForm::MODELS[$code] ?? $langs->trans('PVDiagramLink')).'</td><td>'.$model->description;
	if (!$ready) {
		print ' '.dolGetBadge($langs->trans('PVUnavailable'), '', 'status1');
	}
	print '</td><td class="center">'.$toggle($name, $active, $active ? 'del' : 'set').'</td>';
	print '<td class="center">'.($active ? $toggle($name, $default, $default ? 'unsetdoc' : 'setdoc', true) : '').'</td>';
	print '<td class="center">'.$form->textwithpicto('', $name.' · PDF A4 · 210 × 297 mm', 1, 'info').'</td>';
	print '<td class="center">';
	if ($ready && $canConfigure) {
		print '<a href="'.$setupUrl.'?specimen='.$name.'" target="_blank" rel="noopener">'.img_picto($langs->trans('Preview'), 'pdf').'</a>';
	}
	print '</td></tr>';
}
print '</table></div><p class="opacitymedium">'.$langs->trans('PVModelHelp').'</p>';
print load_fiche_titre($langs->trans('PVBackgrounds'), '', '');
