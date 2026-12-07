<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Hooks for Procedures PV module.
 */
class ActionsProceduresPV
{
	/** @var string Email template type for customer intake links */
	public const EMAIL_TEMPLATE_TYPE_COLLECTE = 'procedurespv_collecte';

	/** @var string Email template type for customer intake reminders */
	public const EMAIL_TEMPLATE_TYPE_RELANCE_COLLECTE = 'procedurespv_relance_collecte';

	/** @var string Email template type for ENEDIS mandate reminders */
	public const EMAIL_TEMPLATE_TYPE_RELANCE_MANDAT = 'procedurespv_relance_mandat';

	/** @var string Runtime placeholder replaced by the generated public intake URL */
	public const PUBLIC_COLLECTE_URL_PLACEHOLDER = '__PROCEDURESPV_PUBLIC_COLLECTE_URL__';

	/** @var DoliDB Database handler */
	public $db;

	/** @var string Error */
	public $error = '';

	/** @var array<string> Errors */
	public $errors = array();

	/** @var array<string,mixed> Hook results */
	public $results = array();

	/** @var string|null Hook output */
	public $resprints;

	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Resolve generated CONSUEL files from the authorized raccordement, including shared records.
	 *
	 * @param array<string,mixed> $parameters
	 * @param CommonObject|null $object
	 * @param string|null $action
	 * @param HookManager $hookmanager
	 * @return int
	 */
	public function checkSecureAccess($parameters, &$object, &$action, $hookmanager)
	{
		$source = $parameters['original_file'] ?? '';
		if (($parameters['modulepart'] ?? '') !== 'procedurespv' || !is_string($source)
			|| stripos(basename($source), 'CONSUEL-SC144C2-2-') !== 0) {
			return 0;
		}

		// Older cores only accept positive hook replacements and ignore accessallowed=0.
		// A regular file followed by a slash cannot resolve as a downloadable document.
		$this->results = array('original_file' => __FILE__.'/', 'accessallowed' => 0);
		$reader = $parameters['fuser'] ?? null;
		$filename = basename($source);
		if (($parameters['mode'] ?? 'read') !== 'read' || !($reader instanceof User) || (int) $reader->id <= 0
			|| !empty($reader->socid) || !$reader->hasRight('procedurespv', 'raccordement', 'read')
			|| !preg_match('/^CONSUEL-SC144C2-2-([1-9]\d*)-[1-9]\d*-R[1-9]\d*\.pdf(?:_preview(?:-\d+)?\.png)?$/D', $filename, $matches)) {
			return 1;
		}

		require_once __DIR__.'/raccordement.class.php';
		require_once __DIR__.'/raccordementconsuel.class.php';
		require_once __DIR__.'/consueldocument.class.php';
		$parent = new Raccordement($this->db);
		if ($parent->fetch((int) $matches[1]) <= 0 || !RaccordementConsuel::canAccessBeneficiary($parent, $reader)
			|| basename(dirname($source)) !== dol_sanitizeFileName((string) $parent->ref)) {
			return 1;
		}

		$dir = ConsuelDocument::directory($parent);
		$path = $dir.DIRECTORY_SEPARATOR.$filename;
		if ($dir !== '' && !is_link($path) && is_file($path) && realpath($path) === $path) {
			$this->results = array('original_file' => $path, 'accessallowed' => 1);
		}

		return 1;
	}

	/**
	 * Return native email template types exposed by the module.
	 *
	 * @return array<string,array{label:string,picto:string}>
	 */
	public static function getEmailTemplateTypes()
	{
		return array(
			self::EMAIL_TEMPLATE_TYPE_COLLECTE => array(
				'label' => 'EmailTemplateTypeCollecteClient',
				'picto' => 'email',
			),
			self::EMAIL_TEMPLATE_TYPE_RELANCE_COLLECTE => array(
				'label' => 'EmailTemplateTypeRelanceCollecte',
				'picto' => 'email',
			),
			self::EMAIL_TEMPLATE_TYPE_RELANCE_MANDAT => array(
				'label' => 'EmailTemplateTypeRelanceMandat',
				'picto' => 'email',
			),
		);
	}

