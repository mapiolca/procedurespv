<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';
require_once __DIR__.'/../../lib/consuel_list.lib.php';

class modProceduresPV extends DolibarrModules
{
	/** @param DoliDB $db */
	public function __construct($db)
	{
		$this->db = $db;
		$this->numero = 450009;
		$this->rights_class = 'procedurespv';
		$this->family = 'Les Métiers du Bâtiment';
		$this->module_position = '91';
		$this->name = 'ProceduresPV';
		$this->description = 'ProceduresPVModuleDescription';
		$this->descriptionlong = 'ProceduresPVModuleDescription';
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_PROCEDURESPV';
		$this->picto = 'fa-solar-panel';
		$this->editor_name = 'Pierre Ardoin';
		$this->editor_url = '';
		$this->module_parts = array('models'=>1, 'hooks'=>array('projectOverview','powerplantdocument','document','pvconsuelagenda'));
		$this->dirs = array('/procedurespv/temp');
		$this->config_page_url = array('setup.php@procedurespv');
		$this->depends = array('modProjet', 'modSociete', 'modPowerPlantPV');
		$this->phpmin = array(8, 0);
		$this->need_dolibarr_version = array(20, 0);
		$this->langfiles = array('procedurespv@procedurespv');
		$this->tabs = array(
			'project:+pvconsuel:PVConsuel:procedurespv@procedurespv:$user->hasRight("procedurespv","consuel","read") && isModEnabled("powerplantpv") && !$user->socid:/procedurespv/project/consuel.php?id=__ID__',
		);
		$menu = array(
			'type'=>'left', 'mainmenu'=>'powerplantpv', 'langs'=>'procedurespv@procedurespv',
			'enabled'=>'isModEnabled("procedurespv") && isModEnabled("powerplantpv") && isModEnabled("project")',
			'target'=>'', 'user'=>0, 'object'=>'Consuel',
		);
		$read = '$user->hasRight("procedurespv","consuel","read") && ($user->hasRight("projet","lire") || $user->hasRight("projet","all","lire"))';
		$write = $read.' && $user->hasRight("procedurespv","consuel","write")';
		$this->menu = array(array(
			'fk_menu'=>'fk_mainmenu=powerplantpv', 'leftmenu'=>'pvconsuel',
			'titre'=>'PVConsuel', 'url'=>'/procedurespv/consuel/index.php', 'position'=>1100,
			'prefix'=>img_picto('', 'fa-file-contract', 'class="paddingright pictofixedwidth valignmiddle"'), 'perms'=>$read,
		) + $menu);
		foreach (array(
			'new'=>array('PVNewConsuel','blank',$write),
			'list'=>array('PVConsuelList','list',$read),
			'stats'=>array('PVConsuelStats','stats',$read),
			'library'=>array('PVLibrary','library',$write),
		) as $key=>[$title,$page,$permission]) {
			if ($key === 'stats' && pvConsuelStatsInList()) {
				continue;
			}
			$this->menu[] = array(
				'fk_menu'=>'fk_mainmenu=powerplantpv,fk_leftmenu=pvconsuel', 'leftmenu'=>'pvconsuel_'.$key,
				'titre'=>$title, 'url'=>'/procedurespv/consuel/'.$page.'.php',
				'position'=>1100 + count($this->menu), 'perms'=>$permission,
			) + $menu;
		}
		// Keep the shortcut for users working from Projects.
		$this->menu[] = array(
			'fk_menu'=>'fk_mainmenu=project', 'mainmenu'=>'project', 'leftmenu'=>'pvconsuel_project',
			'titre'=>'PVDossiers', 'url'=>'/procedurespv/consuel/list.php', 'position'=>1120, 'perms'=>$read,
		) + $menu;
		$this->rights = array();
		// 1-14 remain reserved for the previous connection workflow.
		$r = 0;
		$r += 14;
		foreach (array('read'=>'PVRead','write'=>'PVWrite','export'=>'PVExport','import'=>'PVImport','configure'=>'PVConfigure') as $key => $label) {
			$r++;
			$this->rights[$r][0] = $this->numero * 100 + $r;
			$this->rights[$r][1] = $label;
			$this->rights[$r][4] = 'consuel';
			$this->rights[$r][5] = $key;
		}
	}

	public function init($options = '')
	{
		global $conf, $langs;
		// Native dependency activation normally runs *after* init(). Refuse
		// before touching the schema or automatically enabling another module.
		if (!isModEnabled('powerplantpv')
			|| !is_readable(dol_buildpath('/powerplantpv/core/modules/modPowerPlantPV.class.php', 0))
			|| !is_readable(dol_buildpath('/powerplantpv/class/powerplant.class.php', 0))
			|| !is_readable(dol_buildpath('/powerplantpv/class/powerplantpvprojectlink.class.php', 0))) {
			$langs->load('procedurespv@procedurespv');
			$this->error = $langs->trans('PVPowerRequired');
			return -1;
		}
		require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
		require_once __DIR__.'/../../class/consuel.class.php';
		if ($this->_load_tables('/procedurespv/sql/') <= 0) {
			return -1;
		}
		// A NULL project keeps unassigned drafts independent under the
		// existing unique key. No project ID or link is fabricated.
		$table = MAIN_DB_PREFIX.'pvproc_project_form';
		$columns = $this->db->query("SHOW COLUMNS FROM ".$table." LIKE 'fk_project'");
		if (!$columns || !($column = $this->db->fetch_object($columns))
			|| ($column->Null === 'NO' && !$this->db->query('ALTER TABLE '.$table.' MODIFY fk_project integer NULL'))) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->db->free($columns);
		$table = MAIN_DB_PREFIX.'pvproc_consuel';
		$columns = $this->db->query("SHOW COLUMNS FROM ".$table." LIKE 'model_pdf'");
		if (!$columns || (!$this->db->fetch_object($columns) && !$this->db->query('ALTER TABLE '.$table.' ADD model_pdf varchar(255) DEFAULT NULL'))) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->db->free($columns);
		require_once __DIR__.'/../../lib/consuel_models.lib.php';
		try {
			pvInstallConsuelModels($this->db, (int) $conf->entity);
			(new Consuel($this->db))->migrateDrafts((int) $conf->entity);
			PvConsuelLifecycle::install($this->db, (int) $conf->entity);
		} catch (Throwable $e) {
			$this->error = dol_escape_htmltag($e->getMessage());
			return -1;
		}
		return $this->_init(array(), $options);
	}

	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
