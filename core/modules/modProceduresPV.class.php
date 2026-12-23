<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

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
		$this->module_parts = array('models'=>1, 'hooks'=>array('projectOverview','powerplantdocument'));
		$this->dirs = array('/procedurespv/temp');
		$this->config_page_url = array('setup.php@procedurespv');
		$this->depends = array('modProjet', 'modSociete');
		$this->phpmin = array(8, 0);
		$this->need_dolibarr_version = array(20, 0);
		$this->langfiles = array('procedurespv@procedurespv');
		$this->tabs = array(
			'project:+pvconsuel:PVConsuel:procedurespv@procedurespv:$user->hasRight("procedurespv","consuel","read") && !$user->socid:/procedurespv/project/consuel.php?id=__ID__',
		);
		$this->menu = array(array(
			'fk_menu'=>'fk_mainmenu=project', 'type'=>'left', 'mainmenu'=>'project',
			'leftmenu'=>'pvconsuel', 'titre'=>'PVDossiers', 'url'=>'/procedurespv/consuel/list.php',
			'langs'=>'procedurespv@procedurespv', 'position'=>1100,
			'enabled'=>'isModEnabled("procedurespv")', 'perms'=>'$user->hasRight("procedurespv","consuel","read")',
			'target'=>'', 'user'=>0,
		));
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
		global $conf;
		require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
		require_once __DIR__.'/../../class/consuel.class.php';
		if ($this->_load_tables('/procedurespv/sql/') <= 0) {
			return -1;
		}
		try {
			(new Consuel($this->db))->migrateDrafts((int) $conf->entity);
		} catch (Throwable $e) {
			$this->error = $e->getMessage();
			return -1;
		}
		return $this->_init(array(), $options);
	}

	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
