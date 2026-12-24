<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once DOL_DOCUMENT_ROOT.'/core/class/commondocgenerator.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/commonnumrefgenerator.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

abstract class ModeleNumRefConsuel extends CommonNumRefGenerator
{
	public const ADDON = 'PROCEDURESPV_CONSUEL_ADDON';
	public const STANDARD = 'mod_consuel_standard';
	public $version = 'dolibarr';

	public static function models(): array
	{
		require_once __DIR__.'/mod_consuel_standard.php';
		require_once __DIR__.'/mod_consuel_advanced.php';
		return array(self::STANDARD=>new mod_consuel_standard(), 'mod_consuel_advanced'=>new mod_consuel_advanced());
	}

	abstract public function getNextValue($object);

	public function getExample()
	{
		global $db;
		$example = new Consuel($db);
		return $this->getNextValue($example);
	}

	public function canBeActivated($object)
	{
		return (bool) $this->getNextValue($object);
	}

	/** Check the native counter and date tokens before using the mask in get_next_value. */
	public function nextForMask($object, string $mask)
	{
		global $conf;
		$this->error = 'PVNumberError';
		// The dossier reference and the generated file name share a 32-character safe alphabet.
		$date = '\{(?:yyyy|yy|y|mm|dd)\}';
		$part = '(?:[A-Za-z0-9._-]|'.$date.')*';
		$offset = '\+[0-9]{1,10}';
		$reset = '@(?:[0-9]|1[0-2]|99)';
		$counter = '\{0{3,12}(?:'.$offset.'(?:'.$reset.')?|'.$reset.'(?:'.$offset.')?)?\}';
		if (strlen($mask) > 80 || !preg_match('/^'.$part.$counter.$part.'$/D', $mask)
			|| (str_contains($mask, '@99') && !str_contains($mask, '{mm}'))) {
			return 0;
		}
		$entity = (int) $conf->entity;
		if ($entity <= 0 || (!empty($object->entity) && (int) $object->entity !== $entity)) {
			return 0;
		}
		$number = get_next_value($object->db, $mask, 'pvproc_consuel', 'ref', '', null, dol_now(), 'next', false, null, $entity);
		if (!is_string($number) || str_starts_with($number, 'Error') || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D', $number)) {
			return 0;
		}
		$this->error = '';
		return $number;
	}
}

abstract class ModelePDFConsuel extends CommonDocGenerator
{
	public const ADDON = 'PROCEDURESPV_CONSUEL_ADDON_PDF';
	public const MODELS = array('c22'=>'sc144c22_consuel', 'a5'=>'sc144a5_consuel', 'c5'=>'sc144c5_consuel', 'diagram'=>'schema_consuel');
	public $version = 'dolibarr';
	public $type = 'pdf';
	public $result = array();

	public function __construct($db)
	{
		global $langs;
		parent::__construct($db);
		$this->name = self::MODELS[static::CODE];
		$this->description = $langs->trans('PVUse'.static::CODE);
		$this->page_largeur = 210;
		$this->page_hauteur = 297;
		$this->format = array(210, 297);
		$this->update_main_doc_field = 0;
	}

	public static function model($db, string $name): self
	{
		if (!in_array($name, self::MODELS, true)) {
			throw new RuntimeException('PVInvalid');
		}
		require_once __DIR__.'/doc/pdf_'.$name.'.modules.php';
		$class = 'pdf_'.$name;
		return new $class($db);
	}

	public static function enabled($db): array
	{
		$models = getListOfModels($db, 'consuel');
		if ($models === -1) {
			throw new RuntimeException('PVDatabase');
		}
		return array_intersect(self::MODELS, array_keys($models ?: array()));
	}

	public static function availableFor($db, $item): array
	{
		global $langs;
		$available = array();
		foreach (self::enabled($db) as $code=>$name) {
			if ($item instanceof Consuel && ($code === 'diagram' ? !$item->fk_project : $item->form_code !== $code)) {
				continue;
			}
			$available[$name] = $code === 'diagram' ? $langs->trans('PVDiagramLink') : PvConsuelForm::MODELS[$code].' PDF';
		}
		return $available;
	}

	public static function liste_modeles($db, $maxfilenamelength = 0)
	{
		global $object;
		return self::availableFor($db, $object ?? null);
	}

	public static function preferred(Consuel $item, array $available): string
	{
		foreach (array($item->model_pdf ?? '', getDolGlobalString(self::ADDON), self::MODELS[$item->form_code] ?? '') as $name) {
			if (isset($available[$name])) {
				return $name;
			}
		}
		return (string) array_key_first($available);
	}

	public function render(string $form, array $answers, Translate $langs, ?Project $project = null, ?PvConsuelSources $source = null, array $roles = array(), array $marks = array()): string
	{
		require_once __DIR__.'/../../../class/pvconsuelrenderer.class.php';
		$renderer = new PvConsuelRenderer();
		if (static::CODE === 'diagram' && $project && $source) {
			return $renderer->diagram($project, $source, $form, $answers, $roles, $langs);
		}
		if ($form !== static::CODE) {
			throw new RuntimeException('PVInvalid');
		}
		return $renderer->technical($form, $answers, $langs, $marks);
	}

	public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0, $moreparams = null)
	{
		require_once __DIR__.'/../../../class/pvconsuelpdf.class.php';
		try {
			$file = PvConsuelPdf::write($object, $this, $outputlangs);
			$this->result = array('fullpath'=>$file);
			$object->generatedFile = $file;
			return 1;
		} catch (Throwable $e) {
			$this->error = $outputlangs->trans(in_array($e->getMessage(), array('PVConflict','PVAccess','PVProtected','PVSetupNeeded','PVModelDisabled'), true) ? $e->getMessage() : 'PVGenerationError');
			$this->errors = array($this->error);
			return -1;
		}
	}
}
