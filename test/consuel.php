<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') {
	exit;
}
define('DOL_DOCUMENT_ROOT', __DIR__.'/fixture');
abstract class CommonObject
{
	public $db, $id, $ref, $status, $socid, $error, $model_pdf, $context = array();
	public function call_trigger($code, $actor)
	{
		return $this->db->pdo->exec("INSERT INTO eventlog VALUES (".$this->id.",'".$code."',".$actor->id.")");
	}
	public function liste_contact($status, $source, $list, $code)
	{
		return $this->db->pdo->query("SELECT rowid,uid AS id,4 AS status FROM contacts WHERE item=".$this->id." AND role='".$code."'")->fetchAll(PDO::FETCH_ASSOC);
	}
	public function add_contact($uid, $code, $source, $notrigger)
	{
		return $this->db->pdo->exec("INSERT INTO contacts VALUES (".$this->id.",'".$code."',".$uid.")");
	}
	public function delete_contact($id, $notrigger)
	{
		return $this->db->pdo->exec("DELETE FROM contacts WHERE rowid=".$id);
	}
}
$langs = new class {
	public function trans($name) { return $name; }
	public function transnoentities($name, $reference) { return $name.' '.$reference; }
};
require_once __DIR__.'/../class/pvconsuelform.class.php';
require_once __DIR__.'/../class/pvconsueldraft.class.php';
require_once __DIR__.'/../lib/consuel_list.lib.php';
require_once __DIR__.'/../lib/consuel_documents.lib.php';
require_once __DIR__.'/../lib/consuel_attachments.lib.php';

$count = 0;
function verify(bool $ok, string $test): void
{
	global $count;
	if (!$ok) {
		throw new LogicException($test);
	}
	$count++;
}

function rejects(callable $fn, string $message): void
{
	try {
		$fn();
	} catch (InvalidArgumentException|RuntimeException $exception) {
		verify($exception->getMessage() === $message, $message);
		return;
	}
	throw new LogicException('Expected '.$message);
}

// Capture the arguments sent to Dolibarr without depending on the active theme.
function dolGetButtonTitle($label, $help, $icon, $url, $id = '', $status = 1, $params = array())
{
	return $label.'|'.$status.'|'.$url.';';
}
function dolGetButtonTitleSeparator() { return '/'; }
function dol_escape_htmltag($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }

function GETPOST($name, $type) { return $_GET[$name] ?? ''; }
function GETPOSTISSET($name) { return isset($_GET[$name]); }
function GETPOSTINT($name) { return (int) ($_GET[$name] ?? 0); }
function isModEnabled($name) { return false; }

verify(!isset(pvConsuelListFields()['documents']), 'documents belong beside the reference');
$counts = pvConsuelCounts(array());
verify(array_sum($counts['status']) === 0 && array_sum($counts['model']) === 0, 'empty dashboard');
$sample = array();
foreach (array_keys(Consuel::LABELS) as $status) {
	$sample[] = array((object) array('status'=>$status, 'form_code'=>'c5'));
}
$sample[] = array((object) array('status'=>Consuel::DRAFT, 'form_code'=>'a5'));
$sample[] = array((object) array('status'=>Consuel::DRAFT, 'form_code'=>'a5'));
$counts = pvConsuelCounts($sample);
verify(array_sum($counts['status']) === count($sample) && array_sum($counts['model']) === count($sample), 'both charts use every visible dossier');
verify($counts['status'][Consuel::DRAFT] === 3 && $counts['matrix'][Consuel::DRAFT]['a5'] === 2, 'draft and model intersect');
foreach ($counts['matrix'] as $status=>$cells) {
	verify(array_sum($cells) === $counts['status'][$status], 'consistent row total for status '.$status);
}
foreach ($counts['model'] as $code=>$number) {
	verify(array_sum(array_column($counts['matrix'], $code)) === $number, 'consistent column total for '.$code);
}
verify(pvConsuelCountLink('list.php', 2, 0, 'a5') === '<a href="list.php?search_status=0&amp;search_model=a5">2</a>', 'combined link preserves zero status');
verify(pvConsuelCountLink('list.php', 3, 0) === '<a href="list.php?search_status=0">3</a>', 'status link');
verify(pvConsuelCountLink('list.php', 2, null, 'a5') === '<a href="list.php?search_model=a5">2</a>', 'model link');
verify(pvConsuelCountLink('list.php', 10) === '<a href="list.php">10</a>', 'grand total opens unfiltered list');
verify(!str_contains(pvConsuelCountLink('list.php', 0), 'href'), 'empty cell has no link');
$_GET = array('year'=>'2026', 'status'=>'0', 'model'=>'c5', 'search'=>'Test PV');
$filters = pvConsuelListFilters(false);
verify($filters === array('search_all'=>'Test PV','search_status'=>0,'search_model'=>'c5','search_year'=>2026), 'legacy filters preserve draft zero');
$_GET = array('search_ref'=>'  CSL  ', 'search_refproject'=>'P26', 'search_client'=>'Dupont', 'search_town'=>'Tours', 'search_status'=>'1', 'search_year'=>'2026', 'search_model'=>'c22');
verify(pvConsuelListFilters(false) === array('search_ref'=>'CSL','search_refproject'=>'P26','search_client'=>'Dupont','search_town'=>'Tours','search_status'=>1,'search_model'=>'c22','search_year'=>2026), 'native filters combined');
verify(pvConsuelListFilters(true) === array(), 'remove all search criteria');
$_GET = array('search_status'=>'-1', 'search_model'=>'-1', 'search_year'=>'0');
verify(pvConsuelListFilters(false) === array(), 'all statuses, models and years');
$_GET = array('search_status'=>'invalid', 'search_model'=>'unknown');
verify(pvConsuelListFilters(false) === array(), 'unknown status does not become draft');
$_GET = array();
foreach (array('c.ref','pr.ref','f.form_code','f.client','f.commune','c.date_creation','c.status') as $field) {
	verify(pvConsuelListSort($field, 'asc') === array($field,'ASC') && pvConsuelListSort($field, 'desc') === array($field,'DESC'), 'sort by '.$field);
}
foreach (array('','documents','c.status,c.ref','f.answers') as $field) {
	verify(pvConsuelListSort($field, 'unknown') === array('c.date_creation','DESC'), 'reject unsupported sort');
}
$query = http_build_query($filters + array('sortfield'=>'pr.ref','sortorder'=>'ASC','limit'=>10));
foreach (array('20.0.4','23.0.0','23.0.9') as $version) {
	verify(!pvConsuelStatsInList($version), 'statistics remain in the menu on '.$version);
	verify(pvConsuelListButtons('/', $query, false, false, $version) === '', 'legacy reader list');
	verify(pvConsuelListButtons('/', $query, false, true, $version) === 'PVNewConsuel|1|/blank.php;', 'legacy create button');
}
foreach (array('24.0.0','24.0.2','25.0.0-alpha') as $version) {
	verify(pvConsuelStatsInList($version), 'statistics in the list on '.$version);
	$buttons = pvConsuelListButtons('/', $query, false, false, $version);
	verify($buttons === 'ViewList|2|/list.php?'.$query.';Statistics|1|/stats.php?'.$query.';', 'reader can switch views with filters');
	verify(pvConsuelListButtons('/', $query, true, false, $version) === 'ViewList|1|/list.php?'.$query.';Statistics|2|/stats.php?'.$query.';', 'active statistics and return to list');
	verify(pvConsuelListButtons('/', $query, false, true, $version) === $buttons.'/PVNewConsuel|1|/blank.php;', 'create stays separate for writers');
}

