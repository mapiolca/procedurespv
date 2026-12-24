<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** FormFile resolves procedurespv:consuel to this model catalog. */
class ModelePDFConsuel
{
	public static function liste_modeles($db): array
	{
		global $object, $langs;
		if (!($object instanceof Consuel)) {
			return array();
		}
		$models = array('form'=>PvConsuelForm::MODELS[$object->form_code].' PDF');
		if ($object->fk_project) {
			$models['diagram'] = $langs->trans('PVDiagramLink');
			$models['zip'] = $langs->trans('PVPackage').' ZIP';
		}
		return $models;
	}
}
