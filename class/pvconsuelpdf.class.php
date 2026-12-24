<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';

/** Keep the most recent pair of generated PDFs private. Attachments are never cached. */
final class PvConsuelPdf
{
	public static function generate(Project $project, PvConsuelSources $source, string $model, array $values, array $roles, Translate $langs): array
	{
		global $db;
		$enabled = ModelePDFConsuel::enabled($db);
		$ready = PvConsuelForm::availability();
		$diagram = isset($enabled['diagram']) ? ModelePDFConsuel::model($db, $enabled['diagram'])->render($model, $values, $langs, $project, $source, $roles) : '';
		$technical = isset($enabled[$model]) && $ready['PVEngine'] && $ready[$model] ? ModelePDFConsuel::model($db, $enabled[$model])->render($model, $values, $langs) : '';
		return array('technical'=>$technical, 'diagram'=>$diagram,
			'sources'=>json_encode(array('products'=>array_keys($source->products), 'commercial'=>array_keys($source->commercial)), JSON_THROW_ON_ERROR));
	}

	public static function requireModels($db, string $code, string $kind): void
	{
		$enabled = ModelePDFConsuel::enabled($db);
		if (($kind !== 'diagram' && !isset($enabled[$code])) || ($kind !== 'form' && !isset($enabled['diagram']))) {
			throw new RuntimeException('PVModelDisabled');
		}
	}

	/** Native generation uses the same visibility rules as the protected download route. */
	public static function write(Consuel $item, ModelePDFConsuel $model, Translate $langs): string
	{
		global $user;
		require_once __DIR__.'/../lib/consuel.lib.php';
		require_once __DIR__.'/pvconsueldraft.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		$db = $item->db;
		$current = new Consuel($db);
		if (!$user->hasRight('procedurespv','consuel','export') || !$user->hasRight('procedurespv','consuel','read') || !empty($user->socid)
			|| !isModEnabled('procedurespv') || !isModEnabled('powerplantpv') || !isModEnabled('project')
			|| (!$user->hasRight('projet','lire') && !$user->hasRight('projet','all','lire'))
			|| $current->fetch($item->id) <= 0 || !isset(ModelePDFConsuel::availableFor($db, $current)[$model->name])) {
			throw new RuntimeException('PVAccess');
		}
		if ($current->revision !== $item->revision) {
			throw new RuntimeException('PVConflict');
		}
		$kind = $model::CODE === 'diagram' ? 'diagram' : 'form';
		$version = 0;
		if (!$current->fk_project) {
			$saved = (new PvConsuelBlank($db, $user))->read($current->id);
			$bytes = $model->render($current->form_code, $saved['values'], $langs);
		} else {
			[$project, $source] = PvConsuelSources::forDossier($current, $user);
			$archive = new PvConsuelVersion($current);
			if (!Consuel::editable($current->status) && $current->status !== Consuel::ABANDONED) {
				$version = (int) array_key_first($archive->versions());
			}
			if ($version) {
				// Validated documents are exact copies, even after the underlying data changes.
				$bytes = $archive->download($version, $kind, array_keys($source->products), array_keys($source->commercial), array_keys($source->files));
			} else {
				$saved = (new PvConsuelDraft($db, $project, $current->fk_plant, $current->form_code))->load();
				$roles = $saved['roles'];
				foreach ($source->products as $pid=>$line) {
					$roles[$pid] ??= $line['family'];
				}
				$cached = self::read($db, $current, $source);
				$bytes = $cached[$kind === 'form' ? 'technical' : 'diagram'] ?? '';
				if (!$bytes) {
					$bytes = $model->render($current->form_code, $saved['values'], $langs, $project, $source, $roles);
				}
			}
		}
		if (!$bytes || $current->fetch($item->id) <= 0 || $current->revision !== $item->revision) {
			throw new RuntimeException('PVConflict');
		}
		// A temporary draft must never be indexed as a validated document.
		$dir = $version ? pvConsuelAttachmentDir($current, true) : PvConsuelForm::directory(true).'/temp';
		if (is_link($dir) || (!is_dir($dir) && dol_mkdir($dir) < 0)) {
			throw new RuntimeException('PVDirectory');
		}
		$tmp = tempnam($dir, 'pdf-');
		if (!$tmp || dirname((string) realpath($tmp)) !== realpath($dir) || file_put_contents($tmp, $bytes) !== strlen($bytes)) {
			if ($tmp) {
				unlink($tmp);
			}
			throw new RuntimeException('PVDirectory');
		}
		if (!$version) {
			return $tmp;
		}
		$path = $dir.'/'.dol_sanitizeFileName($current->ref).'-V'.$version.'.'.$kind.'.pdf';
		try {
			if (is_link($path) || (file_exists($path) && !hash_equals(hash('sha256', $bytes), (string) hash_file('sha256', $path)))) {
				throw new RuntimeException('PVProtected');
			}
			if (!file_exists($path) && !rename($tmp, $path)) {
				throw new RuntimeException('PVDirectory');
			}
			return $path;
		} finally {
			if (is_file($tmp)) {
				unlink($tmp);
			}
		}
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

	/** Check the same source permissions on hover, without fetching PDF contents. */
	public static function read($db, Consuel $item, PvConsuelSources $source, bool $metadataOnly = false): array
	{
		$columns = $metadataOnly ? "technical <> '' AS technical, diagram <> '' AS diagram" : 'technical,diagram';
		$res = $db->query('SELECT sources,'.$columns.' FROM '.MAIN_DB_PREFIX.'pvproc_consuel_pdf'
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
		if ($metadataOnly) {
			return array('technical'=>(bool) $row->technical, 'diagram'=>(bool) $row->diagram);
		}
		return array('technical'=>base64_decode($row->technical, true), 'diagram'=>base64_decode($row->diagram, true));
	}
}
