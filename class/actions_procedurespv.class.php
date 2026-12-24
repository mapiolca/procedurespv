<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__.'/../lib/consuel.lib.php';

class ActionsProceduresPV
{
	public $results = array();
	public $resprints = '';
	public $errors = array();
	private array $rows = array();

	/**
	 * PowerPlantPV 1.12.3 removes entity from the SELECT in single-company
	 * mode, although the document page requires the stored owner for its ACL.
	 * This context is initialized before fetch. Restore only that native field
	 * for this read, without assigning an entity or granting any permissions.
	 */
	public function __construct($db)
	{
		global $object;
		if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'powerplant_document.php' || !($object instanceof PowerPlant)) {
			return;
		}
		if (!function_exists('dolBuildUrl')) {
			require_once __DIR__.'/../lib/powerplant_compat.inc.php';
		}
		if (empty($object->id)) {
			require_once __DIR__.'/pvconsuelsources.class.php';
			PvConsuelSources::includePlantOwner($object);
		}
	}

	public function completeListOfReferent($parameters, &$object, &$action, $hookmanager)
	{
		global $user;
		$this->results = array();
		// JPSun's forecast hook uses a relative include which fails on some
		// alternative document roots. Load its own helper before the profit loop.
		if ($object instanceof Project && class_exists('ActionsJpsun', false)
			&& getDolGlobalInt('JPSUN_PROJECT_SHOW_FORECAST_PROFIT_BOARD')
			&& !function_exists('printForecastProfitBoard') && is_readable(dol_buildpath('/jpsun/lib/jpsun.lib.php', 0))) {
			dol_include_once('/jpsun/lib/jpsun.lib.php');
		}
		if (isModEnabled('powerplantpv') && $object instanceof Project && Consuel::allowed($object, $user)) {
			$this->results[Consuel::TYPE] = array('name'=>'PVDossiers', 'title'=>'PVDossiers', 'class'=>'Consuel',
				'table'=>null, 'datefieldname'=>'', 'lang'=>'procedurespv@procedurespv', 'test'=>true);
		}
		return 0;
	}

	private function overview($parameters, $object, bool $detail): int
	{
		global $langs;
		$this->resprints = '';
		if (($parameters['key'] ?? '') !== Consuel::TYPE || !($object instanceof Project)) {
			return 0;
		}
		$rows = $this->rows[$object->id] ??= pvConsuelRows((int) $object->id);
		$title = $langs->trans('PVDossiers');
		$this->resprints = $detail
			? '<a id="table_procedurespv_consuel"></a>'.load_fiche_titre($title).pvConsuelTable($rows)
			: '<tr class="oddeven"><td><a href="#table_procedurespv_consuel">'.$title.'</a></td><td class="right">'.count($rows).'</td><td></td><td></td></tr>';
		return 1;
	}

	public function printOverviewProfit($parameters, &$object, &$action, $hookmanager)
	{
		return $this->overview($parameters, $object, false);
	}

	public function printOverviewDetail($parameters, &$object, &$action, $hookmanager)
	{
		return $this->overview($parameters, $object, true);
	}

	/** PowerPlantPV renders the attestation table just before llxFooter. */
	public function llxFooter($parameters, &$object, &$action, $hookmanager)
	{
		global $user, $langs, $conf, $illustrationFiles;
		$this->resprints = '';
		if (isset($illustrationFiles) && $object instanceof PowerPlant && (int) $object->entity === (int) $conf->entity && $object->id > 0 && $user->hasRight('powerplantpv','powerplant','read')
			&& basename($_SERVER['SCRIPT_NAME']) === 'powerplant_document.php') {
			$rows = pvConsuelRows(0, (int) $object->id);
			if ($rows) {
				$this->resprints = load_fiche_titre($langs->trans('PVDossiers')).pvConsuelTable($rows);
			}
		}
		return 0;
	}
}
