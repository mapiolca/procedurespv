<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'card');
require __DIR__.'/bootstrap.inc.php';
$write = Consuel::allowed($project, $user, true);
$missing = array_diff($saved['files'], array_keys($source->files));
if (GETPOST('action','aZ09') === 'transition') {
	if (!$write || $_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))
		|| !ctype_digit(GETPOST('next','alphanohtml',2)) || GETPOSTINT('entitycheck',2) !== $object->entity) {
		accessforbidden();
	}
	try {
		$next = GETPOSTINT('next',2);
		if ($missing && in_array($next, array(Consuel::READY,Consuel::SUBMITTED), true)) {
			throw new RuntimeException('PVProtected');
		}
		$object->transition($project, $user, GETPOSTINT('revision',2), $next, GETPOST('note','alphanohtml',2));
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
	} catch (Throwable $e) {
		$msg = $e->getMessage();
		setEventMessages($langs->trans(in_array($msg, array('PVInvalid','PVConflict','PVRequired','PVProtected','PVDatabase'), true) ? $msg : 'PVFailure'), null, 'errors');
	}
	header('Location: '.$card);
	exit;
}
llxHeader('', $object->ref);
print load_fiche_titre($langs->trans('PVConsuel').' '.$object->ref, '<a href="'.$root.'list.php">'.$langs->trans('PVDossiers').'</a>', $object->picto);
print '<table class="border centpercent"><tr><td class="titlefield">'.$langs->trans('Status').'</td><td>'.$object->getLibStatut(5).' &nbsp; '.$langs->trans('PVRevision',$object->revision).'</td></tr>';
print '<tr><td>'.$langs->trans('Project').'</td><td>'.$project->getNomUrl(1).'</td></tr>';
if ($object->fk_plant) {
	print '<tr><td>'.$langs->trans('PVPlant').'</td><td>'.$plants[$object->fk_plant]->getNomUrl(1).'</td></tr>';
}
$object->fetchObjectLinked(null, '', null, '', 'OR', 1, 'sourcetype', 0);
$links = array();
foreach ($source->commercial as $doc) {
	if (in_array($doc['id'], $object->linkedObjectsIds[$doc['type']] ?? array())) {
		$links[] = '<a href="'.$doc['url'].'">'.dol_escape_htmltag($doc['ref']).'</a>';
	}
}
print '<tr><td>'.$langs->trans('PVCommercial').'</td><td>'.(implode(' · ', $links) ?: '—').'</td></tr>';
$answers = $saved['values'];
$case = $answers['exception_case'] ?? $answers['cas_raccordement'] ?? '';
print '<tr><td>'.$langs->trans('PVModel').'</td><td><a href="'.dol_escape_htmltag($worksheet).'">'.PvConsuelForm::MODELS[$object->form_code].'</a>'
	.($case ? ' · '.$langs->trans('PVO'.$case) : '').'</td></tr>';
print '<tr><td>'.$langs->trans('PVGenerated').'</td><td>'.pvConsuelFiles($object).'</td></tr>';
$names = array();
foreach ($saved['files'] as $key) {
	if (isset($source->files[$key])) {
		$names[] = dol_escape_htmltag($source->files[$key]['name']);
	}
}
print '<tr><td>'.$langs->trans('PVFiles').'</td><td>'.(implode('<br>', $names) ?: '—').'</td></tr></table>';
if ($missing) {
	print '<div class="warning">'.$langs->trans('PVProtected').'</div>';
}
print '<p>'.$langs->trans('PVInternal').'</p>';
if ($write && $object->nextStatuses()) {
	$options = array(''=>'');
	foreach ($object->nextStatuses() as $key) {
		$options[$key] = $langs->trans(Consuel::LABELS[$key]);
	}
	print '<form method="post" action="'.$card.'"><input type="hidden" name="token" value="'.newToken().'">'
		.'<input type="hidden" name="action" value="transition"><input type="hidden" name="entitycheck" value="'.$object->entity.'">'
		.'<input type="hidden" name="revision" value="'.$object->revision.'">'
		.Form::selectarray('next', $options, '').' <input class="flat minwidth300" name="note" maxlength="500" placeholder="'.$langs->trans('PVNote').'">'
		.' <button class="button">'.$langs->trans('PVChangeStatus').'</button></form>';
}
print load_fiche_titre($langs->trans('PVHistory'));
print '<table class="noborder centpercent"><tr class="liste_titre">';
foreach (array('Date','User','Status','PVNote') as $label) {
	print '<th>'.$langs->trans($label).'</th>';
}
print '</tr>';
$res = $db->query('SELECT e.date_event,e.status,e.note,u.login FROM '.MAIN_DB_PREFIX.'pvproc_consuel_event e LEFT JOIN '.MAIN_DB_PREFIX.'user u ON u.rowid=e.fk_user'
	.' WHERE e.fk_consuel='.$id.' AND e.entity='.$object->entity.' ORDER BY e.revision DESC');
if ($res) {
	while ($row = $db->fetch_object($res)) {
		print '<tr class="oddeven"><td>'.dol_print_date($db->jdate($row->date_event),'dayhour').'</td><td>'.dol_escape_htmltag($row->login ?? '').'</td>'
			.'<td>'.$langs->trans(Consuel::LABELS[$row->status]).'</td><td>'.dol_escape_htmltag($row->note).'</td></tr>';
	}
	$db->free($res);
}
print '</table>';
llxFooter();
$db->close();
