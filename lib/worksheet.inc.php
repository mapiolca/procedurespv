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
$blankMode = !empty($blankMode);
$locked = $saved['id'] && !Consuel::editable($dossier->status);
if (!empty($inConsuel) && $locked) {
	print '<p>'.$langs->trans('PVLocked').'</p>';
} elseif (empty($inConsuel) && $saved['id']) {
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
print '<form id="pvworksheet" data-url="'.dol_buildpath('/procedurespv/consuel/preview.php',1).'" data-ref="'.$dossier->ref.'" data-number="'.date('Y', $dossier->date_creation).'-'.sprintf('%04d', $dossier->id).'" data-model="'.$model.'" method="post" action="'.$url.'">';
if (!empty($inConsuel) && !$blankMode) {
	print '<input type="hidden" name="fromconsuel" value="1">';
}
print '<input type="hidden" name="token" value="'.newToken().'">';
foreach (array('id'=>$id,'model'=>$model,'revision'=>$saved['revision'],'entitycheck'=>$conf->entity) as $key=>$v) {
	print '<input type="hidden" name="'.$key.'" value="'.dol_escape_htmltag((string) $v).'">';
}
if (!$blankMode) {
	print '<input type="hidden" name="plant" value="'.$plant.'">';
}
if ($locked) {
	print '<fieldset disabled>';
}
if ($blankMode) {
	print '<button hidden name="action" value="save"></button>';
	print '<p>'.$langs->trans('PVLinkHelp').'</p><div class="fichecenter">';
	$formproject = new FormProjets($db);
	print $formproject->select_projects(-1, $target, 'target', 65, 0, 1, 0, 0, 0, 0, '', 1, 0, 'minwidth300');
	if ($plants) {
		$options = array(''=>'');
		foreach ($plants as $pid=>$item) {
			$options[$pid] = $item->ref.' – '.$item->label;
		}
		print ' '.$langs->trans('PVPlant').' '.Form::selectarray('plant', $options, $plant);
	}
	print ' <button class="button" name="action" value="attach">'.$langs->trans('PVAttach').'</button></div>';
} else {
	print '<p>'.dol_escape_htmltag($object->ref.' • '.$source->plantRef.' • PRM / PDL '.$source->prm.' • '.$source->request).' — '.$langs->trans('PVRevision', $saved['revision']).'</p>';
	if ($source->products) {
		print load_fiche_titre($langs->trans('PVInventory'));
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Product').'</th><th>'.$langs->trans('Qty').'</th><th>'.$langs->trans('PVFamily').'</th><th>'.$langs->trans('PVData').'</th></tr>';
		foreach ($source->products as $pid=>$line) {
			$data = pvConsuelProductDetails($line);
			if (isset(PvConsuelProducts::CATEGORIES[$line['category']])) {
				$data .= ' <a href="'.pvConsuelProductUrl($pid).'" target="_blank" rel="noopener">'.img_picto($langs->trans('PVProductDetails'), 'fa-list-alt').'</a>';
			}
			print '<tr class="oddeven"><td>'.$line['product']->getNomUrl(1).' '.dol_escape_htmltag($line['product']->label);
			print ' <a href="'.DOL_URL_ROOT.'/product/document.php?id='.$pid.'" target="_blank" rel="noopener">'.img_picto($langs->trans('Documents'), 'file').'</a></td><td>'.$line['qty'].'</td>';
			print '<td>'.Form::selectarray('role_'.$pid, $families, $roles[$pid]).'</td><td>'.$data.'</td></tr>';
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
}
if ($import) {
	print '<details><summary>'.$langs->trans('PVImport').'</summary><p>'.$langs->trans('PVImportHelp').'</p>';
	print '<input type="file" id="pvlocal" accept=".json"><select id="pvchoice" class="flat minwidth200"></select>';
	print '<button type="button" class="button" id="pvapply">'.$langs->trans('PVFill').'</button>';
	print '<p id="pvstatus" role="status" data-error="'.dol_escape_htmltag($langs->transnoentities('PVImportError')).'" data-ok="'.dol_escape_htmltag($langs->transnoentities('PVImportOK')).'"></p></details>';
}
print load_fiche_titre(PvConsuelForm::MODELS[$model]);
print '<div class="warning">'.$langs->trans('PVReview').'</div>';
$suggestions = $blankMode ? array() : $source->suggestions($model, $roles, $values);
require __DIR__.'/worksheet_tools.inc.php';
print '<table class="border centpercent">';
$sections = array('raccordement'=>'PVConnection', 'installateur'=>'PVSite', 'section_conducteurs'=>'PVInstallation',
	'iscmax'=>'PVArray', 'marque_modele'=>'PVConversion', 'onduleur_type_5a'=>'PVConversion',
	'protection_dc'=>'PVProtection', 'telephone_technique'=>'PVInstaller');
$rules = PvConsuelForm::dependencies($def['placements']);
$keys = array_unique(array_merge(array('raccordement','tableau_type','cas_raccordement'), array_keys($def['fields'])));
foreach ($keys as $key) {
	if (isset($sections[$key])) {
		print '<tr class="liste_titre"><th colspan="2">'.$langs->trans($sections[$key]).'</th></tr>';
	}
	if ($key === 'iscmax') {
		print '<tr class="oddeven pvpanel" data-page="'.($pages[$key] ?? 1).'"><td colspan="2">';
		foreach (PvConsuelForm::PANEL as $name) {
			print '<label>'.$langs->trans('PVQ'.$name).' <input class="flat" size="'.($name === 'panneau_modele' ? 22 : 8).'" maxlength="160" name="pv_'.$name.'" value="'.dol_escape_htmltag($values[$name] ?? '').'"></label>';
		}
		print '<p><output id="pvresult"></output> <button type="button" class="button" id="pvcopy">'.$langs->trans('PVTransfer').'</button></p><span class="opacitymedium">'.$langs->trans('PVSTC').'</span></td></tr>';
	}
	$options = $def['fields'][$key];
	$value = $values[$key] ?? '';
	$name = 'pv_'.$key;
	print '<tr class="oddeven" data-page="'.($pages[$key] ?? 1).'" data-field="'.$key.'" data-when="'.dol_escape_htmltag(json_encode($rules[$key] ?? array(), JSON_THROW_ON_ERROR)).'"><td class="titlefield">'.$langs->trans('PVQ'.$key).'</td><td>';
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
		$location = $write && !$locked && !empty($conf->use_javascript_ajax) && in_array($key, array('commune','code_postal'), true);
		$attrs = $location ? ' id="'.$name.'" autocomplete="off"' : '';
		print '<input type="text" class="flat minwidth200 maxwidthonsmartphone"'.$attrs.' name="'.$name.'" maxlength="160" value="'.dol_escape_htmltag($value).'">';
		if ($location) {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
			$other = $key === 'code_postal' ? 'pv_commune' : 'pv_code_postal';
			print ajax_multiautocompleter($name, array($other), dol_buildpath('/procedurespv/consuel/ziptown.php', 1), 'entitycheck='.(int) $conf->entity);
			if ($key === 'code_postal') {
				print ' <span id="pvzipstatus" role="status" class="opacitymedium" data-empty="'.dol_escape_htmltag($langs->transnoentities('PVZipManual')).'"'
					.' data-choice="'.dol_escape_htmltag($langs->transnoentities('PVZipChoice')).'"></span>';
			}
		}
	}
	if (isset($suggestions[$key]) && $suggestions[$key] !== '' && $suggestions[$key] !== $value) {
		print ' <span class="opacitymedium">'.$langs->trans('PVSource').' '.dol_escape_htmltag($suggestions[$key]).'</span>';
	}
	print '</td></tr>';
}
print '</table></div>';
print '<aside id="pvviewer" hidden>';
for ($n=1; $n <= $def['pages']; $n++) {
	print '<button type="button" data-index="'.$n.'" class="button">'.$langs->trans('Page').' '.$n.'</button>';
}
print '<iframe title="'.$langs->trans('PVPreview').'"></iframe></aside></div>';
print '<input type="hidden" name="complete" value="1"><div class="center">';
if ($write && !$protected) {
	print '<button type="submit" class="button" name="action" value="save">'.$langs->trans($blankMode ? 'Save' : 'PVSave').'</button>';
}
if ($canDownload) {
	print '<button class="button" type="submit" name="action" value="download">'.$langs->trans('PVDownload').'</button>';
} elseif (!$blankMode && $export && !$locked) {
	print '<p class="warning">'.$langs->trans('PVSetupNeeded').'</p>';
}
print '</div>'.($locked ? '</fieldset>' : '').'</form>';
