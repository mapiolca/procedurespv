<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__.'/../class/pvconsuellibrary.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once __DIR__.'/../class/consuel.class.php';
require_once __DIR__.'/../class/pvconsuelsources.class.php';

/** Apply the same project/third-party policy on every entry point, including hooks. */
function pvConsuelRows(int $projectId = 0, int $plant = 0, int $status = -1, string $search = '', array $list = array()): array
{
	global $db, $user, $langs, $conf;
	$langs->loadLangs(array('procedurespv@procedurespv', 'projects'));
	if (!isModEnabled('procedurespv') || !isModEnabled('powerplantpv') || !isModEnabled('project') || !empty($user->socid) || !$user->hasRight('procedurespv','consuel','read')) {
		return array();
	}
	$table = MAIN_DB_PREFIX.'pvproc_project_form';
	$extra = $join = $where = '';
	$order = ' ORDER BY c.rowid DESC';
	if ($list) {
		[$table, $extra, $where, $order] = pvConsuelListSql($list['filters'], $list['sortfield'], $list['sortorder'], $list['details']);
		$join = ' LEFT JOIN '.MAIN_DB_PREFIX.'projet pr ON pr.rowid=f.fk_project AND pr.entity=c.entity';
	}
	$sql = 'SELECT c.rowid, c.entity, c.ref, c.status, c.date_creation, c.fk_user_creat, f.fk_project, f.fk_plant, f.form_code, f.revision'
		.$extra.($search !== '' ? ', f.answers' : '').' FROM '.MAIN_DB_PREFIX.'pvproc_consuel c'
		.' INNER JOIN '.$table.' f ON f.rowid=c.rowid AND f.entity=c.entity'.$join
		.' WHERE c.entity='.(int) $conf->entity.($projectId ? ' AND f.fk_project='.$projectId : '')
		.($plant ? ' AND f.fk_plant='.$plant : '').($status >= 0 ? ' AND c.status='.$status : '').$where.$order;
	$res = $db->query($sql);
	if (!$res) {
		setEventMessages($langs->trans('PVDatabase'), null, 'errors');
		return array();
	}
	$rows = $projects = $plants = array();
	while ($row = $db->fetch_object($res)) {
		$id = (int) $row->fk_project;
		if (!$id && ((int) $row->fk_user_creat !== (int) $user->id || !$user->hasRight('procedurespv','consuel','write') || (int) $row->status !== Consuel::DRAFT)) {
			continue;
		}
		if ($id && !isset($projects[$id])) {
			$project = new Project($db);
			$projects[$id] = ($project->fetch($id) > 0 && Consuel::allowed($project, $user)) ? $project : false;
		}
		if ($id && !$projects[$id]) {
			continue;
		}
		if ($id && $row->fk_plant) {
			try {
				$plants[$id] ??= PvConsuelSources::visiblePlants($db, $projects[$id], $user);
			} catch (RuntimeException $e) {
				$plants[$id] = array();
			}
			if (!isset($plants[$id][$row->fk_plant])) {
				continue;
			}
		}
		$item = new Consuel($db);
		$item->setFromRow($row);
		$project = $projects[$id] ?? null;
		if ($search !== '') {
			$answers = json_decode($row->answers, true);
			$text = implode(' ', array($item->ref, PvConsuelForm::MODELS[$item->form_code], $project->ref ?? '', $project->title ?? '',
				$answers['client'] ?? '', $answers['commune'] ?? ''));
			if (mb_stripos($text, $search) === false) {
				continue;
			}
		}
		$entry = array($item, $project, $plants[$id][$item->fk_plant] ?? null);
		if ($list) {
			$entry[] = array('f.client'=>$row->client ?? '', 'f.commune'=>$row->commune ?? '');
		}
		$rows[] = $entry;
	}
	$db->free($res);
	return $rows;
}

function pvConsuelFiles(Consuel $item): string
{
	global $langs, $user;
	if (!$item->fk_project || !$user->hasRight('procedurespv','consuel','export')) {
		return '';
	}
	$url = dol_buildpath('/procedurespv/consuel/file.php', 1).'?id='.$item->id.'&amp;kind=';
	$links = array();
	$draft = Consuel::editable($item->status) || $item->status === Consuel::ABANDONED;
	if ($draft) {
		require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
		static $byEntity = array();
		$active = $byEntity[$item->entity] ??= ModelePDFConsuel::enabled($item->db);
	}
	foreach (array('form'=>PvConsuelForm::MODELS[$item->form_code].' PDF','diagram'=>$langs->trans('PVDiagramLink'),'zip'=>'ZIP') as $kind=>$title) {
		if ($draft && (($kind !== 'diagram' && !isset($active[$item->form_code])) || ($kind !== 'form' && !isset($active['diagram'])))) {
			continue;
		}
		$links[] = '<a href="'.$url.$kind.'">'.$title.'</a>';
	}
	return implode(' &nbsp;·&nbsp; ', $links);
}

