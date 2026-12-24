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

/** Both views use the same accessible dossiers. Only the list is paginated. */
function pvConsuelListData(): array
{
	$filters = array(
		'year'=>GETPOSTINT('year'),
		'status'=>GETPOSTISSET('status') ? GETPOSTINT('status') : -1,
		'model'=>GETPOST('model','aZ09'),
		'search'=>trim(GETPOST('search','alphanohtml')),
	);
	$rows = pvConsuelRows(0, 0, $filters['status'], $filters['search']);
	$years = pvConsuelYears($rows);
	if ($filters['year']) {
		$years[$filters['year']] = $filters['year'];
	}
	$rows = array_filter($rows, static function ($row) use ($filters) {
		return (!$filters['year'] || (int) dol_print_date($row[0]->date_creation, '%Y') === $filters['year'])
			&& (!$filters['model'] || $row[0]->form_code === $filters['model']);
	});
	return array($rows, $filters, $years);
}

function pvConsuelListFilters(string $url, array $filters, array $years): void
{
	global $langs;
	$options = array(-1=>$langs->trans('All'));
	foreach (Consuel::LABELS as $key=>$name) {
		$options[$key] = $langs->trans($name);
	}
	print '<div class="liste_titre center">';
	print '<input class="flat minwidth300" name="search" value="'.dol_escape_htmltag($filters['search']).'" placeholder="'.$langs->trans('PVSearch').'"> ';
	print $langs->trans('Status').' '.Form::selectarray('status', $options, $filters['status']).' ';
	print $langs->trans('PVModel').' '.Form::selectarray('model', array(''=>$langs->trans('All')) + PvConsuelForm::MODELS, $filters['model']).' ';
	print $langs->trans('PVYear').' '.Form::selectarray('year', $years, $filters['year']);
	print ' <button class="button">'.$langs->trans('Search').'</button> <a href="'.$url.'">'.$langs->trans('Reset').'</a></div>';
}