foreach (PvConsuelForm::MODELS as $model=>$label) {
	$map = PvConsuelForm::definition($model);
	verify($map['fields']['cas_raccordement'] === array('cas1','cas2'), 'regular cases');
	$dependencies = PvConsuelForm::dependencies($map['placements']);
	verify($dependencies['cas_raccordement'] === array('raccordement'=>'autoconso'), 'case visibility');
	$base = array('raccordement'=>'autoconso', 'date_ref'=>'29/02/2024', 'signature'=>'ignored');
	foreach (array('cas1','cas2','cas3','cas4') as $case) {
		$values = $base + (in_array($case, array('cas1','cas2'), true)
			? array('cas_raccordement'=>$case)
			: array('exception_case'=>$case,'exception_reason'=>'Specific study'));
		$answers = PvConsuelForm::validate($model, $values);
		verify(!isset($answers['signature']) && $answers['date_ref'] === '29/02/2024', 'whitelist');
		$marks = array();
		foreach ($map['placements'] as [$page,$x,$y,$key,$cond]) {
			$choice = $cond['cas_raccordement'] ?? $cond['exception_case'] ?? '';
			if ($choice && PvConsuelForm::applies($answers, $cond)) {
				$marks[] = $choice;
			}
			if ($x < 0 || $x >= 595 || $y < 0 || $y >= 842 || $page < 1 || $page > $map['pages'] || ($key && !isset($map['fields'][$key]))) {
				throw new LogicException('Invalid placement');
			}
		}
		verify($marks === array($case), $label.' '.$case);
	}
	foreach (array('cas3','cas4','cas5',array('cas1')) as $bad) {
		rejects(fn()=>PvConsuelForm::validate($model, $base + array('cas_raccordement'=>$bad)), 'PVInvalid');
	}
	foreach (array(array('exception_case'=>'cas3'), array('exception_case'=>'cas5','exception_reason'=>'x'),
		array('cas_raccordement'=>'cas1','exception_case'=>'cas4','exception_reason'=>'x')) as $bad) {
		rejects(fn()=>PvConsuelForm::validate($model, $base + $bad), 'PVExceptionError');
	}
	foreach (array('date_ref'=>'29/02/2025','client'=>'<script>','iscmax'=>'wrong','date_mise_sous_tension'=>'yesterday') as $key=>$bad) {
		rejects(fn()=>PvConsuelForm::validate($model, array($key=>$bad)), 'PVInvalid');
	}
	$other = PvConsuelForm::validate($model, array('raccordement'=>'point_livraison','cas_raccordement'=>'cas2'));
	verify($other['cas_raccordement'] === '', 'no stale case');
}
rejects(fn()=>PvConsuelForm::definition('../'), 'PVInvalid');
rejects(fn()=>PvConsuelForm::templates('untrusted'), 'PVTemplateError');
verify(!PvConsuelForm::applies(array(), array('k'=>'!oui')), 'unknown is not no');