/** FormFile::getDocumentsLink only scans ref-prefixed disk files. Use the same
 * dropdown for the protected streams and attachments with arbitrary names. */
function pvConsuelReference(Consuel $item): string
{
	global $user, $langs, $conf;
	$ref = $item->getNomUrl(1);
	if (!$user->hasRight('procedurespv','consuel','export')) {
		return $ref;
	}
	$root = dol_buildpath('/procedurespv/consuel/', 1);
	$label = dol_escape_htmltag($langs->transnoentities('PVAttached').' '.$item->ref);
	$card = $root.'card.php?id='.(int) $item->id.'&amp;view=documents';
	$icon = img_picto('', 'listlight', '', 0, 0, 0, '', 'valignmiddle');
	$link = '<a data-ajax="false" href="'.$card.'" aria-label="'.$label.'">'.$icon.'</a>';
	if (empty($conf->use_javascript_ajax)) {
		return $ref.' '.$link;
	}
	$url = $root.'file.php?id='.(int) $item->id.'&amp;kind=menu&amp;lang='.urlencode($langs->getDefaultLang());
	return $ref.'<dl class="dropdown inline-block pvconsuel-documents" data-url="'.$url.'"><dt>'.$link.'</dt>'
		.'<dd><div class="multichoicedoc"><ul class="ulselectedfields selectedfieldsleft" aria-live="polite">'
		.'<li><a href="'.$card.'">'.$langs->trans('PVAttached').'</a></li></ul></div></dd></dl>';
}

function pvConsuelDocumentScript(): string
{
	global $conf, $user;
	static $loaded = false;
	if ($loaded || empty($conf->use_javascript_ajax) || !$user->hasRight('procedurespv','consuel','export')) {
		return '';
	}
	$loaded = true;
	return '<script nonce="'.getNonce().'" src="'.dol_buildpath('/procedurespv/js/consuel-documents.js', 1).'" defer></script>';
}

function pvConsuelTable(array $rows): string
{
	global $langs;
	$out = '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre">';
	foreach (array('Ref','Project','PVModel','Status') as $label) {
		$out .= '<th>'.$langs->trans($label).'</th>';
	}
	$out .= '</tr>';
	foreach ($rows as [$item,$project]) {
		$out .= '<tr class="oddeven"><td class="nowraponall">'.pvConsuelReference($item).'</td><td>'.($project ? $project->getNomUrl(1) : $langs->trans('PVUnlinked')).'</td>'
			.'<td>'.PvConsuelForm::MODELS[$item->form_code].'</td><td>'.$item->getLibStatut(5).'</td></tr>';
	}
	if (!$rows) {
		$out .= '<tr><td class="opacitymedium" colspan="4">'.$langs->trans('None').'</td></tr>';
	}
	return $out.'</table></div>'.($rows ? pvConsuelDocumentScript() : '');
}

function pvConsuelPosted(string $model, ?array &$submitted = null): array
{
	$values = array();
	foreach (PvConsuelForm::definition($model)['fields'] as $key=>$options) {
		$values[$key] = GETPOST('pv_'.$key, 'alphanohtml', 2);
	}
	$values['exception_case'] = GETPOST('exception_case', 'aZ09', 2);
	$values['exception_reason'] = GETPOST('exception_reason', 'alphanohtml', 2);
	$d = GETPOSTINT('pv_date_refday', 2);
	$m = GETPOSTINT('pv_date_refmonth', 2);
	$y = GETPOSTINT('pv_date_refyear', 2);
	$values['date_ref'] = ($d || $m || $y) ? sprintf('%02d/%02d/%04d', $d, $m, $y) : '';
	foreach (PvConsuelForm::PANEL as $name) {
		$values[$name] = GETPOST('pv_'.$name, 'alphanohtml', 2);
	}
	$submitted = $values;
	return PvConsuelForm::validate($model, $values);
}

function pvConsuelToolbar(): string
{
	global $langs, $user;
	$root = dol_buildpath('/procedurespv/consuel/', 1);
	$html = '<div class="tabsAction">';
	if ($user->hasRight('procedurespv','consuel','write')) {
		$html .= '<a class="butAction" href="'.$root.'blank.php">'.$langs->trans('PVNew').'</a>';
		$html .= '<a class="butAction" href="'.$root.'library.php">'.$langs->trans('PVLibrary').'</a>';
	}
	return $html.'<a class="butAction" href="'.$root.'list.php">'.$langs->trans('PVDossiers').'</a></div>';
}

