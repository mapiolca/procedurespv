<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'library');
require __DIR__.'/bootstrap.inc.php';
if (!$user->hasRight('procedurespv','consuel','write')) {
	accessforbidden();
}
$library = new PvConsuelLibrary($db, $user);
$url = $root.'library.php';
$types = array();
foreach (PvConsuelLibrary::TYPES as $key=>$family) {
	$types[$key] = $langs->trans('PVF'.$family);
}
$action = GETPOST('action', 'aZ09');
if ($action) {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))
		|| GETPOSTINT('entitycheck',2) !== (int) $conf->entity) {
		accessforbidden();
	}
	if ($action === 'export' && $user->hasRight('procedurespv','consuel','export')) {
		header('Cache-Control: private, no-store');
		header('Content-Type: application/json');
		header('Content-Disposition: attachment; filename="materiel_consuel.json"');
		$items = array_filter($library->entries(), static fn($item)=>isset($types[$item['type']]));
		echo json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
		exit;
	}
	try {
		if ($action === 'forget') {
			$library->forget(GETPOSTINT('item',2));
		} elseif ($action === 'store' && GETPOST('kind','aZ09',2) === 'installer') {
			$specs = array();
			foreach (PvConsuelLibrary::INSTALLER as $name) {
				$specs[$name] = GETPOST('spec_'.$name,'alphanohtml',2);
			}
			$library->store(array(array('type'=>'installer', 'specs'=>$specs)));
		} else {
			accessforbidden();
		}
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		header('Location: '.$url);
		exit;
	} catch (Throwable $e) {
		setEventMessages($langs->trans('PVInvalid'), null, 'errors');
	}
}
$entries = $library->entries();
$legacy = array_filter($entries, static fn($item)=>isset($types[$item['type']]));
$installer = array();
foreach ($entries as $entry) {
	if ($entry['type'] === 'installer') {
		$installer = $entry['specs'];
	}
}
llxHeader('', $langs->trans('PVLibrary'));
$buttons = dolGetButtonTitle($langs->trans('PVConsuelList'), '', 'fa fa-bars imgforviewmode', $root.'list.php')
	.dolGetButtonTitleSeparator().dolGetButtonTitle($langs->trans('PVNewConsuel'), '', 'fa fa-plus-circle', $root.'blank.php');
print load_fiche_titre($langs->trans('PVLibrary'), $buttons, 'fa-solar-panel');
if (PvConsuelProducts::allowed($user)) {
	require __DIR__.'/tpl/products.tpl.php';
} else {
	print '<p class="opacitymedium">'.$langs->trans('PVProductAccess').'</p>';
}
$start = '<form method="post" action="'.$url.'"><input type="hidden" name="token" value="'.newToken().'">'
	.'<input type="hidden" name="entitycheck" value="'.(int) $conf->entity.'">';
$save = '<button class="button" name="action" value="store">'.$langs->trans('Save').'</button></form>';
$input = static fn($name,$value)=>'<input class="flat minwidth100" name="'.$name.'" maxlength="160" value="'.dol_escape_htmltag($value).'">';
print load_fiche_titre($langs->trans('PVInstaller'));
print $start.'<input type="hidden" name="kind" value="installer">';
foreach (PvConsuelLibrary::INSTALLER as $key) {
	print ' <label>'.$langs->trans('PVQ'.$key).' '.$input('spec_'.$key,$installer[$key] ?? '').'</label> ';
}
print $save;
if ($legacy) {
	print '<details><summary>'.$langs->trans('PVLegacyProducts').' ('.count($legacy).')</summary>';
	print '<p>'.$langs->trans('PVLegacyHelp').'</p>';
	if ($user->hasRight('procedurespv','consuel','export')) {
		print $start.'<button name="action" value="export" class="button">'.$langs->trans('PVExportCatalog').'</button></form>';
	}
	print '<table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Product').'</th>';
	print '<th>'.$langs->trans('PVData').'</th><th></th></tr>';
	foreach ($legacy as $id=>$item) {
		$data = array();
		foreach ($item['specs'] as $name=>$value) {
			$data[] = $name.' = '.$value;
		}
		print '<tr class="oddeven"><td>'.$types[$item['type']].' · '.dol_escape_htmltag($item['nom']).'</td>';
		print '<td>'.dol_escape_htmltag(implode(' · ', $data)).'</td><td class="right">'.$start.'<input type="hidden" name="item" value="'.$id.'">';
		print '<button name="action" class="button" value="forget">'.$langs->trans('Delete').'</button></form></td></tr>';
	}
	print '</table></details>';
}
llxFooter();
$db->close();