	/**
	 * Return default native email templates created at module activation.
	 *
	 * @return array<string,array{const:string,type_template:string,label:string,topic:string,content:string,position:int,joinfiles:int}>
	 */
	public static function getDefaultEmailTemplatesDefinition()
	{
		return array(
			'collecte_client' => array(
				'const' => 'PROCEDURESPV_EMAIL_TEMPLATE_COLLECTE',
				'type_template' => self::EMAIL_TEMPLATE_TYPE_COLLECTE,
				'label' => 'DefaultEmailTemplateCollecteLabel',
				'topic' => 'DefaultEmailTemplateCollecteTopic',
				'content' => 'DefaultEmailTemplateCollecteContent',
				'position' => 100,
				'joinfiles' => 0,
			),
			'relance_collecte' => array(
				'const' => 'PROCEDURESPV_EMAIL_TEMPLATE_RELANCE_COLLECTE',
				'type_template' => self::EMAIL_TEMPLATE_TYPE_RELANCE_COLLECTE,
				'label' => 'DefaultEmailTemplateRelanceCollecteLabel',
				'topic' => 'DefaultEmailTemplateRelanceCollecteTopic',
				'content' => 'DefaultEmailTemplateRelanceCollecteContent',
				'position' => 110,
				'joinfiles' => 0,
			),
			'relance_mandat' => array(
				'const' => 'PROCEDURESPV_EMAIL_TEMPLATE_RELANCE_MANDAT',
				'type_template' => self::EMAIL_TEMPLATE_TYPE_RELANCE_MANDAT,
				'label' => 'DefaultEmailTemplateRelanceMandatLabel',
				'topic' => 'DefaultEmailTemplateRelanceMandatTopic',
				'content' => 'DefaultEmailTemplateRelanceMandatContent',
				'position' => 120,
				'joinfiles' => 0,
			),
		);
	}

	/**
	 * Add Procedures PV entries into the native email templates type list.
	 *
	 * @param array<string,mixed> $parameters Hook parameters
	 * @param CommonObject $object Current object
	 * @param string $action Current action
	 * @param HookManager $hookmanager Hook manager
	 * @return int
	 */
	public function emailElementlist($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$langs->loadLangs(array('procedurespv@procedurespv'));

		$this->results = array();
		foreach (self::getEmailTemplateTypes() as $type => $typeconf) {
			$this->results[$type] = img_picto('', $typeconf['picto'], 'class="pictofixedwidth"').dol_escape_htmltag($langs->trans($typeconf['label']));
		}

		return 0;
	}

	/**
	 * Resolve the raccordement as a native external Dolibarr object.
	 *
	 * The historical element name contains the module prefix. This correction
	 * keeps existing Agenda links stable while exposing the real permission
	 * sub-element and class to getElementProperties().
	 *
	 * @param array<string,mixed> $parameters Hook parameters
	 * @param CommonObject|null $object Current object
	 * @param string $action Current action
	 * @param HookManager $hookmanager Hook manager
	 * @return int
	 */
	public function getElementProperties($parameters, &$object, &$action, $hookmanager)
	{
		$elementType = isset($parameters['elementType']) ? (string) $parameters['elementType'] : '';
		if (!in_array($elementType, array('procedurespv_raccordement', 'procedurespv_raccordement@procedurespv'), true)) {
			return 0;
		}

		$existing = isset($parameters['elementProperties']) && is_array($parameters['elementProperties']) ? $parameters['elementProperties'] : array();
		$this->results = array_replace($existing, array(
			'module' => 'procedurespv',
			'element' => 'raccordement',
			'table_element' => 'pvproc_raccordement',
			'subelement' => 'raccordement',
			'classpath' => 'procedurespv/class',
			'classfile' => 'raccordement',
			'classname' => 'Raccordement',
		));
		$hookmanager->resArray = $this->results;

		return 1;
	}
}
