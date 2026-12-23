<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (!defined('DOL_DOCUMENT_ROOT') || empty($ready)) {
	exit;
}
/** @var Translate $langs */
/** @var User $user */
/** @var DoliDB $db */
/** @var Conf $conf */
/** @var Project $object */
/** @var array<string,string> $families */
/** @var array<string,string> $fileOptions */
/** @var array<int,string> $roles */
/** @var array<string,string> $values */
/** @var array{fields:array<string,list<string>>,placements:array} $def */
/** @var array{revision:int} $saved */
/** @var list<string> $selected */
/** @var int $plant */
/** @var int $id */
/** @var string $url */
/** @var string $model */
/** @var Form $form */
/** @var bool $protected */
/** @var bool $write */
/** @var bool $canDownload */
/** @var bool $export */
/** @var bool $import */
/** @var PvConsuelSources $source */
$locked = $saved['id'] && !Consuel::editable($dossier->status);
if ($saved['id']) {
	print '<p>'.$dossier->getNomUrl(1).' '.$dossier->getLibStatut(5).' '.($locked ? $langs->trans('PVLocked') : '').'</p>';
}
if ($source->commercial) {
	print '<p>'.$langs->trans('PVCommercial').' ';
	foreach ($source->commercial as $doc) {
		print ' <a href="'.$doc['url'].'">'.dol_escape_htmltag($doc['ref']).'</a> ';
	}
	print '</p>';
}
if ($source->inventorySource) {
	print '<p>'.$langs->trans('PVSource').' '.dol_escape_htmltag($source->inventorySource).'</p>';
}
print '<form id="pvworksheet" data-model="'.$model.'" method="post" action="'.$url.'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
foreach (array('id'=>$id,'plant'=>$plant,'model'=>$model,'revision'=>$saved['revision'],'entitycheck'=>$conf->entity) as $key=>$v) {
	print '<input type="hidden" name="'.$key.'" value="'.dol_escape_htmltag((string) $v).'">';
}
if ($locked) {
	print '<fieldset disabled>';
}
print '<p>'.dol_escape_htmltag($object->ref.' • '.$source->plantRef.' • PRM / PDL '.$source->prm.' • '.$source->request).' — '.$langs->trans('PVRevision', $saved['revision']).'</p>';
if ($source->products) {
	print load_fiche_titre($langs->trans('PVInventory'));
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Product').'</th><th>'.$langs->trans('Qty').'</th><th>'.$langs->trans('PVFamily').'</th><th>'.$langs->trans('PVData').'</th></tr>';
	foreach ($source->products as $pid=>$line) {
		$row = $line['data'];
		$data = array();
		foreach (array('pmax'=>'Pmax','isc'=>'Isc STC (A)','voc'=>'Voc STC (V)','phase_count'=>'Ph','nominal_energy'=>'kWh','nominal_voltage'=>'V DC') as $col=>$unit) {
			if ($row->$col !== null) {
				$data[] = $unit.' '.((float) $row->$col);
			}
		}
		print '<tr class="oddeven"><td><a href="'.DOL_URL_ROOT.'/product/document.php?id='.$pid.'">'.dol_escape_htmltag($line['name']).'</a></td><td>'.$line['qty'].'</td>';
		print '<td>'.Form::selectarray('role_'.$pid, $families, $roles[$pid]).'</td><td>'.dol_escape_htmltag(implode(' • ', $data)).'</td></tr>';
	}
	print '</table></div>';
}
print load_fiche_titre($langs->trans('PVFiles'));
if ($fileOptions) {
	print Form::multiselectarray('pdfs', $fileOptions, $selected, 0, 0, 'centpercent', 0, '100%', '', '', $langs->trans('PVChoosePdf'), 1);
	if ($write && !$protected) {
		print '<p>'.Form::selectarray('reuse', array('remember'=>$langs->trans('PVRemember'),'only'=>$langs->trans('PVOnly')), $saved['revision'] ? 'only' : 'remember').'</p>';
	}
} else {
	print '<p class="opacitymedium">'.$langs->trans('PVNoFiles').'</p>';
}
print '<p>'.$langs->trans('PVRules').'</p>';
if ($import) {
	print '<details><summary>'.$langs->trans('PVImport').'</summary><p>'.$langs->trans('PVImportHelp').'</p>';
	print '<input type="file" id="pvlocal" accept=".json"><select id="pvchoice" class="flat minwidth200"></select>';
	print '<button type="button" class="button" id="pvapply">'.$langs->trans('PVFill').'</button>';
	print '<p id="pvstatus" role="status" data-error="'.dol_escape_htmltag($langs->transnoentities('PVImportError')).'" data-ok="'.dol_escape_htmltag($langs->transnoentities('PVImportOK')).'"></p></details>';
}
print load_fiche_titre(PvConsuelForm::MODELS[$model]);
print '<div class="warning">'.$langs->trans('PVReview').'</div>';
print '<table class="border centpercent">';
$rules = PvConsuelForm::dependencies($def['placements']);
$keys = array_unique(array_merge(array('raccordement','tableau_type','cas_raccordement'), array_keys($def['fields'])));
foreach ($keys as $key) {
	$options = $def['fields'][$key];
	$value = $values[$key] ?? '';
	$name = 'pv_'.$key;
	print '<tr class="oddeven" data-field="'.$key.'" data-when="'.dol_escape_htmltag(json_encode($rules[$key] ?? array(), JSON_THROW_ON_ERROR)).'"><td class="titlefield">'.$langs->trans('PVQ'.$key).'</td><td>';
	if ($options) {
		$labels = array(''=>'');
		foreach ($options as $option) {
			$labels[$option] = $langs->trans($key === 'protection_pv_mode' && $option === 'local' ? 'PVDedicated' : 'PVO'.$option);
		}
		print Form::selectarray($name, $labels, $value, 0, 0, 0, '', 0, 0, 0, '', 'minwidth200');
		if ($key === 'cas_raccordement') {
			print '<details'.(!empty($values['exception_case']) || !empty($values['exception_reason']) ? ' open' : '').'><summary>'.$langs->trans('PVException').'</summary>';
			print '<p>'.$langs->trans('PVExceptionHelp').'</p>';
			print Form::selectarray('exception_case', array(''=>'', 'cas3'=>$langs->trans('PVOcas3'), 'cas4'=>$langs->trans('PVOcas4')), $values['exception_case'] ?? '');
			print ' <label>'.$langs->trans('PVReason').' <input class="flat minwidth200" name="exception_reason" maxlength="160" value="'.dol_escape_htmltag($values['exception_reason'] ?? '').'"></label></details>';
		}
	} elseif ($key === 'date_ref') {
		$time = preg_match('~^(\d\d)/(\d\d)/(\d{4})$~D', $value, $parts) ? dol_mktime(12, 0, 0, (int) $parts[2], (int) $parts[1], (int) $parts[3]) : '';
		print $form->selectDate($time, $name, 0, 0, 1, 'pvworksheet');
	} else {
		print '<input type="text" class="flat minwidth200 maxwidthonsmartphone" name="'.$name.'" maxlength="160" value="'.dol_escape_htmltag($value).'">';
	}
	if (isset($source->values[$key]) && $source->values[$key] !== '' && $source->values[$key] !== $value) {
		print ' <span class="opacitymedium">'.$langs->trans('PVSource').' '.dol_escape_htmltag($source->values[$key]).'</span>';
	}
	print '</td></tr>';
}
print '</table><input type="hidden" name="complete" value="1"><div class="center">';
if ($write && !$protected) {
	print '<button type="submit" class="button" name="action" value="save">'.$langs->trans('PVSave').'</button>';
}
if ($canDownload) {
	print '<button class="button" type="submit" name="action" value="download">'.$langs->trans('PVDownload').'</button>';
} elseif ($export && !$locked) {
	print '<p class="warning">'.$langs->trans('PVSetupNeeded').'</p>';
}
print '</div>'.($locked ? '</fieldset>' : '').'</form>';