// Exercise the actual draft service with a disposable in-memory SQL adapter. No ERP data.
define('MAIN_DB_PREFIX', 'erp_');
final class User
{
	public int $id = 8;
	public bool $write = true;
	public function hasRight(...$keys): bool
	{
		return $keys[0] === 'projet' || $keys === array('procedurespv','consuel','read') || ($this->write && $keys === array('procedurespv','consuel','write'));
	}
}
final class Project
{
	public int $id = 1;
	public int $entity = 1;
	public function restrictedProjectArea(User $actor, string $mode): int
	{
		return in_array($mode, array('read', 'write'), true) ? 1 : 0;
	}
}
final class MemoryDB
{
	public PDO $pdo;
	public bool $fail = false;
	public function __construct()
	{
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE contacts (item INTEGER, role TEXT, uid INTEGER, UNIQUE(item,role))');
		$this->pdo->exec('CREATE TABLE eventlog (item INTEGER, code TEXT, uid INTEGER)');
		$this->pdo->exec('CREATE TABLE erp_element_element (rowid INTEGER PRIMARY KEY, fk_source INTEGER, sourcetype TEXT, fk_target INTEGER, targettype TEXT)');
		foreach (glob(__DIR__.'/../sql/*.sql') as $path) {
			$sql = str_replace(array('llx_', 'AUTO_INCREMENT ', ' ENGINE=InnoDB',' DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'),
				array('erp_', '', '', ' DEFAULT CURRENT_TIMESTAMP'), file_get_contents($path));
			$sql = preg_replace('/,\s*KEY \w+ \([^)]+\)/', '', $sql);
			$sql = preg_replace('/UNIQUE KEY \w+ /', 'UNIQUE ', $sql);
			$this->pdo->exec($sql);
		}
	}
	public function sanitize($s) { return $s; }
	public function jdate($s) { return strtotime($s); }
	public function escape($s) { return substr($this->pdo->quote($s), 1, -1); }
	public function query($sql)
	{
		if ($sql === "SHOW COLUMNS FROM erp_element_contact LIKE 'date_creation'") {
			return $this->pdo->query("SELECT name FROM pragma_table_info('erp_element_contact') WHERE name='date_creation'");
		}
		$sql = str_replace(' FOR UPDATE', '', $sql);
		$sql = str_replace(' ON DUPLICATE KEY UPDATE ', ' ON CONFLICT DO UPDATE SET ', $sql);
		return $this->pdo->query($sql);
	}
	public function fetch_object($res) { return $res->fetchObject(); }
	public function free($res) { $res->closeCursor(); }
	public function last_insert_id($table) { return $this->pdo->lastInsertId(); }
	public function begin() { return $this->pdo->beginTransaction(); }
	public function commit() { return !$this->fail && $this->pdo->commit(); }
	public function rollback() { return $this->pdo->rollBack(); }
}

