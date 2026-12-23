<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

/** Resolve only the plant explicitly linked to this project and visible to this user. */
final class PvConsuelSources
{
	/** @var DoliDB */
	private $db;
	/** @var array<int,array> */
	public array $products = array();
	/** @var array<string,array{product:int,name:string,path:string,sha:string}> */
	public array $files = array();
	/** @var array<string,string> */
	public array $values = array();
	/** @var list<string> */
	public array $warnings = array();
	public string $prm = '';
	public string $request = '';
	public string $model = '';
	public string $plantRef = '';

	/** @param DoliDB $db */
	public function __construct($db, Project $project, User $user)
	{
		global $conf, $mysoc;
		$this->db = $db;
		$this->values = array('entreprise'=>(string) $mysoc->name, 'installateur'=>'',
			'telephone_technique'=>(string) $user->office_phone);
		if ($project->socid > 0) {
			if (!$user->hasRight('societe','lire') || restrictedArea($user, 'societe', (int) $project->socid, '&societe', '', 'fk_soc', 'rowid', 0, 1) <= 0
				|| $project->fetch_thirdparty() <= 0 || !is_object($project->thirdparty)) {
				throw new RuntimeException('PVAccess');
			}
			$soc = $project->thirdparty;
			$this->values += array('client'=>(string) $soc->name, 'email'=>(string) $soc->email, 'telephone'=>(string) $soc->phone,
				'adresse'=>str_replace(array("\r","\n"), ' ', (string) $soc->address),'code_postal'=>(string) $soc->zip,'commune'=>(string) $soc->town);
		}
		$this->attachments($project, $user);
		if ($user->hasRight('lmdbattestationslegales','read') && $user->hasRight('lmdbattestationslegales','legalattestation','export')
			&& isModEnabled('lmdbattestationslegales')) {
			$this->attestations($user, (int) $conf->entity);
		}
	}

	/** @return array<int,PowerPlant> */
	public function plants(Project $project, User $user): array
	{
		if (!$user->hasRight('powerplantpv','powerplant','read') || !isModEnabled('powerplantpv')
			|| !is_readable(dol_buildpath('/powerplantpv/class/powerplantpvprojectlink.class.php', 0))) {
			return array();
		}
		dol_include_once('/powerplantpv/class/powerplantpvprojectlink.class.php');
		if (!class_exists('PowerPlantPVProjectLink') || !method_exists('PowerPlantPVProjectLink', 'linked')) {
			return array();
		}
		$link = new PowerPlantPVProjectLink($this->db);
		$options = $link->linked($project, $user);
		if ($link->error !== '') {
			throw new RuntimeException('PVPlantsError');
		}
		$visible = array();
		foreach ($options as $plant) {
			if ($plant instanceof PowerPlant && (int) $plant->entity === (int) $project->entity && (!$plant->fk_soc || (int) $plant->fk_soc === (int) $project->socid)) {
				$visible[(int) $plant->id] = $plant;
			}
		}
		return $visible;
	}

