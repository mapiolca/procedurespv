<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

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
	public string $inventorySource = '';
	public array $commercial = array();

	/** Build the same project and sales scope for the card, native generator and ECM. */
	public static function forDossier(Consuel $item, User $actor): array
	{
		$db = $item->db;
		$project = new Project($db);
		if ($project->fetch($item->fk_project) <= 0 || !Consuel::allowed($project, $actor)) {
			throw new RuntimeException('PVAccess');
		}
		$source = new self($db, $project, $actor);
		$plants = $source->plants($project, $actor);
		if ($item->fk_plant) {
			$source->loadPlant($project, $actor, $item->fk_plant);
		}
		$source->loadCommercial($project, $actor, $item->fk_plant, count($plants) > 1);
		return array($project, $source, $plants);
	}

	/** @param DoliDB $db */
	public function __construct($db, Project $project, User $user)
	{
		global $conf, $mysoc;
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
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
		if (empty($project->id)) {
			return; // A specimen has no project data, sales documents or certificates.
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
		return self::visiblePlants($this->db, $project, $user);
	}

	public static function visiblePlants($db, Project $project, User $user): array
	{
		if (!$user->hasRight('powerplantpv','powerplant','read') || !isModEnabled('powerplantpv')
			|| !is_readable(dol_buildpath('/powerplantpv/class/powerplantpvprojectlink.class.php', 0))) {
			return array();
		}
		dol_include_once('/powerplantpv/class/powerplantpvprojectlink.class.php');
		if (!class_exists('PowerPlantPVProjectLink') || !method_exists('PowerPlantPVProjectLink', 'linked')) {
			return array();
		}
		$link = new PowerPlantPVProjectLink($db);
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

	/** PowerPlantPV 1.12.3 omits the entity field from single-company SELECTs. */
	public static function includePlantOwner(PowerPlant $plant): void
	{
		if (!isset($plant->fields['entity']) && !isModEnabled('multicompany')) {
			$definition = get_class_vars(PowerPlant::class)['fields']['entity'] ?? null;
			if ($definition) {
				$plant->fields['entity'] = $definition;
			}
		}
	}

	public function loadPlant(Project $project, User $user, int $id): void
	{
		$linked = $this->plants($project, $user);
		if (!isset($linked[$id])) {
			throw new RuntimeException('PVAccess');
		}
		$plant = clone $linked[$id];
		self::includePlantOwner($plant);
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
			.$this->productJoins();
		$sql .= ' WHERE c.entity = '.((int) $project->entity).' AND c.fk_powerplant = '.$id
			// PowerPlantPV retains replaced components (6) for the plant history.
			.' AND (c.fk_status IS NULL OR c.fk_status <> 6)'
			.' GROUP BY c.fk_product, cat.code, cat.label, inv.is_microinverter, inv.phase_count, panel.pmax, panel.isc, panel.voc, bat.nominal_energy, bat.nominal_voltage ORDER BY c.fk_product';
		$this->readProducts($sql, $user);
	}

	private function readProducts(string $sql, User $user, array $quantities = array()): void
	{
		$db = $this->db;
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
			$this->products[$pid] = array('family'=>$family, 'name'=>$name, 'qty'=>(string) (float) ($quantities[$pid] ?? $row->qty), 'data'=>$row);
			$this->attachments($product, $user);
		}
		$db->free($res);
		if ($this->products) {
			$this->suggest();
		}
	}

	/**
	 * Use visible validated documents of this customer and project. A document tied
	 * to another plant must never be treated as a project-wide bill of materials.
	 */
	public function loadCommercial(Project $project, User $user, int $plant, bool $multiple): void
	{
		$db = $this->db;
		$prefix = MAIN_DB_PREFIX;
		$inventory = array();
		$hints = array();
		$types = array('commande'=>array('order','1,2,3','/commande/card.php'),
			'facture'=>array('invoice','1,2','/compta/facture/card.php'),
			'propal'=>array('propal','1,2,4','/comm/propal/card.php'));
		$readProducts = isModEnabled('product') && $user->hasRight('produit','lire');
		foreach ($types as $type=>[$module,$states,$url]) {
			if (!$project->socid || !isModEnabled($module) || !$user->hasRight($type,'lire')) {
				continue;
			}
			$sql = 'SELECT d.rowid, d.ref, d.fk_statut, e.fk_source, e.sourcetype, e.fk_target'
				.' FROM '.$prefix.$type.' d LEFT JOIN '.$prefix.'element_element e ON '
				."((e.sourcetype='".$type."' AND e.fk_source=d.rowid AND e.targettype IN ('powerplant','powerplant@powerplantpv','powerplantpv_powerplant'))"
				." OR (e.targettype='".$type."' AND e.fk_target=d.rowid AND e.sourcetype IN ('powerplant','powerplant@powerplantpv','powerplantpv_powerplant')))"
				.' WHERE d.fk_projet='.(int) $project->id.' AND d.entity='.(int) $project->entity
				.' AND d.fk_soc='.(int) $project->socid.' AND d.fk_statut IN ('.$states.')'
				.($type === 'facture' ? ' AND d.type IN (0,1)' : '').' ORDER BY d.rowid DESC';
			$res = $db->query($sql);
			if (!$res) {
				throw new RuntimeException('PVDatabase');
			}
			while ($doc = $db->fetch_object($res)) {
				$id = (int) $doc->rowid;
				$key = $type.'-'.$id;
				$linked = (int) ($doc->sourcetype === $type ? $doc->fk_target : $doc->fk_source);
				if (($linked && $linked !== $plant) || (!$linked && $multiple) || isset($this->commercial[$key])
					|| restrictedArea($user, $type, $id, '', '', 'fk_soc', 'rowid', 0, 1) <= 0) {
					continue;
				}
				$this->commercial[$key] = array('id'=>$id, 'type'=>$type, 'ref'=>$doc->ref, 'url'=>DOL_URL_ROOT.$url.'?id='.$id);
				if (!$readProducts) {
					continue;
				}
				$lines = $db->query('SELECT fk_product,qty,label,description FROM '.$prefix.$type.'det WHERE fk_'.$type.'='.$id.' AND qty > 0');
				if (!$lines) {
					throw new RuntimeException('PVDatabase');
				}
				while ($line = $db->fetch_object($lines)) {
					$pid = (int) $line->fk_product;
					$hints[] = strip_tags($line->label.' '.$line->description);
					if ($pid > 0 && !$this->products) {
						$inventory[$type][$id][$pid] = ($inventory[$type][$id][$pid] ?? 0) + (float) $line->qty;
					}
				}
				$db->free($lines);
			}
			$db->free($res);
		}
		// Prefer the actual installed equipment. Never sum a quote, its order
		// and its invoice. Ambiguous sets require human review.
		if ($inventory) {
			$documents = reset($inventory);
			if (count($documents) === 1) {
				$this->inventorySource = $this->commercial[array_key_first($inventory).'-'.array_key_first($documents)]['ref'];
				$this->commercialProducts(reset($documents), $user);
			} else {
				$this->warnings[] = 'PVSeveralDocuments';
			}
		}
		foreach ($this->products as $line) {
			$hints[] = $line['name'];
		}
		if (($this->values['raccordement'] ?? '') === 'autoconso') {
			$case = self::recommendCase($hints);
			if ($case) {
				$this->values['cas_raccordement'] = $case;
			}
		}
	}

	/** @param array<int,float> $quantities */
	private function commercialProducts(array $quantities, User $user): void
	{
		$db = $this->db;
		$prefix = MAIN_DB_PREFIX;
		$pv = isModEnabled('powerplantpv') && $user->hasRight('powerplantpv','powerplant','read');
		$sql = 'SELECT p.rowid AS fk_product, '.($pv ? 'cat.code,cat.label AS category,inv.is_microinverter,inv.phase_count,panel.pmax,panel.isc,panel.voc,bat.nominal_energy,bat.nominal_voltage'
			: 'NULL AS code,NULL AS category,NULL AS is_microinverter,NULL AS phase_count,NULL AS pmax,NULL AS isc,NULL AS voc,NULL AS nominal_energy,NULL AS nominal_voltage')
			.' FROM '.$prefix.'product p';
		if ($pv) {
			$sql .= $this->productJoins();
		}
		$sql .= ' WHERE p.rowid IN ('.implode(',', array_map('intval', array_keys($quantities))).') AND p.fk_product_type=0 AND p.entity IN ('.$db->sanitize(getEntity('product')).')';
		$this->readProducts($sql, $user, $quantities);
	}

	private function productJoins(): string
	{
		$prefix = MAIN_DB_PREFIX;
		$sql = ' LEFT JOIN '.$prefix.'product_extrafields pe ON pe.fk_object = p.rowid'
			.' LEFT JOIN '.$prefix.'c_powerplantpv_categorypv cat ON cat.rowid = pe.categorie_photovoltaique AND cat.active = 1';
		foreach (array('inverter'=>'inv','pvpanel'=>'panel','battery'=>'bat') as $table => $alias) {
			$sql .= ' LEFT JOIN '.$prefix.'powerplantpv_product_'.$table.' '.$alias.' ON '.$alias.'.fk_product = p.rowid AND '.$alias.'.entity = p.entity';
		}
		return $sql;
	}

	/** Only explicit, consistent D1 placement can suggest a case. */
	public static function recommendCase(array $hints): string
	{
		$cases = array();
		foreach ($hints as $hint) {
			if (!preg_match('/\bD1\b/iu', $hint)) {
				continue;
			}
			if (preg_match('/\b(non|sans|pas|sauf|option|prévoir|hors service|ou)\b|\?/iu', $hint)) {
				return '';
			}
			if (preg_match('/\bD1\b.{0,30}(?:coffret (?:externe|séparé)|en amont du tableau|hors tableau)/iu', $hint)) {
				$cases['cas1'] = true;
			}
			if (preg_match('/\bD1\b.{0,30}(?:intégr[ée]e? (?:au|dans le) tableau|dans le tableau)/iu', $hint)) {
				$cases['cas2'] = true;
			}
		}
		return count($cases) === 1 ? array_key_first($cases) : '';
	}

	/** New worksheets only. Never replace a saved attachment selection. */
	public static function recommendedFiles(array $files, array $preferences): array
	{
		$selected = array_intersect($preferences, array_keys($files));
		foreach ($files as $key=>$item) {
			$pattern = match (true) {
				$item['product'] < 0 => '/unifilaire|sch[ée]ma.*(?:pv|[ée]lectrique|consuel)/iu',
				$item['product'] === 0 => '/\b(?:rge|qualipv|qualifelec|consuel|décennale|rc pro)\b/iu',
				default => '/fiche[ _-]*technique|datasheet|certificat.*(?:conformit|50549)|en[ _-]*50549/iu',
			};
			if (preg_match($pattern, $item['name'])) {
				$selected[] = $key;
			}
		}
		return array_values(array_unique($selected));
	}

	/** @param int|string|null $micro */
	public static function family(string $code, string $label, $micro): string
	{
		return match (strtoupper($code)) {
			'MODULE'=>'panel', 'COFFAC'=>'ac', 'COFFDC'=>'dc', 'BATTER'=>'battery',
			'ONDULE'=>((string) $micro === '1' || ($micro === null && preg_match('/micro[- ]?(inverter|onduleur)/iu', $label))) ? 'micro' : ((string) $micro === '0' ? 'inverter' : 'other'),
			'BACKUP','SECOURS'=>'backup', 'PROTEC','PROTECTION'=>'protection', 'OPTMIZ'=>'optimizer', 'DATLOG'=>'gateway',
			default=>match (true) {
				(bool) preg_match('/micro[- ]?(inverter|onduleur)/iu', $label)=>'micro',
				(bool) preg_match('/onduleur (?:string|photovoltaïque)|string inverter/iu', $label)=>'inverter',
				(bool) preg_match('/batterie (?:lithium|photovoltaïque)|stockage batterie/iu', $label)=>'battery',
				(bool) preg_match('/(?:panneau|module) (?:solaire|photovoltaïque)/iu', $label)=>'panel',
				default=>preg_match('/backup|back[- ]up|secours|inverseur de source/iu', $label) ? 'backup'
				: (preg_match('/disjoncteur|parafoudre|protection|différentiel|sectionneur/iu', $label) ? 'protection' : 'other'),
			},
		};
	}

	public function suggest(): void
	{
		$groups = array();
		foreach ($this->products as $line) {
			$groups[$line['family']][] = $line;
		}
		if (count($groups['panel'] ?? array()) === 1) {
			$panel = $groups['panel'][0];
			$this->values['panneau_modele'] = $panel['name'];
			foreach (array('voc','isc') as $col) {
				if (isset($panel['data']->$col) && (float) $panel['data']->$col > 0) {
					$this->values['panneau_'.$col] = (string) (float) $panel['data']->$col;
				}
			}
		}
		$inverters = array_merge($groups['micro'] ?? array(), $groups['inverter'] ?? array());
		$batteries = $groups['battery'] ?? array();
		if (count($inverters) !== 1 || count($batteries) > 1 || count($groups['panel'] ?? array()) > 1) {
			$this->warnings[] = 'PVMixed';
			return;
		}
		$inv = $inverters[0];
		$micro = $inv['family'] === 'micro';
		if (($micro && $batteries && !preg_match('/\bAC\b/iu', $batteries[0]['name']))
			|| (!$micro && !$batteries && !empty($groups['dc']) && preg_match('/fusible|surintensit/iu', implode(' ', array_column($groups['dc'], 'name'))))) {
			$this->warnings[] = 'PVMixed';
			return;
		}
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