$db = new MemoryDB();
$db->pdo->exec('CREATE TABLE erp_const (rowid INTEGER PRIMARY KEY, entity INTEGER, name TEXT, value TEXT, type TEXT, visible INTEGER, UNIQUE(entity,name))');
$conf = (object) array('entity'=>1);
$p = new Project();
$u = new User();
$draft = new PvConsuelDraft($db, $p, 0, 'c22');
$offered = array('datasheet'=>array('product'=>3), 'certificate'=>array('product'=>0), 'drawing'=>array('product'=>-1));
$answers = PvConsuelForm::validate('c22', array('client'=>"L'essai", 'raccordement'=>'autoconso', 'cas_raccordement'=>'cas2'));
$save = fn($rev, $files, $remember)=>$draft->save($p, 0, 'c22', $u, $rev, $answers, $offered, $files, $remember, array(3=>'micro'));
rejects(fn()=>$save(0, array(), true), 'PVConflict');
$blank = new PvConsuelBlank($db, $u);
$first = $blank->create('c22');
verify(!array_filter($blank->read($first)['values']) && !$db->pdo->query('SELECT COUNT(*) FROM erp_element_element')->fetchColumn(), 'private unlinked start');
$draft->save($p, 0, 'c22', $u, 1, $answers, $offered, array_keys($offered), true, array(3=>'micro'), null, array(), $first);
rejects(fn()=>$blank->read($first), 'PVAccess');
verify(count($draft->load()['files']) === 3 && $draft->load()['values'] === $answers, 'draft round trip');
rejects(fn()=>$save(0, array(), true), 'PVConflict');
rejects(fn()=>$save(2, array('missing'), true), 'PVInvalid');
$u->write = false;
rejects(fn()=>$save(2, array(), true), 'PVInvalid');
$u->write = true;
$db->fail = true;
rejects(fn()=>$save(2, array(), true), 'PVDatabase');
$db->fail = false;
verify($draft->load()['revision'] === 2 && count($draft->load()['files']) === 3, 'rollback');
$save(2, array(), false);
$p->id = 2;
$next = new PvConsuelDraft($db, $p, 0, 'c22');
verify($next->preferences(array(3)) === array('datasheet') && !$next->load()['revision'], 'product choices only');
verify(!$next->preferences(array(5)) && !$next->preferences(array()), 'product isolation');
verify($draft->load()['roles'] === array(3=>'micro') && !$next->load()['roles'], 'local family override');
$conf->entity = 2;
rejects(fn()=>new PvConsuelDraft($db, $p, 0, 'c22'), 'PVInvalid');
$p->entity = 2;
$other = new PvConsuelDraft($db, $p, 0, 'c22');
verify($other->preferences(array(3)) === array() && !$other->load()['revision'], 'entity isolation');
require_once __DIR__.'/../class/pvconsuelsources.class.php';
foreach (array(
	array(array('D1 en coffret externe'), 'cas1'),
	array(array('D1 en amont du tableau'), 'cas1'),
	array(array('Protection D1 intégrée au tableau de consommation'), 'cas2'),
	array(array('D1 dans le tableau'), 'cas2'),
	array(array('sans D1 en coffret externe'), ''),
	array(array('D1 en coffret externe ou dans le tableau'), ''),
	array(array('D1 hors tableau','D1 dans le tableau'), ''),
	array(array('D1 40 A', 'coffret externe'), ''),
	array(array('D10 en coffret externe'), ''),
) as [$hints,$case]) {
	verify(PvConsuelSources::recommendCase($hints) === $case, 'D1 recommendation');
}
$inventory = array(
	'file'=>array('product'=>-1,'name'=>'schéma unifilaire.pdf'),
	'plan'=>array('product'=>-1,'name'=>'budget.pdf'),
	'legal'=>array('product'=>0,'name'=>'RGE QualiPV.pdf'),
	'product'=>array('product'=>8,'name'=>'fiche technique.pdf'),
	'user'=>array('product'=>8,'name'=>'manual.pdf'),
);
verify(PvConsuelSources::recommendedFiles($inventory, array('user','stale')) === array('user','file','legal','product'), 'file recommendations');
verify(PvConsuelSources::family('', 'Micro-onduleur PV test', null) === 'micro', 'product fallback');
$product = (object) array('ref'=>'P-1', 'label'=>'Nova 455', 'array_options'=>array('options_product_photovoltaic_brand'=>'Nova'));
verify(PvConsuelProducts::modelName($product) === 'Nova 455', 'do not duplicate a brand already in the label');
$product->array_options = array('options_product_photovoltaic_manufacturer'=>'ABC');
verify(PvConsuelProducts::modelName($product) === 'ABC Nova 455', 'manufacturer fallback');
$product->label = '<unsafe>';
verify(PvConsuelProducts::modelName($product) === '', 'reject invalid model text');
verify(!PvConsuelProducts::read($db, $u, null), 'catalogue needs product rights');
$line = static function (string $family, array $data, string $qty = '1') {
	return array('family'=>$family, 'model'=>'Example', 'qty'=>$qty, 'specs'=>PvConsuelProducts::specifications((object) $data));
};
$module = $line('panel', array('code'=>'MODULE','pmax'=>455,'voc'=>'40.312000','isc'=>'13.89','nominal_energy'=>25), '10');
verify($module['specs'] === array('pmax'=>'455','voc'=>'40.312','isc'=>'13.89'), 'positive module values only, no stale battery attributes');
verify(!PvConsuelProducts::specifications((object) array('code'=>'MODULE','voc'=>-2,'isc'=>0,'pmax'=>'invalid')), 'invalid values are missing');
foreach (array_keys(PvConsuelForm::MODELS) as $code) {
	$fields = PvConsuelProducts::fields($module, $code);
	verify($fields === array('panneau_modele'=>'Example','panneau_voc'=>'40.312','panneau_isc'=>'13.89'), 'STC values without inferred series or generator maxima');
	verify(!PvConsuelProducts::compatible($fields, array('panneau_modele'=>'Other')), 'different models must not mix');
}
$micro = $line('micro', array('code'=>'ONDULE','is_microinverter'=>1,'phase_count'=>1,'anti_islanding'=>1,'insulation_monitoring'=>1), '5');
verify(PvConsuelProducts::fields($micro, 'c22') === array('marque_modele'=>'Example','onduleur_type'=>'mono','nb_onduleurs'=>'5'), 'micro nameplate does not establish isolation or disconnection');
verify(!PvConsuelProducts::fields($micro,'a5'), 'incompatible inverter');
$inv = $line('inverter', array('code'=>'ONDULE','is_microinverter'=>0,'phase_count'=>3));
verify($inv['specs']['micro'] === false && PvConsuelProducts::fields($inv, 'a5')['onduleur_type'] === 'tri', 'explicit non-micro inverter');
verify(PvConsuelProducts::fields($inv, 'c5')['onduleur_type_5a'] === 'tri', 'inverter in section 5a');
$battery = array('code'=>'BATTER','storage_type'=>'BATTERY_MODULE','nominal_energy'=>'5.12000000','nominal_voltage'=>'51.2','voltage_max'=>'58.4','chemistry'=>'LFP');
$bank = $line('battery', $battery, '3');
verify(PvConsuelProducts::fields($bank,'c5') === array('batterie_famille'=>'lithium','nb_batteries_lithium'=>'3'), 'no wiring assumption or charger identity for battery modules');
verify(!PvConsuelProducts::fields($bank,'c22'), 'battery module alone is not a microcharger system');
verify(!PvConsuelProducts::fields($line('battery', array('battery_kit'=>1)+$battery),'c5'), 'kit requires composition checks');
$hybrid = $line('battery', array('storage_type'=>'HYBRID_ALL_IN_ONE','phase_count'=>3,'chemistry'=>'LEAD_ACID')+$battery);
verify(PvConsuelProducts::fields($hybrid,'c5') === array('batterie_famille'=>'plomb','tension_dc_batterie'=>'58.4','reference_onduleur_chargeur'=>'Example','onduleur_type_5b'=>'tri'), 'use maximum charged voltage for a single hybrid unit');
$ac = $line('battery', array('storage_type'=>'AC_COUPLED_ALL_IN_ONE','phase_count'=>1,'is_microinverter'=>1)+$battery, '2');
$acFields = PvConsuelProducts::fields($ac,'c22');
verify($acFields['nb_sous_ensembles']==='2' && $acFields['energie_unitaire']==='5.12' && $acFields['onduleur_batterie_type']==='mono', 'verified AC micro storage');
verify(!PvConsuelProducts::fields($ac,'c5'), 'do not suggest micro storage on C5');
verify(!isset(PvConsuelProducts::fields($line('battery', $battery, ''),'c5')['tension_dc_batterie']), 'no total voltage without inventory');
$src = (new ReflectionClass(PvConsuelSources::class))->newInstanceWithoutConstructor();
$src->products = array(1=>$module,2=>$module,3=>$micro);
$suggested = $src->suggestions('c22', array(), array());
verify(!isset($suggested['panneau_voc']) && $suggested['nb_onduleurs']==='5', 'mixed panel references do not prevent single inverter suggestions');
verify(isset($src->suggestions('c22', array(2=>'other'), array())['panneau_voc']), 'saved role correction narrows suggestions');
verify(!isset($src->suggestions('c22', array(2=>'other'), array('panneau_modele'=>'Other'))['panneau_voc']), 'protect manual model on attachment');

