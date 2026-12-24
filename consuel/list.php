<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'list');
require __DIR__.'/bootstrap.inc.php';
require_once __DIR__.'/../lib/consuel_list.lib.php';
[$rows, $filters, $years] = pvConsuelListData();
$limit = min(1000, max(1, GETPOSTINT('limit') ?: $conf->liste_limit));
$page = max(0, min(GETPOSTINT('page'), (int) ceil(count($rows) / $limit) - 1));
$paged = array_slice($rows, $page * $limit, $limit);
$query = http_build_query($filters);
$buttons = pvConsuelListButtons($root, $query, false, $user->hasRight('procedurespv','consuel','write'));
$title = $langs->trans('PVConsuelList');
llxHeader('', $title);
print '<form method="get" action="'.$root.'list.php">';
print_barre_liste($title, $page, $root.'list.php', '&'.$query, '', '', '', count($paged), count($rows), 'fa-file-contract', 0, $buttons, '', $limit);
pvConsuelListFilters($root.'list.php', $filters, $years);
print pvConsuelTable($paged);
print '</form>';
llxFooter();
$db->close();
