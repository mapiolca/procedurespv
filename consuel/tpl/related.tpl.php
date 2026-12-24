<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
// Only display links which still satisfy the project, customer, plant and document permissions.
$object->fetchObjectLinked(null, '', null, '', 'OR', 1, 'sourcetype', 0);
$links = array(array('Project', $project->getNomUrl(1)));
if ($object->fk_plant) {
	$links[] = array('PVPlant', $plants[$object->fk_plant]->getNomUrl(1));
}
$types = array('propal'=>array('Proposal','propal'), 'commande'=>array('Order','order'), 'facture'=>array('Invoice','bill'));
foreach ($source->commercial as $doc) {
	if (isset($types[$doc['type']]) && in_array($doc['id'], $object->linkedObjectsIds[$doc['type']] ?? array())) {
		[$title,$icon] = $types[$doc['type']];
		$links[] = array($title,'<a href="'.$doc['url'].'">'.img_picto('', $icon, 'class="pictofixedwidth"').dol_escape_htmltag($doc['ref']).'</a>');
	}
}
print load_fiche_titre($langs->trans('RelatedObjects'), '', '', 0, '', 'showlinkedobjectblock');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('Ref').'</th></tr>';
foreach ($links as [$title,$link]) {
	print '<tr class="oddeven"><td>'.$langs->trans($title).'</td><td>'.$link.'</td></tr>';
}
print '</table></div>';