$conf->entity = $p->entity = $p->id = 1;
$item = new Consuel($db);
verify($item->fetch(1) === 1 && $item->ref === '(PROV1)' && $item->status === Consuel::DRAFT, 'numbered draft');
verify((int) $db->pdo->query("SELECT COUNT(*) FROM erp_element_element WHERE sourcetype='project' AND targettype='procedurespv_consuel'")->fetchColumn() === 1, 'unique project link');
rejects(fn()=>$item->transition($p,$u,3,Consuel::VISA), 'PVInvalid');
rejects(fn()=>$item->transition($p,$u,3,Consuel::READY), 'PVRequired');
$answers = array_replace($answers, array('adresse'=>'Site', 'commune'=>'Test', 'code_postal'=>'33000'));
$draft->save($p, 0, 'c22', $u, 3, $answers, array(), array(), false, array());
rejects(fn()=>$item->transition($p,$u,3,Consuel::READY), 'PVConflict');
verify($item->fetch(0,'(PROV1)') === 1 && $item->revision === 4, 'fetch by reference');
$u->write = false;
rejects(fn()=>$item->transition($p,$u,4,Consuel::READY), 'PVInvalid');
$u->write = true;
$prepared = static function (int $revision, bool $proof = false): array {
	$documents = array('form'=>'PDF '.$revision, 'diagram'=>'Diagram '.$revision, 'zip'=>str_repeat('z', 524290).$revision);
	if ($proof) {
		$documents['proof'] = 'evidence '.$revision;
	}
	return array('revision'=>$revision,'documents'=>$documents,'proof_name'=>$proof ? 'evidence.pdf' : '',
		'products'=>array(7), 'commercial'=>array('propal-5'), 'files'=>array('datasheet'));
};
$archive = new PvConsuelVersion($item);
require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
$numbers = ModeleNumRefConsuel::models();
verify($item->getNextNumRef() === 'CSL-000001' && $numberCall === array('CSL-{000000}','pvproc_consuel','ref','next',false,1), 'entity-specific native reference');
$settings = array(ModeleNumRefConsuel::ADDON=>'mod_consuel_advanced', mod_consuel_advanced::MASK=>'PV{yy}{mm}-{0000@99}');
$nextNumber = 'PV2601-0021';
verify($item->getNextNumRef() === $nextNumber && $numberCall[0] === $settings[mod_consuel_advanced::MASK], 'configured numbering mask');
foreach (array('bad','PV{0}', '../{0000}', 'PV-{0000}-{0000}', 'PV-{0000@17}', 'PV{yyyy}-{0000@99}') as $invalid) {
	verify(!$numbers['mod_consuel_advanced']->nextForMask($item, $invalid), 'invalid mask');
}
$nextNumber = 'ErrorBadMask';
rejects(fn()=>$item->transition($p,$u,4,Consuel::READY,'',$prepared(4)), 'PVNumberError');
verify(!$archive->versions() && $item->ref === '(PROV1)', 'numbering failure leaves a draft');
$settings = array(ModeleNumRefConsuel::ADDON=>'../unexpected');
verify($item->getNextNumRef() === -1, 'unknown numbering module refused');
$settings = array();
unset($nextNumber);
$pdfModels = array_flip(ModelePDFConsuel::MODELS);
$available = ModelePDFConsuel::availableFor($db, $item);
verify(array_keys($available) === array('sc144c22_consuel','schema_consuel'), 'active PDF list follows worksheet');
$settings[ModelePDFConsuel::ADDON] = 'sc144a5_consuel';
verify(ModelePDFConsuel::preferred($item, $available) === 'sc144c22_consuel', 'incompatible default ignored');
$settings[ModelePDFConsuel::ADDON] = 'schema_consuel';
verify(ModelePDFConsuel::preferred($item, $available) === 'schema_consuel', 'entity default');
$item->model_pdf = 'sc144c22_consuel';
verify(ModelePDFConsuel::preferred($item, $available) === 'sc144c22_consuel', 'document choice takes precedence');
unset($pdfModels['sc144c22_consuel']);
verify(array_keys(ModelePDFConsuel::availableFor($db,$item)) === array('schema_consuel'), 'disabled form unavailable');
require_once __DIR__.'/../class/pvconsuelpdf.class.php';
rejects(fn()=>PvConsuelPdf::requireModels($db,'c22','zip'), 'PVModelDisabled');
$scope = (new ReflectionClass(PvConsuelSources::class))->newInstanceWithoutConstructor();
$scope->products = array(7=>array());
$scope->commercial = array('propal-5'=>array());
$scope->files = array('datasheet'=>array());
$menu = fn($values, $version = 0)=>pvConsuelDocumentKinds($item, $scope, array('files'=>array('datasheet')), $values, $version);
PvConsuelPdf::replace($db, 1, 1, 4, array('sources'=>'{"products":[7],"commercial":["propal-5"]}', 'technical'=>'PDF', 'diagram'=>'Schema'));
verify(PvConsuelPdf::read($db, $item, $scope, true) === array('technical'=>true, 'diagram'=>true), 'menu only requests cached metadata');
verify(PvConsuelPdf::read($db, $item, $scope)['technical'] === 'PDF', 'download still returns bytes');
verify($menu($answers) === array('diagram'), 'disabled form and ZIP excluded despite cache');
$pdfModels = array_flip(ModelePDFConsuel::MODELS);
verify($menu(array_replace($answers, array('adresse'=>''))) === array('form','diagram'), 'incomplete draft has no ZIP');
verify($menu($answers) === (class_exists('ZipArchive') ? array('form','diagram','zip') : array('form','diagram')), 'ZIP depends on server support');
$scope->files = array();
verify($menu($answers) === array('form','diagram'), 'no draft ZIP if an annex is missing');
$scope->products = array();
verify(!$menu($answers), 'protected cached documents hidden');
PvConsuelPdf::replace($db, 1, 1, 4, array());
rejects(fn()=>ModelePDFConsuel::model($db,'../unknown'), 'PVInvalid');
foreach (ModelePDFConsuel::MODELS as $code=>$name) {
	$model = ModelePDFConsuel::model($db, $name);
	verify($model instanceof CommonDocGenerator && $model->type === 'pdf' && $model::CODE === $code && $model->name === $name, 'load PDF generator');
}
$settings = array();
rejects(fn()=>$item->transition($p,$u,4,Consuel::READY), 'PVVersionError');
rejects(fn()=>$item->transition($p,$u,4,Consuel::READY, '', $prepared(3)), 'PVVersionError');
$db->fail = true;
rejects(fn()=>$item->transition($p,$u,4,Consuel::READY, '', $prepared(4)), 'PVDatabase');
$db->fail = false;
verify(!$archive->versions() && $item->fetch(1) === 1 && $item->ref === '(PROV1)' && $item->status === 0 && $item->revision === 4, 'rollback transition');
verify($db->pdo->query('SELECT code FROM eventlog WHERE item=1 ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN) === array_map(fn($name)=>PvConsuelLifecycle::PREFIX.$name, array('CREATE','LINK','MODIFY','MODIFY')), 'failed transactions produce no automatic event');
foreach (array(1,0,1,2,3,7,2,4,3,7,2,5) as $status) {
	$u->id = 10 + $status;
	$correction = $status === Consuel::CORRECTED;
	if ($correction) {
		rejects(fn()=>$item->transition($p, $u, $item->revision, Consuel::SUBMITTED), 'PVInvalid');
		rejects(fn()=>$item->transition($p, $u, $item->revision, Consuel::READY), 'PVInvalid');
		rejects(fn()=>$item->transition($p, $u, $item->revision, Consuel::CORRECTED, '   '), 'PVReasonRequired');
	}
	$item->transition($p, $u, $item->revision, $status, $correction ? "L'essai" : '',
		$correction || $status === Consuel::READY ? $prepared($item->revision, $correction) : array());
	verify($item->ref === 'CSL-000001', 'permanent number survives reopens');
	verify($item->status === $status && $draft->load()['revision'] === $item->revision, 'workflow');
	if (!Consuel::editable($status)) {
		rejects(fn()=>$save($item->revision, array(), false), 'PVLocked');
	}
}
$u->id = 8;
verify(array_map('intval', $db->pdo->query('SELECT role,uid FROM contacts WHERE item=1 ORDER BY role')->fetchAll(PDO::FETCH_KEY_PAIR)) === array('AUTHOR'=>8,'FOLLOWUP'=>15,'SUBMITTER'=>12), 'native roles follow responsible users without duplicates');
verify((int) $db->pdo->query("SELECT COUNT(*) FROM eventlog WHERE code='PROCEDURESPV_CONSUEL_SUBMIT'")->fetchColumn() === 3, 'one event per submission');
$versions = $archive->versions();
verify(!$menu($answers, 3), 'protected archived documents hidden');
$scope->products = array(7=>array());
verify($menu($answers, 3) === array('form','diagram'), 'archived PDFs remain available without annex');
$scope->files = array('datasheet'=>array());
$pdfModels = array();
verify($menu($answers, 3) === array('form','diagram','zip'), 'archive survives model deactivation and excludes correction proof');
$pdfModels = array_flip(ModelePDFConsuel::MODELS);
verify(array_keys($versions) === array(4,3,2,1) && !$versions[1]->date_deposit && $versions[2]->date_deposit && $versions[3]->date_deposit, 'each deposit is attributed to the validated version only');
verify((int) $versions[3]->fk_user_valid === 17 && (int) $versions[3]->fk_user_deposit === 12 && $versions[3]->reason === "L'essai", 'confirmation author, depositor and reason');
verify($archive->download(2, 'zip', array(7), array('propal-5'), array('datasheet')) === $prepared(6)['documents']['zip'], 'chunked historical archive intact');
verify($archive->download(3, 'proof', array(), array(), array()) === 'evidence 9', 'proof stays with correction');
rejects(fn()=>$archive->download(1, 'proof', array(), array(), array()), 'PVAccess');
rejects(fn()=>$archive->download(2, 'zip', array(7), array('propal-5'), array()), 'PVProtected');
rejects(fn()=>$archive->download(2, 'form', array(), array('propal-5'), array()), 'PVProtected');
rejects(fn()=>$archive->download(2, 'diagram', array(7), array(), array()), 'PVProtected');
rejects(fn()=>$archive->snapshot(5), 'PVAccess');
verify(!$item->nextStatuses() && (int) $db->pdo->query('SELECT COUNT(*) FROM erp_pvproc_consuel_event')->fetchColumn() === 13, 'visa terminal and history');
$p->id = 2;
$id = $next->save($p, 0, 'c22', $u, 1, $answers, array(), array(), false, array(), null, array(), $blank->create('c22'));
$item->fetch($id);
$item->transition($p, $u, 2, Consuel::ABANDONED);
verify(!$item->nextStatuses(), 'abandon terminal');
$db->pdo->exec("INSERT INTO erp_pvproc_project_form (entity,fk_project,fk_plant,form_code,answers,fk_user_modif) VALUES (1,3,8,'a5','{}',8)");
$item->migrateDrafts(1);
$item->migrateDrafts(1);
verify($item->fetch(3) === 1 && $item->fk_plant === 8 && (int) $db->pdo->query("SELECT COUNT(*) FROM erp_element_element WHERE fk_target=3")->fetchColumn() === 2, 'idempotent draft migration and plant link');
// Automatic Agenda preferences are scoped by entity. Dictionary entries are global.
$db->pdo->exec('CREATE TABLE erp_c_action_trigger (code TEXT UNIQUE, elementtype TEXT, label TEXT, description TEXT, rang INTEGER)');
$db->pdo->exec('CREATE TABLE erp_c_type_contact (rowid INTEGER PRIMARY KEY, element TEXT, source TEXT, code TEXT, libelle TEXT, active INTEGER, module TEXT, position INTEGER, UNIQUE(element,source,code))');
$db->pdo->exec('CREATE TABLE erp_element_contact (element_id INTEGER, fk_c_type_contact INTEGER, fk_socpeople INTEGER, datecreate TEXT, statut INTEGER, UNIQUE(element_id,fk_c_type_contact,fk_socpeople))');
PvConsuelLifecycle::install($db, 1);
verify((int) $db->pdo->query("SELECT COUNT(*) FROM erp_const WHERE entity=1 AND name LIKE 'MAIN_AGENDA_%' AND value='1'")->fetchColumn() === 11, 'automatic Agenda defaults');
$db->pdo->exec("UPDATE erp_const SET value='1' WHERE name='PROCEDURESPV_AGENDA_INITIALIZED'");
$db->pdo->exec("DELETE FROM erp_const WHERE name IN ('MAIN_AGENDA_ACTIONAUTO_PROCEDURESPV_CONSUEL_MODIFY','MAIN_AGENDA_ACTIONAUTO_PROCEDURESPV_CONSUEL_CORRECTED')");
PvConsuelLifecycle::install($db, 1);
$db->pdo->exec('ALTER TABLE erp_element_contact RENAME COLUMN datecreate TO date_creation');
PvConsuelLifecycle::install($db, 2);
verify((int) $db->pdo->query("SELECT COUNT(*) FROM erp_const WHERE name LIKE 'MAIN_AGENDA_%'")->fetchColumn() === 21, 'preserve disabled action across entities and reload');
verify((int) $db->pdo->query("SELECT COUNT(*) FROM erp_c_action_trigger WHERE elementtype='consuel@procedurespv'")->fetchColumn() === 11, 'no duplicate dictionary entries');
verify((int) $db->pdo->query("SELECT COUNT(*) FROM erp_c_type_contact WHERE element='consuel' AND source='internal'")->fetchColumn() === 3, 'three internal roles');
verify(array_map('intval', $db->pdo->query("SELECT t.code,ec.fk_socpeople FROM erp_element_contact ec JOIN erp_c_type_contact t ON ec.fk_c_type_contact=t.rowid WHERE ec.element_id=1 ORDER BY t.code")->fetchAll(PDO::FETCH_KEY_PAIR)) === array('AUTHOR'=>8,'FOLLOWUP'=>15,'SUBMITTER'=>12), 'restored contacts agree with latest actions');
verify((int) $db->pdo->query('SELECT COUNT(*) FROM erp_element_contact')->fetchColumn() === 6, 'existing links are not duplicated');
$conf->entity = 2;
verify($item->fetch(1) === 0, 'foreign entity hidden');
$conf->entity = 1;
require_once __DIR__.'/../class/pvconsuellibrary.class.php';
$private = $blank->create('c5');
$second = $blank->create('c5');
verify($private !== $second && !array_filter($blank->read($second)['values']), 'multiple blank worksheets');
$u2 = new User();
$u2->id = 9;
rejects(fn()=>(new PvConsuelBlank($db, $u2))->read($private), 'PVAccess');
$conf->entity = 2;
rejects(fn()=>(new PvConsuelBlank($db, $u))->read($private), 'PVAccess');
$conf->entity = 1;
$blank->save($private, 1, array('client'=>'Manual', 'panneau_nb_serie'=>'4','panneau_voc'=>'39,55'));
rejects(fn()=>$blank->save($private, 1, array()), 'PVConflict');
rejects(fn()=>$blank->save($private, 2, array('panneau_nb_serie'=>'1.5')), 'PVInvalid');
$initial = $blank->read($private);
$filled = PvConsuelBlank::complete('c5',$initial['values'],array('client'=>'Different','commune'=>'Test','email'=>'invalid','cas_raccordement'=>'cas1','panneau_voc'=>'1'));
verify($filled['client'] === 'Manual' && $filled['commune'] === 'Test' && $filled['panneau_voc'] === '39,55', 'preserve answers on link');
verify($filled['cas_raccordement'] === '', 'no case outside self consumption');
$p->id = 42;
$target = new PvConsuelDraft($db,$p,5,'c5');
$attach = fn($id,$rev)=>$target->save($p,5,'c5',$u,$rev,$filled,array(),array(),false,array(),null,array(),$id);
rejects(fn()=>$attach($private,1), 'PVConflict');
$db->fail = true;
rejects(fn()=>$attach($private,2), 'PVDatabase');
$db->fail = false;
verify(!$target->load()['id'] && $blank->read($private)['revision'] === 2, 'link rollback');
verify($attach($private,2) === $private && $target->load()['id'] === $private, 'same reference on link');
rejects(fn()=>$attach($second,1), 'PVAlreadyLinked');
verify($blank->read($second)['revision'] === 1, 'collision leaves private draft intact');
$lib = new PvConsuelLibrary($db,$u);
$panel = array('type'=>'panneau','nom'=>'Panel A','specs'=>array('voc'=>'37.20','signature'=>'ignored'));
$lib->store(array($panel,$panel));
$lib->store(array(array('type'=>'installer','specs'=>array('entreprise'=>'Test'))));
$oldTown = array('type'=>'town','nom'=>'Test','specs'=>array('zip'=>'01234'));
rejects(fn()=>$lib->store(array($oldTown)), 'PVInvalid');
$db->pdo->prepare("INSERT INTO erp_pvproc_library (entity,fk_user,item_key,kind,payload) VALUES (1,?,'old','town',?)")->execute(array($u->id,json_encode($oldTown)));
$lib->forget((int) $db->pdo->lastInsertId());
verify((int) $db->pdo->query("SELECT COUNT(*) FROM erp_pvproc_library WHERE kind='town'")->fetchColumn() === 1, 'old personal towns are retained but inactive');
$items = $lib->entries();
verify(count($items) === 2 && !str_contains(json_encode($items), 'signature'), 'personal data whitelist and unique keys');
verify(!(new PvConsuelLibrary($db,$u2))->entries(), 'isolated catalogue');
rejects(fn()=>$lib->store(array(array('type'=>'unknown','nom'=>'test'))), 'PVInvalid');
$lib->forget((int) array_key_first($items));
verify(count($lib->entries()) === 1, 'forget one entry');
$conf->entity = 2;
verify(!(new PvConsuelLibrary($db,$u))->entries(), 'entity-scoped catalogue');

require_once __DIR__.'/../class/pvconsuelziptown.class.php';
$db->pdo->exec("CREATE TABLE erp_c_country (rowid INTEGER PRIMARY KEY, code TEXT, active INTEGER);
	CREATE TABLE erp_c_ziptown (fk_pays INTEGER, zip TEXT, town TEXT, active INTEGER);
	INSERT INTO erp_c_country VALUES (1,'FR',1),(2,'BE',1);
	INSERT INTO erp_c_ziptown VALUES (1,'01000','Bourg-en-Bresse',1),(1,'33370','Tresses',1),(1,'33370','Tresses',1),
	(1,'33370','Pompignac',1),(1,'33370','Inactive',0),(2,'33370','Foreign',1),(1,'94240','L''Haÿ-les-Roses',1)");
$calls = array();
$fetch = static function ($url) use (&$calls) {
	$calls[] = $url;
	return array('http_code'=>200, 'content'=>json_encode(array(
		array('nom'=>'Saucats','codesPostaux'=>array('33650')),
		array('nom'=>'La Brède','codesPostaux'=>array('33650')),
		array('nom'=>'La Brède','codesPostaux'=>array('33650')),
		array('nom'=>'Bordeaux','codesPostaux'=>array('33000')),
		array('nom'=>'<b>unsafe</b>','codesPostaux'=>array('33650')),
		array('nom'=>'Malformed','codesPostaux'=>'33650'),
	)));
};
$lookup = fn($zip, $town='')=>PvConsuelZipTown::suggestions($db, $zip, $town, $fetch);
verify(array_column($lookup('33370'), 'pv_commune') === array('Pompignac','Tresses'), 'active French towns are distinct, sorted and never arbitrarily selected');
verify($lookup('01') === array(array('label'=>'01000 Bourg-en-Bresse','value'=>'01000','pv_code_postal'=>'01000','pv_commune'=>'Bourg-en-Bresse','source'=>'dolibarr')), 'partial zip, leading zero, native field pair');
verify($lookup('',"L'Haÿ")[0]['value'] === "L'Haÿ-les-Roses" && $lookup('','Bour')[0]['pv_code_postal'] === '01000', 'town prefix and apostrophe');
verify(!$lookup('','Unknown') && !$lookup('99') && !$lookup('','%_') && !$lookup('33370','Tresses') && !$lookup('123456') && !$lookup('1234a'), 'invalid and partial input');
verify(!$calls, 'no external request for local results, towns, partial or invalid codes');
$choices = $lookup('33650');
verify($calls === array('https://geo.api.gouv.fr/communes?codePostal=33650&fields=nom,codesPostaux'), 'only the complete missing zip leaves Dolibarr');
verify(array_column($choices,'pv_commune') === array('La Brède','Saucats') && $choices[0]['source'] === 'gouv', 'filter malformed, duplicate or unrelated government results');
verify(!$lookup('01234'), 'old personal town is never suggested');
foreach (array(array('http_code'=>503,'content'=>'[]'), array('http_code'=>200,'content'=>'not JSON'), array('http_code'=>200,'curl_error_no'=>28,'content'=>'[]')) as $bad) {
	verify(!PvConsuelZipTown::suggestions($db, '33000', '', fn()=>$bad), 'remote failure leaves manual entry available');
}
verify(!PvConsuelZipTown::suggestions($db, '33000', '', fn()=>throw new RuntimeException()), 'network unavailable');

// Only names for manual attachments can be passed to native rename and delete actions.
function dol_string_unaccent($value)
{
	return str_replace('é', 'e', $value);
}
verify(pvConsuelManualFile('fiche-test_2.pdf'), 'ordinary attachment');
verify(pvConsuelAttachmentName('Relevé 01.PDF') === 'Releve_01.pdf', 'normalized PDF name');
foreach (array('CSL-000026-V5.form.pdf','CSL-000026-V5.diagram.pdf') as $filename) {
	verify(!pvConsuelManualFile($filename) && pvConsuelAttachmentName($filename) !== $filename, 'reserved GED copy');
}
foreach (array('../test.pdf','folder\\test.pdf','file.txt','test.pdf.exe','.pdf',str_repeat('a',161).'.pdf') as $filename) {
	verify(!pvConsuelManualFile($filename), 'refuse invalid attachment name');
	rejects(fn()=>pvConsuelAttachmentName($filename), 'PVAttachmentError');
}
pvConsuelValidateLink('https://example.org/documents/plan.pdf?version=2');
pvConsuelValidateLink('http://example.org/');
foreach (array('','/plan.pdf','file:///plan.pdf','https://user@example.org/','https://example.org/plan"') as $url) {
	rejects(fn()=>pvConsuelValidateLink($url), 'PVInvalidLink');
}
echo $count." checks passed\n";