/** Suggestions are optional. A saved worksheet remains usable if preferences are unavailable. */
function pvConsuelPreferences(?array $values = null): array
{
	global $db, $user, $langs;
	if (!$user->hasRight('procedurespv','consuel','write')) {
		return array();
	}
	try {
		$library = new PvConsuelLibrary($db, $user);
		if ($values === null) {
			return array_filter($library->entries(), static fn($item)=>in_array($item['type'], array('town','installer'), true));
		}
		$library->learnTown($values);
	} catch (Throwable $e) {
		setEventMessages($langs->trans('PVLibraryError'), null, 'warnings');
	}
	return array();
}

function pvConsuelWorksheetUrl(Consuel $item): string
{
	if (!$item->fk_project) {
		return dol_buildpath('/procedurespv/consuel/blank.php', 1).'?id='.$item->id;
	}
	return dol_buildpath('/procedurespv/project/consuel.php', 1).'?id='.$item->fk_project.'&plant='.$item->fk_plant.'&model='.$item->form_code.'&fromconsuel=1';
}

/** Standard Dolibarr tabs and banner shared by linked and private worksheets. */
function pvConsuelBanner(Consuel $item, string $active, ?Project $project, array $saved, int $version = 0): void
{
	global $conf, $langs;
	$root = dol_buildpath('/procedurespv/consuel/', 1);
	$card = $root.'card.php?id='.$item->id;
	$head = array(
		array($card, $langs->trans('PVConsuel'), 'card'),
		array($card.'&view=contacts', $langs->trans('PVContacts'), 'contacts'),
		array(pvConsuelWorksheetUrl($item), $langs->trans('PVWorksheet'), 'worksheet'),
		array($card.'&view=documents', $langs->trans('PVAttached'), 'documents'),
		array($card.'&view=agenda', $langs->trans('PVAgenda'), 'agenda'),
		array($card.'&view=history', $langs->trans('PVHistory'), 'history'),
	);
	$h = count($head);
	complete_head_from_modules($conf, $langs, $item, $head, $h, 'procedurespv_consuel');
	complete_head_from_modules($conf, $langs, $item, $head, $h, 'procedurespv_consuel', 'remove');
	print dol_get_fiche_head($head, $active, $langs->trans('PVConsuel'), -1, $item->picto);
	$back = '<a href="'.$root.'list.php?mainmenu=powerplantpv&amp;leftmenu=pvconsuel_list">'.$langs->trans('BackToList').'</a>';
	$more = '<div class="refidno">'.PvConsuelForm::MODELS[$item->form_code];
	$displayVersion = $version ?: ($saved['validated_version'] ?? 0);
	if ($displayVersion) {
		$more .= ' &nbsp;·&nbsp; '.$langs->trans('PVVersion', $displayVersion);
	}
	$more .= '<br>'.($project ? $project->getNomUrl(1) : $langs->trans('PVUnlinked'));
	if (!empty($saved['values']['client'])) {
		$more .= ' &nbsp;·&nbsp; '.dol_escape_htmltag($saved['values']['client']);
	}
	$more .= '</div>';
	$param = in_array($active, array('contacts','documents','agenda','history'), true) ? '&view='.$active : '';
	dol_banner_tab($item, 'id', $back, ($version || $active === 'worksheet') ? 0 : 1, 'rowid', 'ref', $more, $param);
	print '<div class="underbanner clearboth"></div>';
}

/** One private subdirectory per reference. The parent also holds the form backgrounds. */
function pvConsuelAttachmentDir(Consuel $item, bool $create = false): string
{
	global $conf;
	if ($item->entity !== (int) $conf->entity || $item->id <= 0) {
		throw new RuntimeException('PVDirectory');
	}
	$dir = PvConsuelForm::directory($create).'/'.$item->documentKey();
	if ($create && !is_dir($dir) && dol_mkdir($dir) < 0) {
		throw new RuntimeException('PVDirectory');
	}
	if (is_link($dir)) {
		throw new RuntimeException('PVDirectory');
	}
	return $dir;
}

function pvConsuelUpload(Consuel $item, array $file): void
{
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	$limits = getMaxFileSizeArray();
	$max = (int) $limits['maxmin'] * 1024;
	if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
		|| ($max && $file['size'] > $max) || !preg_match('/^(.+)\.pdf$/iD', $file['name'], $matches)
		|| file_get_contents($file['tmp_name'], false, null, 0, 5) !== '%PDF-') {
		throw new RuntimeException('PVAttachmentError');
	}
	$stem = trim(preg_replace('/[^a-zA-Z0-9_-]+/', '_', dol_string_unaccent($matches[1])), '_');
	$dir = pvConsuelAttachmentDir($item, true);
	if (!$stem || strlen($stem) > 160 || dol_move_uploaded_file($file['tmp_name'], $dir.'/'.$stem.'.pdf', 0, 0, 0, 0, 'userfile', $dir) !== 1) {
		throw new RuntimeException('PVAttachmentError');
	}
}

