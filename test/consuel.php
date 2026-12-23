<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') {
	exit;
}
abstract class CommonObject
{
	public $db, $id, $ref, $status;
}
require_once __DIR__.'/../class/pvconsuelform.class.php';
require_once __DIR__.'/../class/pvconsueldraft.class.php';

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
$conf = (object) array('entity'=>1);
$p = new Project();
$u = new User();
$draft = new PvConsuelDraft($db, $p, 0, 'c22');
$offered = array('datasheet'=>array('product'=>3), 'certificate'=>array('product'=>0), 'drawing'=>array('product'=>-1));
$answers = PvConsuelForm::validate('c22', array('client'=>"L'essai", 'raccordement'=>'autoconso', 'cas_raccordement'=>'cas2'));
$save = fn($rev, $files, $remember)=>$draft->save($p, 0, 'c22', $u, $rev, $answers, $offered, $files, $remember, array(3=>'micro'));
$save(0, array_keys($offered), true);
verify(count($draft->load()['files']) === 3 && $draft->load()['values'] === $answers, 'draft round trip');
rejects(fn()=>$save(0, array(), true), 'PVConflict');
rejects(fn()=>$save(1, array('missing'), true), 'PVInvalid');
$u->write = false;
rejects(fn()=>$save(1, array(), true), 'PVInvalid');
$u->write = true;
$db->fail = true;
rejects(fn()=>$save(1, array(), true), 'PVDatabase');
$db->fail = false;
verify($draft->load()['revision'] === 1 && count($draft->load()['files']) === 3, 'rollback');
$save(1, array(), false);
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
$conf->entity = $p->entity = $p->id = 1;
$item = new Consuel($db);
verify($item->fetch(1) === 1 && $item->ref === 'CSL-000001' && $item->status === Consuel::DRAFT, 'numbered draft');
verify((int) $db->pdo->query("SELECT COUNT(*) FROM erp_element_element WHERE sourcetype='project' AND targettype='procedurespv_consuel'")->fetchColumn() === 1, 'unique project link');
rejects(fn()=>$item->transition($p,$u,2,Consuel::VISA), 'PVInvalid');
rejects(fn()=>$item->transition($p,$u,2,Consuel::READY), 'PVRequired');
$answers = array_replace($answers, array('adresse'=>'Site', 'commune'=>'Test', 'code_postal'=>'33000'));
$draft->save($p, 0, 'c22', $u, 2, $answers, array(), array(), false, array());
rejects(fn()=>$item->transition($p,$u,2,Consuel::READY), 'PVConflict');
verify($item->fetch(0,'CSL-000001') === 1 && $item->revision === 3, 'fetch by reference');
$u->write = false;
rejects(fn()=>$item->transition($p,$u,3,Consuel::READY), 'PVInvalid');
$u->write = true;
$db->fail = true;
rejects(fn()=>$item->transition($p,$u,3,Consuel::READY), 'PVDatabase');
$db->fail = false;
verify($item->fetch(1) === 1 && $item->status === 0 && $item->revision === 3, 'rollback transition');
foreach (array(1,2,3,2,4,0,1,2,5) as $status) {
	$item->transition($p, $u, $item->revision, $status, "L'essai");
	verify($item->status === $status && $draft->load()['revision'] === $item->revision, 'workflow');
	if (!Consuel::editable($status)) {
		rejects(fn()=>$save($item->revision, array(), false), 'PVLocked');
	}
}
verify(!$item->nextStatuses() && (int) $db->pdo->query('SELECT COUNT(*) FROM erp_pvproc_consuel_event')->fetchColumn() === 10, 'visa terminal and history');
$p->id = 2;
$id = $next->save($p, 0, 'c22', $u, 0, $answers, array(), array(), false, array());
$item->fetch($id);
$item->transition($p, $u, 1, Consuel::ABANDONED);
verify(!$item->nextStatuses(), 'abandon terminal');
$db->pdo->exec("INSERT INTO erp_pvproc_project_form (entity,fk_project,fk_plant,form_code,answers,fk_user_modif) VALUES (1,3,8,'a5','{}',8)");
$item->migrateDrafts(1);
$item->migrateDrafts(1);
verify($item->fetch(3) === 1 && $item->fk_plant === 8 && (int) $db->pdo->query("SELECT COUNT(*) FROM erp_element_element WHERE fk_target=3")->fetchColumn() === 2, 'idempotent draft migration and plant link');
$conf->entity = 2;
verify($item->fetch(1) === 0, 'foreign entity hidden');
echo $count." checks passed\n";
