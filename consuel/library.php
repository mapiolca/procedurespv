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
		} elseif ($action === 'import') {
			if (!$user->hasRight('procedurespv','consuel','import')) {
				accessforbidden();
			}
			$file = $_FILES['catalogue'] ?? array();
			if (($file['error'] ?? -1) !== UPLOAD_ERR_OK || $file['size'] > 2097152 || !is_uploaded_file($file['tmp_name'])) {
				throw new RuntimeException('PVImportError');
			}
			$items = json_decode(file_get_contents($file['tmp_name']), true, 6, JSON_THROW_ON_ERROR);
			if (!is_array($items) || !isset($items[0])) {
				throw new RuntimeException('PVImportError');
			}
			foreach ($items as $item) {
				if (!is_array($item) || !is_string($item['type'] ?? null) || !isset($types[$item['type']])) {
					throw new RuntimeException('PVImportError');
				}
			}
			$library->store($items);
		} elseif ($action === 'store') {
			$specs = array();
			foreach (array_merge(array_keys(PvConsuelLibrary::NUMBERS + PvConsuelLibrary::ENUMS), PvConsuelLibrary::INSTALLER, array('zip')) as $name) {
				$specs[$name] = GETPOST('spec_'.$name,'alphanohtml',2);
			}
			$library->store(array(array('type'=>GETPOST('kind','aZ09',2), 'nom'=>GETPOST('nom','alphanohtml',2), 'specs'=>$specs)));
		} else {
			accessforbidden();
		}
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		header('Location: '.$url);
		exit;
	} catch (Throwable $e) {
		setEventMessages($langs->trans($action === 'import' ? 'PVImportError' : 'PVInvalid'), null, 'errors');
	}
}
$entries = $library->entries();
$edit = $entries[GETPOSTINT('edit')] ?? array();
$installer = array();
foreach ($entries as $entry) {
	if ($entry['type'] === 'installer') {
		$installer = $entry['specs'];
	}
}
llxHeader('', $langs->trans('PVLibrary'));
print load_fiche_titre($langs->trans('PVLibrary'), '', 'fa-solar-panel');
print pvConsuelToolbar();
print '<p>'.$langs->trans('PVLibraryHelp').'</p>';
$start = '<form method="post" enctype="multipart/form-data" action="'.$url.'"><input type="hidden" name="token" value="'.newToken().'">'
	.'<input type="hidden" name="entitycheck" value="'.(int) $conf->entity.'">';
$save = '<button class="button" name="action" value="store">'.$langs->trans('Save').'</button></form>';
$input = static fn($name,$value)=>'<input class="flat minwidth100" name="'.$name.'" maxlength="160" value="'.dol_escape_htmltag($value).'">';
print load_fiche_titre($langs->trans('PVInstaller'));
print $start.'<input type="hidden" name="kind" value="installer">';
foreach (PvConsuelLibrary::INSTALLER as $key) {
	print ' <label>'.$langs->trans('PVQ'.$key).' '.$input('spec_'.$key,$installer[$key] ?? '').'</label> ';
}
print $save;
print load_fiche_titre($langs->trans('PVMaterial'));
print $start.Form::selectarray('kind', $types, $edit['type'] ?? 'panneau').' <label>'.$langs->trans('PVQmarque_modele').' '.$input('nom', $edit['nom'] ?? '').'</label>';
print '<table class="border centpercent">';
foreach (PvConsuelLibrary::ENUMS + PvConsuelLibrary::NUMBERS as $key=>$options) {
	$value = $edit['specs'][$key] ?? '';
	$title = is_array($options) ? $langs->trans('PVSpec'.$key) : ($key === 'nb_sous_ensembles' ? $langs->trans($options) : $options);
	print '<tr class="oddeven"><td class="titlefield">'.$title.'</td><td>';
	if (is_array($options)) {
		$labels = array(''=>'');
		foreach ($options as $option) {
			$labels[$option] = $langs->trans('PVO'.$option);
		}
		print Form::selectarray('spec_'.$key, $labels, $value);
	} else {
		print $input('spec_'.$key, $value);
	}
	print '</td></tr>';
}
print '</table>'.$save;
if ($user->hasRight('procedurespv','consuel','import')) {
	print $start.'<input type="file" name="catalogue" accept=".json" required><button class="button" name="action" value="import">'.$langs->trans('PVImportCatalog').'</button></form>';
}
if ($user->hasRight('procedurespv','consuel','export')) {
	print $start.'<button name="action" value="export" class="button">'.$langs->trans('PVExportCatalog').'</button></form>';
}
print load_fiche_titre($langs->trans('PVQcommune'));
print $start.'<input type="hidden" name="kind" value="town"><label>'.$langs->trans('PVQcode_postal').' '.$input('spec_zip','').'</label> <label>'.$langs->trans('PVQcommune').' '.$input('nom','').'</label>'.$save;
print '<table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('PVData').'</th><th></th></tr>';
foreach ($entries as $id=>$item) {
	$type = $item['type'];
	if ($type === 'installer') {
		continue;
	}
	print '<tr class="oddeven"><td>'.($types[$type] ?? $langs->trans('PVQcommune')).'</td><td>'.dol_escape_htmltag($item['nom']).'</td><td>';
	$data = array();
	foreach ($item['specs'] as $name=>$value) {
		$data[] = $name.' = '.$value;
	}
	print dol_escape_htmltag(implode(' · ', $data)).'</td><td>'.$start.'<input type="hidden" name="item" value="'.$id.'">';
	if (isset($types[$type])) {
		print '<a href="'.$url.'?edit='.$id.'">'.$langs->trans('Modify').'</a> ';
	}
	print '<button name="action" class="button" value="forget">'.$langs->trans('Delete').'</button></form></td></tr>';
}
print '</table>';
llxFooter();
$db->close();
