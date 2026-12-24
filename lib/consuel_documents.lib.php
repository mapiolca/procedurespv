<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** The menu never generates a document. The download route rechecks access and integrity. */
function pvConsuelDocumentKinds(Consuel $item, ?PvConsuelSources $source, array $saved, array $values, int $version): array
{
	if ($version) {
		$snapshot = (new PvConsuelVersion($item))->snapshot($version);
		$kinds = array();
		foreach (array('form','diagram','zip') as $kind) {
			if (isset($snapshot['hashes'][$kind]) && PvConsuelVersion::sourcesAllowed($snapshot, $kind,
				array_keys($source->products), array_keys($source->commercial), array_keys($source->files))) {
				$kinds[] = $kind;
			}
		}
		return $kinds;
	}

	$enabled = ModelePDFConsuel::enabled($item->db);
	try {
		$cached = $source ? PvConsuelPdf::read($item->db, $item, $source, true) : array();
	} catch (RuntimeException $e) {
		if ($e->getMessage() === 'PVProtected') {
			return array();
		}
		throw $e;
	}
	$ready = PvConsuelForm::availability();
	$kinds = array();
	if (isset($enabled[$item->form_code]) && (!empty($cached['technical']) || ($ready['PVEngine'] && $ready[$item->form_code]))) {
		$kinds[] = 'form';
	}
	if ($source && isset($enabled['diagram'])) {
		$kinds[] = 'diagram';
	}
	if (count($kinds) === 2 && $ready['PVZip'] && !array_diff($saved['files'], array_keys($source->files))) {
		try {
			PvConsuelForm::checkComplete($values);
			$kinds[] = 'zip';
		} catch (RuntimeException $e) {
			// A partial draft can still be previewed as PDF.
		}
	}
	return $kinds;
}

/** Mirror FormFile::getDocumentsLink, preserving the native preview policy and MIME pictograms. */
function pvConsuelDocumentActions(string $path, string $label, int $entity, string $stream = ''): string
{
	global $langs, $conf;
	$html = '';
	$label = dol_escape_htmltag($label);
	if (!empty($conf->use_javascript_ajax) && $conf->browser->layout !== 'phone') {
		$preview = getAdvancedPreviewUrl('procedurespv', $path, 1, 'entity='.$entity);
		if ($preview && !empty($preview['url'])) {
			$url = $stream ? $stream.'&attachment=0' : $preview['url'];
			$icon = (int) DOL_VERSION < 23 ? '<i class="fa fa-search-plus paddingright opacitymedium"></i>' : img_picto('', 'search-plus', 'class="paddingright"');
			$html .= '<li><a href="'.dol_escape_htmltag($url).'" class="'.$preview['css'].'" mime="'.$preview['mime'].'" target="'.$preview['target'].'" rel="noopener noreferrer">'
				.$icon.$langs->trans('Preview').' '.$label.'</a></li>';
		}
	}
	$url = $stream ?: DOL_URL_ROOT.'/document.php?modulepart=procedurespv&entity='.$entity.'&file='.urlencode($path);
	$html .= '<li class="nowrap"><a class="pictopreview nowrap" href="'.dol_escape_htmltag($url).'"'
		.(getDolGlobalInt('MAIN_DISABLE_FORCE_SAVEAS') === 2 ? ' target="_blank" rel="noopener noreferrer"' : '').'>'
		.img_mime($path, basename($path)).$langs->trans('Download').' '.$label.'</a></li>';
	return $html;
}

function pvConsuelDocumentMenu(Consuel $item, ?PvConsuelSources $source, array $saved, array $values, int $version): string
{
	global $langs;
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	$html = '';
	$names = array('form'=>PvConsuelForm::MODELS[$item->form_code], 'diagram'=>$langs->transnoentities('PVDiagramLink'), 'zip'=>'ZIP');
	$url = dol_buildpath('/procedurespv/consuel/file.php', 1).'?id='.(int) $item->id.($version ? '&version='.$version : '');
	foreach (pvConsuelDocumentKinds($item, $source, $saved, $values, $version) as $kind) {
		$html .= pvConsuelDocumentActions($kind.($kind === 'zip' ? '.zip' : '.pdf'), $names[$kind], $item->entity, $url.'&kind='.$kind);
	}

	// Only manual uploads. GED copies of the validated PDFs would duplicate the streams.
	try {
		$dir = pvConsuelAttachmentDir($item);
		if (is_dir($dir)) {
			$path = 'consuel-'.$item->entity.'/'.$item->documentKey().'/';
			foreach (dol_dir_list($dir, 'files', 0, '^[A-Za-z0-9_-]+\.pdf$', '', 'name', SORT_ASC) as $file) {
				if (preg_match('/^[A-Za-z0-9_-]+\.pdf$/D', $file['name']) && !is_link($file['fullname']) && is_readable($file['fullname'])) {
					$html .= pvConsuelDocumentActions($path.$file['name'], $file['name'], $item->entity);
				}
			}
		}
	} catch (RuntimeException $e) {
		// The entity may not have a document directory yet.
	}
	return $html ?: '<li class="opacitymedium">'.$langs->trans('None').'</li>';
}