	public function loadPlant(Project $project, User $user, int $id): void
	{
		$linked = $this->plants($project, $user);
		if (!isset($linked[$id])) {
			throw new RuntimeException('PVAccess');
		}
		$plant = new PowerPlant($this->db);
		if ($plant->fetch($id) <= 0 || (int) $plant->entity !== (int) $project->entity
			|| ($plant->fk_soc && (int) $plant->fk_soc !== (int) $project->socid)) {
			throw new RuntimeException('PVAccess');
		}
		$this->plantRef = (string) $plant->ref;
		$this->prm = (string) $plant->prm_pdl_number;
		$this->request = (string) $plant->connection_request_number;
		if (trim((string) $plant->address) !== '' || trim((string) $plant->town) !== '' || trim((string) $plant->zip) !== '') {
			$this->values['adresse'] = str_replace(array("\r","\n"), ' ', (string) $plant->address);
			$this->values['code_postal'] = (string) $plant->zip;
			$this->values['commune'] = (string) $plant->town;
		} else {
			$this->warnings[] = 'PVAddress';
		}
		$this->values['raccordement'] = match ((string) $plant->connection_type) {
			'self_consumption','self_consumption_surplus'=>'autoconso',
			'total_sale'=>'point_livraison',
			default=>'',
		};
		if (!isModEnabled('product') || !$user->hasRight('produit','lire')) {
			$this->warnings[] = 'PVNoProduct';
			return;
		}
		$db = $this->db;
		$prefix = MAIN_DB_PREFIX;
		$sql = 'SELECT c.fk_product, SUM(c.qty) AS qty, cat.code, cat.label AS category, inv.is_microinverter, inv.phase_count,'
			.' panel.pmax, panel.isc, panel.voc, bat.nominal_energy, bat.nominal_voltage'
			.' FROM '.$prefix.'powerplantpv_powerplantcomp c'
			.' INNER JOIN '.$prefix.'product p ON p.rowid = c.fk_product AND p.entity IN ('.$db->sanitize(getEntity('product')).') AND p.fk_product_type = 0'
			.' LEFT JOIN '.$prefix.'product_extrafields pe ON pe.fk_object = p.rowid'
			.' LEFT JOIN '.$prefix.'c_powerplantpv_categorypv cat ON cat.rowid = pe.categorie_photovoltaique AND cat.active = 1';
		foreach (array('inverter'=>'inv','pvpanel'=>'panel','battery'=>'bat') as $table => $alias) {
			$sql .= ' LEFT JOIN '.$prefix.'powerplantpv_product_'.$table.' '.$alias.' ON '.$alias.'.fk_product = p.rowid AND '.$alias.'.entity = p.entity';
		}
		$sql .= ' WHERE c.entity = '.((int) $project->entity).' AND c.fk_powerplant = '.$id
			.' GROUP BY c.fk_product, cat.code, cat.label, inv.is_microinverter, inv.phase_count, panel.pmax, panel.isc, panel.voc, bat.nominal_energy, bat.nominal_voltage ORDER BY c.fk_product';
		$res = $db->query($sql);
		if (!$res) {
			throw new RuntimeException('PVPlantsError');
		}
		while (is_object($row = $db->fetch_object($res))) {
			$product = new Product($db);
			$pid = (int) $row->fk_product;
			if (restrictedArea($user, 'produit', $pid, 'product&product', '', '', 'rowid', 0, 1) <= 0 || $product->fetch($pid) <= 0 || (int) $product->type !== 0 || !in_array((string) $product->entity, explode(',', getEntity('product')), true)) {
				throw new RuntimeException('PVAccess');
			}
			$name = trim($product->ref.' '.$product->label);
			$family = self::family((string) $row->code, (string) $row->category.' '.$name, $row->is_microinverter);
			$this->products[$pid] = array('family'=>$family, 'name'=>$name, 'qty'=>(string) (float) $row->qty, 'data'=>$row);
			$this->attachments($product, $user);
		}
		$db->free($res);
		$this->suggest();
	}

	/** @param int|string|null $micro */
	public static function family(string $code, string $label, $micro): string
	{
		return match (strtoupper($code)) {
			'MODULE'=>'panel', 'COFFAC'=>'ac', 'COFFDC'=>'dc', 'BATTER'=>'battery',
			'ONDULE'=>((string) $micro === '1' || ($micro === null && preg_match('/micro[- ]?(inverter|onduleur)/iu', $label))) ? 'micro' : ((string) $micro === '0' ? 'inverter' : 'other'),
			'BACKUP','SECOURS'=>'backup', 'PROTEC','PROTECTION'=>'protection', 'OPTMIZ'=>'optimizer', 'DATLOG'=>'gateway',
			default=>preg_match('/backup|back[- ]up|secours|inverseur de source/iu', $label) ? 'backup'
				: (preg_match('/disjoncteur|parafoudre|protection|différentiel|sectionneur/iu', $label) ? 'protection' : 'other'),
		};
	}

	public function suggest(): void
	{
		$groups = array();
		foreach ($this->products as $line) {
			$groups[$line['family']][] = $line;
		}
		$inverters = array_merge($groups['micro'] ?? array(), $groups['inverter'] ?? array());
		$batteries = $groups['battery'] ?? array();
		if (count($inverters) !== 1 || count($batteries) > 1 || count($groups['panel'] ?? array()) > 1) {
			$this->warnings[] = 'PVMixed';
			return;
		}
		$inv = $inverters[0];
		$micro = $inv['family'] === 'micro';
		$this->model = $micro ? 'c22' : ($batteries ? 'c5' : 'a5');
		$this->values['marque_modele'] = $this->values['marque_modele_5a'] = $inv['name'];
		$this->values['nb_onduleurs'] = $inv['qty'];
		$this->values['onduleur_type'] = $this->values['onduleur_type_5a'] = match ((int) $inv['data']->phase_count) {
			1=>'mono', 3=>'tri', default=>'',
		};
		if (!empty($groups['backup'])) {
			$this->values['mode_autonome'] = 'oui';
		}
		if ($batteries) {
			$bat = $batteries[0];
			$this->values['batterie'] = 'oui';
			$this->values['reference_ensemble_batterie'] = $bat['name'];
			$this->values['nb_sous_ensembles'] = $bat['qty'];
			foreach (array('nominal_energy'=>'energie_unitaire') as $col => $key) {
				if ($bat['data']->$col !== null) {
					$this->values[$key] = (string) (float) $bat['data']->$col;
				}
			}
		}
	}

