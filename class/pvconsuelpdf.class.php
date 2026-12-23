<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__.'/../core/modules/procedurespv/doc/pdf_pvconsuel.modules.php';

/** Keep the most recent pair of generated PDFs private. Attachments are never cached. */
final class PvConsuelPdf
{
	public static function generate(Project $project, PvConsuelSources $source, string $model, array $values, array $roles, Translate $langs): array
	{
		$pdf = new pdf_pvconsuel();
		$enabled = PvConsuelForm::availability();
		$diagram = $pdf->diagram($project, $source, $model, $values, $roles, $langs);
		$technical = $enabled['PVEngine'] && $enabled[$model] ? $pdf->technical($model, $values, $langs) : '';
		return array('technical'=>$technical, 'diagram'=>$diagram,
			'sources'=>json_encode(array('products'=>array_keys($source->products), 'commercial'=>array_keys($source->commercial)), JSON_THROW_ON_ERROR));
	}

	/** In the worksheet transaction. Never leave stale output attached to an edited dossier. */
	public static function replace($db, int $entity, int $id, int $revision, array $documents): void
	{
		$table = MAIN_DB_PREFIX.'pvproc_consuel_pdf';
		if (!$db->query('DELETE FROM '.$table.' WHERE fk_consuel='.$id.' AND entity='.$entity)) {
			throw new RuntimeException('PVDatabase');
		}
		if ($documents) {
			$sql = 'INSERT INTO '.$table.' (fk_consuel,entity,revision,date_generation,sources,technical,diagram)'
				.' VALUES ('.$id.','.$entity.','.$revision.",CURRENT_TIMESTAMP,'".$db->escape($documents['sources'])."','"
				.base64_encode($documents['technical'])."','".base64_encode($documents['diagram'])."')";
			if (!$db->query($sql)) {
				throw new RuntimeException('PVDatabase');
			}
		}
	}

	public static function read($db, Consuel $item, PvConsuelSources $source): array
	{
		$res = $db->query('SELECT sources,technical,diagram FROM '.MAIN_DB_PREFIX.'pvproc_consuel_pdf'
			.' WHERE entity='.$item->entity.' AND fk_consuel='.$item->id.' AND revision<='.$item->revision);
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		$row = $db->fetch_object($res);
		$db->free($res);
		if (!$row) {
			return array();
		}
		$required = json_decode($row->sources, true, 4, JSON_THROW_ON_ERROR);
		if (array_diff($required['products'], array_keys($source->products)) || array_diff($required['commercial'], array_keys($source->commercial))) {
			throw new RuntimeException('PVProtected');
		}
		return array('technical'=>base64_decode($row->technical, true), 'diagram'=>base64_decode($row->diagram, true));
	}
}
