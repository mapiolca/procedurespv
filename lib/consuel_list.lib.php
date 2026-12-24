<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Dolibarr moved statistics into the view selector in the 24 series. */
function pvConsuelStatsInList(string $version = DOL_VERSION): bool
{
	return (int) $version >= 24;
}

function pvConsuelListButtons(string $root, string $query, bool $stats, bool $write, string $version = DOL_VERSION): string
{
	global $langs;
	$modern = pvConsuelStatsInList($version);
	$buttons = '';
	if ($modern) {
		$options = array('morecss'=>'reposition');
		$buttons .= dolGetButtonTitle($langs->trans('ViewList'), '', 'fa fa-bars imgforviewmode', $root.'list.php?'.$query, '', $stats ? 1 : 2, $options);
		$buttons .= dolGetButtonTitle($langs->trans('Statistics'), '', 'fa fa-chart-bar imgforviewmode', $root.'stats.php?'.$query, '', $stats ? 2 : 1, $options);
	}
	if ($write && (!$stats || $modern)) {
		$buttons .= $modern ? dolGetButtonTitleSeparator() : '';
		$buttons .= dolGetButtonTitle($langs->trans('PVNewConsuel'), '', 'fa fa-plus-circle', $root.'blank.php');
	}
	return $buttons;
}

/** The SQL keys also identify the user's saved columns. Documents are actions, not a sortable field. */
function pvConsuelListFields(): array
{
	return array(
		'c.ref'=>array('label'=>'Ref', 'checked'=>1, 'filter'=>'search_ref'),
		'pr.ref'=>array('label'=>'Project', 'checked'=>1, 'filter'=>'search_refproject'),
		'f.client'=>array('label'=>'PVQclient', 'checked'=>0, 'filter'=>'search_client'),
		'f.commune'=>array('label'=>'PVQcommune', 'checked'=>0, 'filter'=>'search_town'),
		'f.form_code'=>array('label'=>'PVModel', 'checked'=>1, 'filter'=>'search_model'),
		'c.date_creation'=>array('label'=>'DateCreation', 'checked'=>1, 'filter'=>'search_year', 'css'=>'center '),
		'c.status'=>array('label'=>'Status', 'checked'=>1, 'filter'=>'search_status', 'css'=>'center '),
		'documents'=>array('label'=>'PVGenerated', 'checked'=>1),
	);
}

function pvConsuelListSort(string $field, string $order): array
{
	$fields = pvConsuelListFields();
	return array(isset($fields[$field]['filter']) ? $field : 'c.date_creation', strtoupper($order) === 'ASC' ? 'ASC' : 'DESC');
}

function pvConsuelListFilters(bool $clear): array
{
	if ($clear) {
		return array();
	}
	// Preserve bookmarks created before the column filters were introduced.
	$filters = array();
	foreach (array('search_ref','search_refproject','search_client','search_town','search_all') as $key) {
		$text = trim(GETPOST($key === 'search_all' && !GETPOSTISSET($key) ? 'search' : $key, 'alphanohtml'));
		if ($text !== '') {
			$filters[$key] = $text;
		}
	}
	$status = GETPOST(GETPOSTISSET('search_status') ? 'search_status' : 'status', 'alpha');
	if (isset(Consuel::LABELS[$status])) {
		$filters['search_status'] = (int) $status;
	}
	$model = GETPOST(GETPOSTISSET('search_model') ? 'search_model' : 'model', 'aZ09');
	if (isset(PvConsuelForm::MODELS[$model])) {
		$filters['search_model'] = $model;
	}
	$year = GETPOSTINT(GETPOSTISSET('search_year') ? 'search_year' : 'year');
	if ($year > 0) {
		$filters['search_year'] = $year;
	}
	return $filters;
}

/** Use the worksheet's two text values only when the corresponding columns are needed. */
function pvConsuelListSql(array $filters, string $sortfield, string $sortorder, bool $details): array
{
	global $db;
	[$field, $order] = pvConsuelListSort($sortfield, $sortorder);
	$table = MAIN_DB_PREFIX.'pvproc_project_form';
	$details = $details || isset($filters['search_client']) || isset($filters['search_town']) || in_array($field, array('f.client','f.commune'), true);
	if ($details) {
		// JSON_UNQUOTE alone has binary collation. Use the connection's normal text comparison.
		$table = "(SELECT w.*, CAST(CASE WHEN JSON_VALID(w.answers) THEN JSON_UNQUOTE(JSON_EXTRACT(w.answers, '$.client')) END AS CHAR) AS client,"
			." CAST(CASE WHEN JSON_VALID(w.answers) THEN JSON_UNQUOTE(JSON_EXTRACT(w.answers, '$.commune')) END AS CHAR) AS commune FROM ".$table." w)";
	}
	$where = '';
	foreach (array('search_ref'=>'c.ref', 'search_refproject'=>array('pr.ref','pr.title'), 'search_client'=>'f.client', 'search_town'=>'f.commune') as $key=>$columns) {
		if (isset($filters[$key])) {
			$where .= natural_search($columns, $filters[$key]);
		}
	}
	if (isset($filters['search_model'])) {
		$where .= " AND f.form_code='".$db->escape($filters['search_model'])."'";
	}
	// A stable secondary key avoids duplicated or skipped rows at page boundaries.
	return array($table, $details ? ', f.client, f.commune' : '', $where, $db->order($field.',c.rowid', $order.',DESC'));
}

function pvConsuelColumnFilter(string $name, array $filters, array $years, string $label): string
{
	global $langs;
	$value = $filters[$name] ?? '';
	if ($name === 'search_status') {
		return Form::selectarray($name, Consuel::LABELS, $filters[$name] ?? -1, -1, 0, 0, '', 1, 0, 0, '', 'search_status width100 onrightofpage');
	}
	if ($name === 'search_model') {
		return Form::selectarray($name, PvConsuelForm::MODELS, $value, 1, 0, 0, '', 0, 0, 0, '', 'width100');
	}
	if ($name === 'search_year') {
		return Form::selectarray($name, $years, $value, 0, 0, 0, '', 0, 0, 0, '', 'width75');
	}
	$width = in_array($name, array('search_ref','search_refproject'), true) ? 'maxwidth50' : 'maxwidth100';
	return '<input class="flat '.$width.'" type="text" name="'.$name.'" aria-label="'.dol_escape_htmltag($langs->trans($label)).'" value="'.dol_escape_htmltag($value).'">';
}