	private function attachments(Product|Project $product, User $user): void
	{
		global $conf;
		$entity = (int) $product->entity;
		$part = $product instanceof Project ? 'project' : 'product';
		$base = $conf->{$part}->multidir_output[$entity] ?? null;
		if ($entity <= 0 || !is_string($base) || trim($base) === '') {
			return;
		}
		$root = getMultidirOutput($product, $part, 0);
		if (!$root || str_starts_with($root, 'error-') || !realpath($base) || realpath($base) !== realpath($root)) {
			return;
		}
		$relative = $product instanceof Project ? dol_sanitizeFileName($product->ref) : rtrim(get_exdir(0, 0, 0, 1, $product, 'product'), '/');
		$dir = $root.'/'.$relative;
		if (!$relative || !is_dir($dir) || is_link($dir) || !str_starts_with((string) realpath($dir), realpath($root).DIRECTORY_SEPARATOR)) {
			return;
		}
		foreach (dol_dir_list($dir, 'files', 0, '', '', 'name', SORT_ASC, 1) as $item) {
			$name = $item['name'];
			$file = $dir.'/'.$name;
			if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf' || dol_basename($name) !== $name || is_link($file)
				|| dirname((string) realpath($file)) !== realpath($dir)) {
				continue;
			}
			$access = dol_check_secure_access_document($part, $relative.'/'.$name, $entity, $user, $product->ref, 'read');
			if (is_array($access) && !empty($access['accessallowed']) && isset($access['original_file']) && realpath($access['original_file']) === realpath($file)) {
				// Negative keys distinguish project-specific documents from product defaults and certificates.
				$this->offer($product instanceof Project ? -(int) $product->id : (int) $product->id, $file, $name);
			}
		}
	}

	private function attestations(User $user, int $entity): void
	{
		foreach (array('legalattestation','attestationdocuments') as $name) {
			$path = '/lmdbattestationslegales/class/'.$name.'.class.php';
			if (!is_readable(dol_buildpath($path, 0))) {
				$this->warnings[] = 'PVLegalError';
				return;
			}
			dol_include_once($path);
		}
		if (!method_exists('AttestationDocuments','versionPath') || !method_exists('LegalAttestation','currentVersion') || !method_exists('LegalAttestation','scopeSQL') || !method_exists('LegalAttestation','checkScope')) {
			$this->warnings[] = 'PVLegalError';
			return;
		}
		$att = new LegalAttestation($this->db);
		$documents = new AttestationDocuments($this->db);
		$res = $this->db->query('SELECT t.rowid FROM '.MAIN_DB_PREFIX.$att->table_element.' t WHERE t.status = 1 AND t.entity = '.$entity
			.' AND (t.fk_soc IS NULL OR t.fk_soc = 0) AND '.$att->scopeSQL($user).' ORDER BY t.label');
		if (!$res) {
			$this->warnings[] = 'PVLegalError';
			return;
		}
		$today = dol_print_date(dol_now(), '%Y-%m-%d', 'tzuser');
		while (is_object($row = $this->db->fetch_object($res))) {
			$item = new LegalAttestation($this->db);
			if ($item->fetch((int) $row->rowid) <= 0 || !$item->checkScope($user) || (int) $item->entity !== $entity || $item->fk_soc || (int) $item->status !== 1) {
				continue;
			}
			$v = $item->currentVersion();
			if (!$v || !method_exists('AttestationRules', 'validPeriod') || !AttestationRules::validPeriod((string) $v->date_start, (string) $v->date_end) || $today < $v->date_start || $today > $v->date_end) {
				continue;
			}
			try {
				$this->offer(0, $documents->versionPath($item, $v), $item->ref.' '.$item->label.' ('.$v->date_end.').pdf');
			} catch (RuntimeException $exception) {
				$this->warnings[] = 'PVLegalError';
			}
		}
		$this->db->free($res);
	}

	private function offer(int $product, string $file, string $name): void
	{
		if (!is_readable($file) || is_link($file) || !is_file($file) || file_get_contents($file, false, null, 0, 5) !== '%PDF-') {
			return;
		}
		$sha = hash_file('sha256', $file);
		if ($sha === false) {
			return;
		}
		$key = hash('sha256', $product."\n".$name."\n".$sha);
		$this->files[$key] = array('product'=>$product,'path'=>$file,'name'=>$name,'sha'=>$sha);
	}
}