function pvConsuelYears(array $rows): array
{
	global $langs;
	$years = array();
	foreach ($rows as [$item]) {
		$year = dol_print_date($item->date_creation, '%Y');
		$years[$year] = $year;
	}
	krsort($years);
	return array(0=>$langs->trans('All')) + $years;
}

/** Confirmation forms use multipart POST so no correction text or attachment enters the URL. */
function pvConsuelProof(array $file): array
{
	if (!$file || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
		return array();
	}
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	$limits = getMaxFileSizeArray();
	$max = (int) $limits['maxmin'] * 1024;
	if (!getDolGlobalString('MAIN_UPLOAD_DOC') || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
		|| $file['size'] > 5242880 || ($max && $file['size'] > $max) || !preg_match('/\.(pdf|jpe?g|png)$/iD', $file['name'], $match)) {
		throw new RuntimeException('PVProofError');
	}
	$ext = strtolower($match[1]);
	$fileType = $ext === 'pdf' ? file_get_contents($file['tmp_name'], false, null, 0, 5) === '%PDF-'
		: (@getimagesize($file['tmp_name'])[2] ?? 0) === ($ext === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG);
	if (!$fileType) {
		throw new RuntimeException('PVProofError');
	}
	$dir = PvConsuelForm::directory(true);
	$path = $dir.'/'.bin2hex(random_bytes(16)).'.'.$ext;
	try {
		if (dol_move_uploaded_file($file['tmp_name'], $path, 0, 0, 0, 0, 'proof', $dir) !== 1 || !($bytes = file_get_contents($path))) {
			throw new RuntimeException('PVProofError');
		}
		$name = mb_substr(dol_sanitizeFileName(pathinfo($file['name'], PATHINFO_FILENAME)), 0, 155);
		return array('name'=>($name ?: 'Consuel').'.'.$ext, 'bytes'=>$bytes);
	} finally {
		if (is_file($path)) {
			unlink($path);
		}
	}
}

/** Primary actions are intentionally ordered. Historic refusal/abandonment stay secondary. */
function pvConsuelActions(Consuel $item): array
{
	$actions = array(
		'validate'=>array(Consuel::READY,'PVValidate'),
		'modify'=>array($item->status === Consuel::CORRECTED ? Consuel::CHANGES : Consuel::DRAFT,'Modify'),
		'deposit'=>array(Consuel::SUBMITTED,'PVDeposit'),
		'correct'=>array(Consuel::CHANGES,'PVCorrect'),
		'finishcorrection'=>array(Consuel::CORRECTED,'PVFinishCorrection'),
		'close'=>array(Consuel::VISA,'PVClose'),
		'refuse'=>array(Consuel::REFUSED,'PVRefuse'),
		'abandon'=>array(Consuel::ABANDONED,'PVAbandon'),
	);
	if ($item->status === Consuel::CORRECTED) {
		unset($actions['correct']);
	}
	return array_filter($actions, static fn($action)=>in_array($action[0], $item->nextStatuses(), true));
}

function pvConsuelVersionLink(int $id, int $number, string $kind, string $title): string
{
	$url = dol_buildpath('/procedurespv/consuel/file.php', 1).'?id='.$id.'&amp;version='.$number.'&amp;kind='.$kind;
	return '<a class="inline-block nowraponall" href="'.$url.'" aria-label="'.dol_escape_htmltag($title).'" title="'.dol_escape_htmltag($title).'">'.img_picto($title, $kind === 'zip' ? 'fa-file-archive' : 'file', 'class="pictofixedwidth"')
		.($kind === 'proof' ? '' : dol_escape_htmltag($title)).'</a>';
}

function pvConsuelProductUrl(int $id): string
{
	return dol_buildpath('/powerplantpv/product_detailedcaracteristics.php', 1).'?id='.$id;
}

function pvConsuelProductDetails(array $line): string
{
	global $langs;
	$summary = dol_escape_htmltag(implode(' · ', PvConsuelProducts::details($line['specs'], $langs)));
	$missing = PvConsuelProducts::missing($line, $langs);
	if ($missing !== '') {
		$summary .= ($summary ? '<br>' : '').'<span class="opacitymedium">'.img_warning().' '.dol_escape_htmltag($missing).'</span>';
	}
	return $summary;
}
