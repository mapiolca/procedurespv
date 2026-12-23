<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

if (!defined('NOLOGIN')) {
	define('NOLOGIN', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}

$loaded = 0;
if (file_exists(__DIR__.'/../../main.inc.php')) {
	$loaded = require __DIR__.'/../../main.inc.php';
} elseif (file_exists(__DIR__.'/../../../main.inc.php')) {
	$loaded = require __DIR__.'/../../../main.inc.php';
}
if (!$loaded) {
	die('Include of main fails');
}
require_once dol_buildpath('/procedurespv/class/raccordement.class.php', 0);
require_once dol_buildpath('/procedurespv/class/publiclink.class.php', 0);
require_once dol_buildpath('/procedurespv/class/piece.class.php', 0);
require_once dol_buildpath('/procedurespv/class/signature.class.php', 0);
require_once dol_buildpath('/procedurespv/class/collectionservice.class.php', 0);
require_once dol_buildpath('/procedurespv/class/beneficiarysync.class.php', 0);
require_once dol_buildpath('/procedurespv/class/raccordementequipment.class.php', 0);
require_once dol_buildpath('/procedurespv/class/centralepvadapter.class.php', 0);
require_once dol_buildpath('/procedurespv/lib/procedurespv.lib.php', 0);
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';

$langs->loadLangs(array('procedurespv@procedurespv', 'companies'));
$form = new Form($db);
$formcompany = new FormCompany($db);

/**
 * Load configured ENEDIS mandate PDF model.
 *
 * @param DoliDB $db Database handler
 * @return object|null
 */
function procedurespvLoadMandatEnedisPdfModel($db)
{
	$modelName = getDolGlobalString('PROCEDURESPV_MANDATENEDIS_ADDON_PDF', '');
	if ($modelName === '') {
		$modelName = getDolGlobalString('PROCEDURESPV_PDF_MODEL_MANDAT_ENEDIS', '');
	}
	if ($modelName === '') {
		$modelName = 'mandatenedis';
	}

	$modelName = preg_replace('/[^a-zA-Z0-9_]/', '', $modelName);
	if (!is_string($modelName) || $modelName === '') {
		$modelName = 'mandatenedis';
	}

	$file = dol_buildpath('/procedurespv/core/modules/procedurespv/doc/pdf_'.$modelName.'.modules.php', 0);
	if (!is_readable($file) && $modelName !== 'mandatenedis') {
		dol_syslog('ProceduresPV: configured mandate PDF model '.$modelName.' not found, fallback to mandatenedis', LOG_WARNING);
		$modelName = 'mandatenedis';
		$file = dol_buildpath('/procedurespv/core/modules/procedurespv/doc/pdf_'.$modelName.'.modules.php', 0);
	}
	if (!is_readable($file)) {
		return null;
	}

	require_once $file;

	$className = 'pdf_'.$modelName;
	if (!class_exists($className)) {
		if ($modelName !== 'mandatenedis') {
			dol_syslog('ProceduresPV: configured mandate PDF class '.$className.' not found, fallback to pdf_mandatenedis', LOG_WARNING);
			require_once dol_buildpath('/procedurespv/core/modules/procedurespv/doc/pdf_mandatenedis.modules.php', 0);
			$className = 'pdf_mandatenedis';
		}
		if (!class_exists($className)) {
			return null;
		}
	}

	return new $className($db);
}

/**
 * Return a company setup value for the requested entity with a controlled fallback.
 *
 * @param string $name Constant name
 * @param string $fallback Fallback value
 * @param int    $entity Entity id
 * @return string
 */
function procedurespvPublicGetCompanyConst($name, $fallback, $entity)
{
	global $db, $conf;

	$value = dolibarr_get_const($db, $name, $entity);
	if ($value === '' && (int) $entity === (int) $conf->entity) {
		$value = getDolGlobalString($name, '');
	}
	if ($value === '') {
		$value = $fallback;
	}

	return trim((string) $value);
}

/**
 * Return the public logo URL for a company entity.
 *
 * @param int $entity Entity id
 * @return string
 */
function procedurespvPublicGetCompanyLogoUrl($entity)
{
	global $conf, $mysoc;

	$entity = $entity > 0 ? $entity : (int) $conf->entity;
	$isCurrentEntity = (int) $entity === (int) $conf->entity;
	$logoDir = '';

	if (isset($conf->mycompany->multidir_output[$entity]) && $conf->mycompany->multidir_output[$entity] !== '') {
		$logoDir = (string) $conf->mycompany->multidir_output[$entity];
	} elseif (isset($conf->mycompany->dir_output) && $conf->mycompany->dir_output !== '') {
		$logoDir = (string) $conf->mycompany->dir_output;
	}

	if ($logoDir === '') {
		return '';
	}

	$smallFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->logo_small)) ? (string) $mysoc->logo_small : '';
	$logoFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->logo)) ? (string) $mysoc->logo : '';
	$logoSmall = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_LOGO_SMALL', $smallFallback, $entity);
	$logo = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_LOGO', $logoFallback, $entity);

	$candidates = array();
	if ($logoSmall !== '') {
		$candidates[] = 'logos/thumbs/'.$logoSmall;
	}
	if ($logo !== '') {
		$candidates[] = 'logos/'.$logo;
	}

	foreach ($candidates as $candidate) {
		if (is_readable($logoDir.'/'.$candidate)) {
			return DOL_URL_ROOT.'/viewimage.php?modulepart=mycompany&entity='.$entity.'&file='.urlencode($candidate);
		}
	}

	return '';
}

/**
 * Build legal company data displayed on the public page.
 *
 * @param int $entity Entity id
 * @return array{name:string, lines:array<int,array{label:string,value:string}>}
 */
function procedurespvPublicGetCompanyLegalData($entity)
{
	global $conf, $mysoc;

	$entity = $entity > 0 ? $entity : (int) $conf->entity;
	$isCurrentEntity = (int) $entity === (int) $conf->entity;
	$nameFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->name)) ? (string) $mysoc->name : '';
	$addressFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->address)) ? (string) $mysoc->address : '';
	$zipFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->zip)) ? (string) $mysoc->zip : '';
	$townFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->town)) ? (string) $mysoc->town : '';
	$emailFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->email)) ? (string) $mysoc->email : '';
	$urlFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->url)) ? (string) $mysoc->url : '';
	$sirenFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->idprof1)) ? (string) $mysoc->idprof1 : '';
	$siretFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->idprof2)) ? (string) $mysoc->idprof2 : '';
	$nafFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->idprof3)) ? (string) $mysoc->idprof3 : '';
	$rcsFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->idprof4)) ? (string) $mysoc->idprof4 : '';
	$vatFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->tva_intra)) ? (string) $mysoc->tva_intra : '';
	$juridicalStatusFallback = ($isCurrentEntity && is_object($mysoc) && !empty($mysoc->forme_juridique_code)) ? (string) $mysoc->forme_juridique_code : '';

	$name = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_NOM', $nameFallback, $entity);
	if ($name === '') {
		$name = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_NAME', $nameFallback, $entity);
	}

	$address = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_ADDRESS', $addressFallback, $entity);
	$zip = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_ZIP', $zipFallback, $entity);
	$town = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_TOWN', $townFallback, $entity);
	$email = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_MAIL', $emailFallback, $entity);
	if ($email === '') {
		$email = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_EMAIL', $emailFallback, $entity);
	}
	$url = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_WEB', $urlFallback, $entity);
	$siren = procedurespvPublicGetCompanyConst('MAIN_INFO_SIREN', $sirenFallback, $entity);
	$siret = procedurespvPublicGetCompanyConst('MAIN_INFO_SIRET', $siretFallback, $entity);
	$naf = procedurespvPublicGetCompanyConst('MAIN_INFO_APE', $nafFallback, $entity);
	if ($naf === '') {
		$naf = procedurespvPublicGetCompanyConst('MAIN_INFO_NAF', $nafFallback, $entity);
	}
	$rcs = procedurespvPublicGetCompanyConst('MAIN_INFO_RCS', $rcsFallback, $entity);
	$vat = procedurespvPublicGetCompanyConst('MAIN_INFO_TVAINTRA', $vatFallback, $entity);
	$capital = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_CAPITAL', procedurespvPublicGetCompanyConst('MAIN_INFO_CAPITAL', '', $entity), $entity);
	$juridicalStatusCode = procedurespvPublicGetCompanyConst('MAIN_INFO_SOCIETE_FORME_JURIDIQUE', $juridicalStatusFallback, $entity);
	$juridicalStatus = $juridicalStatusCode !== '' ? getFormeJuridiqueLabel($juridicalStatusCode) : '';

	$lines = array();
	$addressLine = trim($address.' '.trim($zip.' '.$town));
	if ($addressLine !== '') {
		$lines[] = array('label' => '', 'value' => $addressLine);
	}
	foreach (array(
		'PublicLegalJuridicalStatus' => $juridicalStatus,
		'PublicLegalSiren' => $siren,
		'PublicLegalSiret' => $siret,
		'PublicLegalApe' => $naf,
		'PublicLegalRcs' => $rcs,
		'PublicLegalVat' => $vat,
		'PublicLegalCapital' => $capital,
		'PublicLegalEmail' => $email,
		'PublicLegalWebsite' => $url,
	) as $label => $value) {
		if ($value !== '') {
			$lines[] = array('label' => $label, 'value' => $value);
		}
	}

	return array('name' => $name, 'lines' => $lines);
}

/**
 * Print the company brand header for the public page.
 *
 * @param Translate $langs Language handler
 * @param string    $logoUrl Logo URL
 * @param string    $companyName Company name
 * @return void
 */
function procedurespvPublicPrintBrand($langs, $logoUrl, $companyName)
{
	if ($logoUrl === '' && $companyName === '') {
		return;
	}

	print '<div class="public-brandbar">';
	if ($logoUrl !== '') {
		$alt = $companyName !== '' ? $companyName : $langs->trans('PublicCompanyLogo');
		print '<img class="public-entity-logo" src="'.dol_escape_htmltag($logoUrl).'" alt="'.dol_escape_htmltag($alt).'">';
	} else {
		print '<span class="public-brand-name">'.dol_escape_htmltag($companyName).'</span>';
	}
	print '</div>';
}

/**
 * Print public legal footer.
 *
 * @param Translate $langs Language handler
 * @param array{name:string, lines:array<int,array{label:string,value:string}>} $legalData Legal company data
 * @return void
 */
function procedurespvPublicPrintLegalFooter($langs, array $legalData)
{
	if ($legalData['name'] === '' && empty($legalData['lines'])) {
		return;
	}

	print '<footer class="public-legal-footer">';
	print '<div class="public-legal-title">'.$langs->trans('PublicLegalMentions').'</div>';
	if ($legalData['name'] !== '') {
		print '<div class="public-legal-company">'.dol_escape_htmltag($legalData['name']).'</div>';
	}
	if (!empty($legalData['lines'])) {
		print '<div class="public-legal-lines">';
		foreach ($legalData['lines'] as $line) {
			print '<span>';
			if ($line['label'] !== '') {
				print '<span class="public-legal-label">'.$langs->trans($line['label']).' : </span>';
			}
			print dol_escape_htmltag($line['value']);
			print '</span>';
		}
		print '</div>';
	}
	print '</footer>';
}

/**
 * Return public upload definitions.
 *
 * @param string $clientType Client type
 * @param string $pdlChoice PDL choice
 * @param string $siteAlreadyConnected Site already connected flag
 * @return array<int,array{code:string,input:string,label:string,help:string,company_only:int,pdl_other_only:int,required:int}>
 */
function procedurespvPublicGetPieceDefinitions($clientType, $pdlChoice = '', $siteAlreadyConnected = '')
{
	$isCompany = $clientType === 'societe';
	$isOtherPdl = $isCompany && $siteAlreadyConnected === 'yes' && $pdlChoice === 'existing_other_legal_entity';

	return array(
		array(
			'code' => 'facture_electricite',
			'input' => 'piece_facture_electricite',
			'label' => 'PieceFactureElectricite',
			'help' => 'PublicElectricityBillHelp',
			'company_only' => 0,
			'pdl_other_only' => 0,
			'required' => $isCompany ? 1 : 0,
		),
		array(
			'code' => 'kbis_beneficiaire',
			'input' => 'piece_kbis_beneficiaire',
			'label' => 'PieceKbisBeneficiary',
			'help' => 'PieceKbisBeneficiaryHelp',
			'company_only' => 1,
			'pdl_other_only' => 0,
			'required' => $isCompany ? 1 : 0,
		),
		array(
			'code' => 'kbis_etablissement_production',
			'input' => 'piece_kbis_etablissement_production',
			'label' => 'PieceKbisProductionSite',
			'help' => 'PieceKbisProductionSiteHelp',
			'company_only' => 1,
			'pdl_other_only' => 0,
			'required' => $isCompany ? 1 : 0,
		),
		array(
			'code' => 'autorisation_administrative',
			'input' => 'piece_autorisation_administrative',
			'label' => 'PieceAdministrativeAuthorization',
			'help' => 'PieceAdministrativeAuthorizationHelp',
			'company_only' => 1,
			'pdl_other_only' => 0,
			'required' => $isCompany ? 1 : 0,
		),
		array(
			'code' => 'card_pdl_tiers',
			'input' => 'piece_card_pdl_tiers',
			'label' => 'PieceCardPdlOtherLegalEntity',
			'help' => 'PieceCardPdlOtherLegalEntityHelp',
			'company_only' => 1,
			'pdl_other_only' => 1,
			'required' => $isOtherPdl ? 1 : 0,
		),
	);
}

/**
 * Return the ENEDIS beneficiary statuses supported by the public form.
 *
 * @return array<string,string> Status code => translation key
 */
function procedurespvPublicGetBeneficiaryStatuses()
{
	return array(
		'particulier' => 'ClientTypeIndividual',
		'societe' => 'ClientTypeCompany',
		'collectivite' => 'ClientTypePublicEntity',
		'administration' => 'ClientTypeAdministration',
	);
}

/**
 * Return the four powers granted by the ENEDIS representation mandate.
 *
 * These legal choices intentionally use checkboxes in the public form: the
 * customer must expressly grant every power before the collection is submitted.
 *
 * @return array<string,array{input:string,label:string}>
 */
function procedurespvPublicGetMandatePowerDefinitions()
{
	return array(
		'sign_contracts' => array(
			'input' => 'mandate_power_sign_contracts',
			'label' => 'MandatEnedisPowerSignDocuments',
		),
		'pay_connection_costs' => array(
			'input' => 'mandate_power_pay_connection_costs',
			'label' => 'MandatEnedisPowerPayConnectionCosts',
		),
		'execute_l342_6' => array(
			'input' => 'mandate_power_execute_l342_6',
			'label' => 'MandatEnedisPowerExecuteL3426',
		),
		'sign_access_contract' => array(
			'input' => 'mandate_power_sign_access_contract',
			'label' => 'MandatEnedisPowerSignAccessContract',
		),
	);
}

/**
 * Resolve the internal workflow user used for native Dolibarr writes from a public link.
 *
 * @param DoliDB $db Database handler
 * @param Raccordement $object Parent object
 * @param User $fallback Current public user
 * @return User|null
 */
function procedurespvPublicGetWorkflowUser($db, $object, $fallback)
{
	if (is_object($fallback) && !empty($fallback->id)) {
		return $fallback;
	}
	foreach (array((int) $object->fk_user_resp, (int) $object->fk_user_author) as $userId) {
		if ($userId <= 0) {
			continue;
		}
		$workflowUser = new User($db);
		if ($workflowUser->fetch($userId) > 0 && (int) $workflowUser->statut === 1) {
			return $workflowUser;
		}
	}

	return null;
}

/**
 * Store one uploaded public piece.
 *
 * @param Translate $langs Language handler
 * @param Raccordement $object Raccordement
 * @param array{code:string,input:string,label:string,help:string,company_only:int,pdl_other_only:int,required:int} $definition Piece definition
 * @param PublicLink $publicLink Collection revision
 * @param array<int,string> $uploadErrors Upload errors
 * @return int Stored piece id, 0 if no upload, -1 on error
 */
function procedurespvPublicStoreUploadedPiece($langs, $object, $publicLink, array $definition, array &$uploadErrors)
{
	global $db;

	$fieldName = $definition['input'];
	if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName]) || empty($_FILES[$fieldName]['name'])) {
		return 0;
	}

	$uploadedFile = $_FILES[$fieldName];
	$uploadErrorCode = isset($uploadedFile['error']) ? (int) $uploadedFile['error'] : UPLOAD_ERR_NO_FILE;
	$originalName = isset($uploadedFile['name']) ? (string) $uploadedFile['name'] : '';
	$tmpName = isset($uploadedFile['tmp_name']) ? (string) $uploadedFile['tmp_name'] : '';
	$fileSize = isset($uploadedFile['size']) ? (int) $uploadedFile['size'] : 0;
	$extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
	$allowedExtensions = array_filter(array_map('trim', explode(',', strtolower(getDolGlobalString('PROCEDURESPV_PUBLIC_UPLOAD_ALLOWED_EXTENSIONS', 'pdf,jpg,jpeg,png')))));
	$maxSize = getDolGlobalInt('PROCEDURESPV_PUBLIC_UPLOAD_MAX_SIZE', 10 * 1024 * 1024);
	$localErrors = array();

	if ($uploadErrorCode !== UPLOAD_ERR_OK) {
		$localErrors[] = $langs->trans('UploadError');
	}
	if ($fileSize <= 0 || $fileSize > $maxSize) {
		$localErrors[] = $langs->trans('UploadInvalidSize');
	}
	if ($extension === '' || !in_array($extension, $allowedExtensions, true)) {
		$localErrors[] = $langs->trans('UploadInvalidExtension');
	}

	$mime = '';
	if ($tmpName !== '' && function_exists('finfo_open')) {
		$finfo = finfo_open(FILEINFO_MIME_TYPE);
		if ($finfo !== false) {
			$detectedMime = finfo_file($finfo, $tmpName);
			$mime = is_string($detectedMime) ? $detectedMime : '';
			finfo_close($finfo);
		}
	}
	if ($mime === '' || stripos($mime, 'php') !== false || stripos($mime, 'executable') !== false) {
		$localErrors[] = $langs->trans('UploadInvalidMime');
	}

	if (!empty($localErrors)) {
		foreach ($localErrors as $localError) {
			$uploadErrors[] = $langs->trans('UploadErrorForPiece', $langs->trans($definition['label']), $localError);
		}
		return -1;
	}

	$uploadDir = procedurespvGetRaccordementUploadDir($object);
	if ($uploadDir === '' || dol_mkdir($uploadDir) < 0) {
		$uploadErrors[] = $langs->trans('UploadDirectoryUnavailable');
		return -1;
	}

	$storedFilename = $definition['code'].'_'.dol_print_date(dol_now(), '%Y%m%d%H%M%S').'_'.dol_sanitizeFileName($originalName);
	$destPath = $uploadDir.'/'.$storedFilename;
	$moveResult = dol_move_uploaded_file($tmpName, $destPath, 1, 0, $uploadErrorCode);
	if (!is_int($moveResult) || $moveResult <= 0) {
		$moveError = is_string($moveResult) && $moveResult !== '' ? $moveResult : 'UploadMoveFailed';
		$uploadErrors[] = $langs->trans($moveError);
		return -1;
	}
	if ($moveResult === 2) {
		$storedFilename .= '.noexe';
		$destPath .= '.noexe';
	}

	$piece = new Piece($db);
	$uploadedPieceId = $piece->createOrUpdateUploaded($object, $definition['code'], $langs->transnoentitiesnoconv($definition['label']), 'client', $uploadDir, $storedFilename, (int) $definition['required'], (int) $publicLink->id);
	if ($uploadedPieceId <= 0) {
		dol_delete_file($destPath);
		$uploadErrors[] = $piece->error;
		return -1;
	}

	return $uploadedPieceId;
}

$publicToken = GETPOST('public_token', 'alphanohtml');
$action = GETPOST('action', 'aZ09');
if ($action === 'submit_collecte' && GETPOSTINT('save_for_mobile') === 1) {
	$action = 'save_for_mobile';
}
$submissionDone = false;
$mobileSaveNotice = GETPOSTINT('saved_for_mobile') === 1;

if (!isModEnabled('procedurespv')) {
	$publicToken = '';
}

$publicLink = new PublicLink($db);
$linkLoaded = $publicToken !== '' ? $publicLink->fetchByToken($publicToken, PublicLink::TYPE_COLLECTE_RACCORDEMENT) : 0;
$object = new Raccordement($db);
$centralePVAdapter = new CentralePVAdapter($db);
$centraleSourceSiteData = array();
$centraleChangedFields = array();
$linkObjectLoaded = false;
if ($linkLoaded > 0) {
	$result = $object->fetch((int) $publicLink->fk_raccordement, null, 0);
	if ($result <= 0 || (int) $object->entity !== (int) $publicLink->entity) {
		$linkLoaded = 0;
	} else {
		$linkObjectLoaded = true;
		$object->oldcopy = clone $object;
		$centraleSourceSiteData = $centralePVAdapter->getRaccordementSourceSiteData($object);
		$centraleChangedFields = $centralePVAdapter->prefillRaccordementSiteData($object);
	}
}
$linkExpired = $linkLoaded > 0 && !empty($publicLink->date_expiration) && (int) $publicLink->date_expiration < dol_now();
$linkUsable = $linkObjectLoaded && !$linkExpired && $publicLink->isUsable();
$submittedLinkAvailable = $linkObjectLoaded && !$linkExpired && (int) $publicLink->status === PublicLink::STATUS_SUBMITTED;
$submissionDone = $submittedLinkAvailable;

if ($action === 'lookup_siret') {
	header('Content-Type: application/json; charset=UTF-8');
	if (!$linkUsable) {
		http_response_code(403);
		echo json_encode(array('result' => array()));
		exit;
	}
	$synchronizer = new BeneficiarySync($db);
	echo json_encode(array('result' => $synchronizer->getPrefillBySiret(GETPOST('siret', 'alphanohtml'), (int) $object->entity, (int) $object->fk_soc)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

if ($action === 'download_mandat') {
	if (!$submittedLinkAvailable) {
		accessforbidden($langs->trans('PublicLinkUnavailable'));
	}

	$signature = new Signature($db);
	$result = $signature->fetchForRevision((int) $object->id, (int) $publicLink->id);
	$signatureFile = $result > 0 ? $signature->filepath.'/'.$signature->filename : '';
	$expectedDir = procedurespvGetRaccordementUploadDir($object);
	$realSignatureFile = $signatureFile !== '' ? realpath($signatureFile) : false;
	$realExpectedDir = $expectedDir !== '' ? realpath($expectedDir) : false;
	if ($realSignatureFile === false || $realExpectedDir === false || strpos($realSignatureFile, rtrim($realExpectedDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) !== 0) {
		accessforbidden($langs->trans('ErrorFileNotFound'));
	}

	top_httphead('application/pdf');
	header('Content-Disposition: attachment; filename="'.basename($realSignatureFile).'"');
	$fileSize = filesize($realSignatureFile);
	if (is_int($fileSize)) {
		header('Content-Length: '.$fileSize);
	}
	readfile($realSignatureFile);
	$db->close();
	exit;
}

// Both form actions must preserve the posted values when the page is redisplayed.
$isCollecteFormPost = in_array($action, array('save_for_mobile', 'submit_collecte'), true);
$beneficiaryStatuses = procedurespvPublicGetBeneficiaryStatuses();
$formClientType = $isCollecteFormPost ? GETPOST('client_type', 'alphanohtml') : 'particulier';
$formClientType = $formClientType === 'association' ? 'administration' : $formClientType;
if (!isset($beneficiaryStatuses[$formClientType])) {
	$formClientType = 'particulier';
}
$formClientName = $isCollecteFormPost ? GETPOST('client_name', 'restricthtml') : '';
$formClientSiret = $isCollecteFormPost ? GETPOST('client_siret', 'alphanohtml') : '';
$formClientEmail = $isCollecteFormPost ? GETPOST('client_email', 'restricthtml') : (string) $publicLink->email_destinataire;
$formClientPhone = $isCollecteFormPost ? GETPOST('client_phone', 'alphanohtml') : '';
$formCompanyWithoutSiret = $isCollecteFormPost ? GETPOSTINT('company_without_siret') : 0;
$formCompanyInseeCode = $isCollecteFormPost ? GETPOST('company_insee_code', 'alphanohtml') : '';
$formCompanyCapital = $isCollecteFormPost ? GETPOST('company_capital', 'alphanohtml') : '';
$formCompanyLegalForm = $isCollecteFormPost ? GETPOSTINT('company_legal_form') : 0;
$formPublicEngagementCode = $isCollecteFormPost ? GETPOST('public_engagement_code', 'alphanohtml') : '';
$formPublicServiceCode = $isCollecteFormPost ? GETPOST('public_service_code', 'alphanohtml') : '';
$formRepresentativeFunction = $isCollecteFormPost ? GETPOST('representative_function', 'restricthtml') : '';
$formBeneficiaryCivility = $isCollecteFormPost ? GETPOST('beneficiary_civility', 'alphanohtml') : '';
$formRepresentativeLastname = $isCollecteFormPost ? GETPOST('representative_lastname', 'restricthtml') : '';
$formRepresentativeFirstname = $isCollecteFormPost ? GETPOST('representative_firstname', 'restricthtml') : '';
$formRepresentativeMobile = $isCollecteFormPost ? GETPOST('representative_mobile', 'alphanohtml') : '';
$legacyBeneficiaryStreetNumber = '';
$formHeadquartersAddress = $isCollecteFormPost ? GETPOST('headquarters_address', 'restricthtml') : '';
$formBeneficiaryAddressComplement = $isCollecteFormPost ? GETPOST('beneficiary_address_complement', 'restricthtml') : '';
$formHeadquartersZip = $isCollecteFormPost ? GETPOST('headquarters_zip', 'alphanohtml') : '';
$formHeadquartersTown = $isCollecteFormPost ? GETPOST('headquarters_town', 'restricthtml') : '';
$formBeneficiaryTownInseeCode = $isCollecteFormPost ? GETPOST('beneficiary_town_insee_code', 'alphanohtml') : '';
$formBeneficiaryCountryId = $isCollecteFormPost ? GETPOSTINT('beneficiary_country_id') : (!empty($mysoc->country_id) ? (int) $mysoc->country_id : 0);
$formBeneficiaryCedex = $isCollecteFormPost ? GETPOST('beneficiary_cedex', 'restricthtml') : '';
$formProducerIsBuildingOwner = $isCollecteFormPost ? GETPOST('producer_is_building_owner', 'alphanohtml') : 'yes';
$formBuildingOwnerName = $isCollecteFormPost ? GETPOST('building_owner_name', 'restricthtml') : '';
$formBuildingAlreadyBuilt = $isCollecteFormPost ? GETPOST('building_already_built', 'alphanohtml') : 'yes';
$formSiteName = $isCollecteFormPost ? GETPOST('site_name', 'restricthtml') : (string) $object->site_name_snapshot;
$formProductionSiteSiret = $isCollecteFormPost ? GETPOST('production_site_siret', 'alphanohtml') : '';
$formSiteAddress = $isCollecteFormPost ? GETPOST('site_address', 'restricthtml') : (string) $object->site_address_snapshot;
$formSiteZip = $isCollecteFormPost ? GETPOST('site_zip', 'alphanohtml') : (string) $object->site_zip_snapshot;
$formSiteTown = $isCollecteFormPost ? GETPOST('site_town', 'restricthtml') : (string) $object->site_town_snapshot;
$formPrm = $isCollecteFormPost ? GETPOST('prm', 'alphanohtml') : (string) $object->prm;
$formTypeReseau = $isCollecteFormPost ? GETPOST('type_reseau', 'alphanohtml') : (string) $object->type_reseau;
$formSiteAlreadyConnected = $isCollecteFormPost ? GETPOST('site_already_connected', 'alphanohtml') : 'yes';
$formExistingConnectionType = $isCollecteFormPost ? GETPOST('existing_connection_type', 'alphanohtml') : 'bt_soutirage';
$formPdlChoice = $isCollecteFormPost ? GETPOST('pdl_choice', 'alphanohtml') : 'new_pdl';
$formPuissanceSouscrite = $isCollecteFormPost ? GETPOST('puissance_souscrite', 'alphanohtml') : (string) $object->puissance_souscrite;
$formPdlContractHolder = $isCollecteFormPost ? GETPOST('pdl_contract_holder', 'restricthtml') : '';
$formTypeExploitation = $isCollecteFormPost ? GETPOST('type_exploitation', 'alphanohtml') : (string) $object->type_exploitation;
$formPuissanceInstallee = $isCollecteFormPost ? GETPOST('puissance_installee_kwc', 'alphanohtml') : (string) $object->puissance_installee_kwc;
$formPuissanceInjection = $isCollecteFormPost ? GETPOST('puissance_injection_kva', 'alphanohtml') : (string) $object->puissance_injection_kva;
$formNoRelatedProjectAttestation = $isCollecteFormPost ? GETPOST('no_related_project_attestation', 'alphanohtml') : 'yes';
$formRelatedProjectReferences = $isCollecteFormPost ? GETPOST('related_project_references', 'restricthtml') : '';
$formEnedisRequestType = $isCollecteFormPost ? GETPOST('enedis_request_type', 'alphanohtml') : 'enedis_full';
$formSignataireNom = $isCollecteFormPost ? GETPOST('signataire_nom', 'restricthtml') : '';
$formMandateSignatureTown = $isCollecteFormPost ? GETPOST('mandate_signature_town', 'restricthtml') : '';
$formMandatePowers = array();
foreach (procedurespvPublicGetMandatePowerDefinitions() as $powerCode => $powerDefinition) {
	$formMandatePowers[$powerCode] = $isCollecteFormPost ? GETPOSTINT($powerDefinition['input']) : 0;
}

$currentPayloadIsMobileDraft = false;

// A fresh public link is a new revision prefilled from the last submitted revision.
if (!$isCollecteFormPost) {
	$prefillPayload = $publicLink->getPayloadArray();
	$currentPayloadIsMobileDraft = !empty($prefillPayload['draft_saved_for_mobile']);
	if (empty($prefillPayload) && $linkObjectLoaded) {
		$previousLink = new PublicLink($db);
		if ($previousLink->fetchLatestSubmittedForRaccordement((int) $object->id, (int) $publicLink->id) > 0) {
			$prefillPayload = $previousLink->getPayloadArray();
			$currentPayloadIsMobileDraft = false;
		}
	}
	if (!empty($prefillPayload)) {
		$companyPayload = isset($prefillPayload['company']) && is_array($prefillPayload['company']) ? $prefillPayload['company'] : array();
		$publicEntityPayload = isset($prefillPayload['public_entity']) && is_array($prefillPayload['public_entity']) ? $prefillPayload['public_entity'] : array();
		$contactPayload = isset($prefillPayload['beneficiary_contact']) && is_array($prefillPayload['beneficiary_contact']) ? $prefillPayload['beneficiary_contact'] : array();
		$buildingPayload = isset($prefillPayload['building']) && is_array($prefillPayload['building']) ? $prefillPayload['building'] : array();
		$sitePayload = isset($prefillPayload['site']) && is_array($prefillPayload['site']) ? $prefillPayload['site'] : array();
		$productionSitePayload = isset($prefillPayload['production_site']) && is_array($prefillPayload['production_site']) ? $prefillPayload['production_site'] : array();
		$productionPayload = isset($prefillPayload['production']) && is_array($prefillPayload['production']) ? $prefillPayload['production'] : array();
		$mandatePayload = isset($prefillPayload['mandate']) && is_array($prefillPayload['mandate']) ? $prefillPayload['mandate'] : array();
		$formClientType = (string) ($prefillPayload['beneficiary_status'] ?? $prefillPayload['client_type'] ?? $formClientType);
		$formClientName = (string) ($prefillPayload['client_name'] ?? $formClientName);
		$formClientSiret = (string) ($prefillPayload['client_siret'] ?? $formClientSiret);
		$formClientEmail = (string) ($prefillPayload['client_email'] ?? $formClientEmail);
		$formClientPhone = (string) ($prefillPayload['client_phone'] ?? $formClientPhone);
		$formCompanyWithoutSiret = !empty($companyPayload['without_siret']) ? 1 : 0;
		$formCompanyInseeCode = (string) ($companyPayload['insee_code'] ?? '');
		$formCompanyCapital = (string) ($companyPayload['capital'] ?? '');
		$formCompanyLegalForm = (int) ($companyPayload['legal_form'] ?? 0);
		$formPublicEngagementCode = (string) ($publicEntityPayload['engagement_code'] ?? '');
		$formPublicServiceCode = (string) ($publicEntityPayload['service_code'] ?? '');
		$formBeneficiaryCivility = (string) ($contactPayload['civility'] ?? '');
		$formRepresentativeFunction = (string) ($contactPayload['function'] ?? '');
		$formRepresentativeLastname = (string) ($contactPayload['lastname'] ?? '');
		$formRepresentativeFirstname = (string) ($contactPayload['firstname'] ?? '');
		$formRepresentativeMobile = (string) ($contactPayload['mobile'] ?? '');
		$legacyBeneficiaryStreetNumber = (string) ($contactPayload['street_number'] ?? '');
		$formHeadquartersAddress = (string) ($contactPayload['address'] ?? '');
		$formBeneficiaryAddressComplement = (string) ($contactPayload['address_complement'] ?? '');
		$formHeadquartersZip = (string) ($contactPayload['zip'] ?? '');
		$formHeadquartersTown = (string) ($contactPayload['town'] ?? '');
		$formBeneficiaryTownInseeCode = (string) ($contactPayload['town_insee_code'] ?? '');
		$formBeneficiaryCountryId = (int) ($contactPayload['country_id'] ?? $formBeneficiaryCountryId);
		$formBeneficiaryCedex = (string) ($contactPayload['cedex'] ?? '');
		$formProducerIsBuildingOwner = (string) ($buildingPayload['producer_is_building_owner'] ?? $formProducerIsBuildingOwner);
		$formBuildingOwnerName = (string) ($buildingPayload['building_owner_name'] ?? '');
		$formBuildingAlreadyBuilt = (string) ($buildingPayload['building_already_built'] ?? $formBuildingAlreadyBuilt);
		$formSiteName = (string) ($sitePayload['name'] ?? $formSiteName);
		$formSiteAddress = (string) ($sitePayload['address'] ?? $formSiteAddress);
		$formSiteZip = (string) ($sitePayload['zip'] ?? $formSiteZip);
		$formSiteTown = (string) ($sitePayload['town'] ?? $formSiteTown);
		$formProductionSiteSiret = (string) ($productionSitePayload['siret'] ?? '');
		$formSiteAlreadyConnected = (string) ($productionSitePayload['already_connected'] ?? $formSiteAlreadyConnected);
		$formExistingConnectionType = (string) ($productionSitePayload['existing_connection_type'] ?? $formExistingConnectionType);
		$formPdlChoice = (string) ($productionSitePayload['pdl_choice'] ?? $formPdlChoice);
		$formPuissanceSouscrite = (string) ($productionSitePayload['subscribed_power'] ?? $formPuissanceSouscrite);
		$formPdlContractHolder = (string) ($productionSitePayload['pdl_contract_holder'] ?? '');
		$formPrm = (string) ($productionPayload['prm'] ?? $formPrm);
		$formTypeReseau = (string) ($productionPayload['network_type'] ?? $formTypeReseau);
		$formTypeExploitation = (string) ($productionPayload['exploitation_type'] ?? $formTypeExploitation);
		$formPuissanceInstallee = (string) ($productionPayload['installed_power_kwc'] ?? $formPuissanceInstallee);
		$formPuissanceInjection = (string) ($productionPayload['injection_power_kva'] ?? $formPuissanceInjection);
		$formNoRelatedProjectAttestation = (string) ($productionPayload['no_related_project_attestation'] ?? $formNoRelatedProjectAttestation);
		$formRelatedProjectReferences = (string) ($productionPayload['related_project_references'] ?? '');
		$formEnedisRequestType = (string) ($productionPayload['enedis_request_type'] ?? $formEnedisRequestType);
		$formSignataireNom = (string) ($mandatePayload['signer_name'] ?? $formSignataireNom);
		$formMandateSignatureTown = (string) ($mandatePayload['signature_town'] ?? $formMandateSignatureTown);
		$mandatePowersPayload = isset($mandatePayload['powers']) && is_array($mandatePayload['powers']) ? $mandatePayload['powers'] : array();
		foreach (procedurespvPublicGetMandatePowerDefinitions() as $powerCode => $powerDefinition) {
			$formMandatePowers[$powerCode] = !empty($mandatePowersPayload[$powerCode]) ? 1 : 0;
		}
	}
}

if ($formSignataireNom === '') {
	$formSignataireNom = trim($formRepresentativeFirstname.' '.$formRepresentativeLastname);
}
if ($formMandateSignatureTown === '') {
	$formMandateSignatureTown = $formHeadquartersTown;
}

// A linked Centrale remains authoritative over an older collection revision.
if (!$isCollecteFormPost && !$currentPayloadIsMobileDraft && !empty($centraleSourceSiteData)) {
	$formSiteName = isset($centraleSourceSiteData['site_name']) ? (string) $centraleSourceSiteData['site_name'] : $formSiteName;
	$formSiteAddress = isset($centraleSourceSiteData['address']) ? (string) $centraleSourceSiteData['address'] : $formSiteAddress;
	$formSiteZip = isset($centraleSourceSiteData['zip']) ? (string) $centraleSourceSiteData['zip'] : $formSiteZip;
	$formSiteTown = isset($centraleSourceSiteData['town']) ? (string) $centraleSourceSiteData['town'] : $formSiteTown;
	$formPrm = isset($centraleSourceSiteData['prm']) ? (string) $centraleSourceSiteData['prm'] : $formPrm;
	$formPuissanceInstallee = isset($centraleSourceSiteData['puissance_installee_kwc']) ? (string) $centraleSourceSiteData['puissance_installee_kwc'] : $formPuissanceInstallee;
	$formPuissanceInjection = isset($centraleSourceSiteData['puissance_injection_kva']) ? (string) $centraleSourceSiteData['puissance_injection_kva'] : $formPuissanceInjection;
}

if ($legacyBeneficiaryStreetNumber !== '') {
	$legacyAddressPrefix = trim($legacyBeneficiaryStreetNumber).' ';
	if (strncmp($formHeadquartersAddress, $legacyAddressPrefix, strlen($legacyAddressPrefix)) !== 0) {
		$formHeadquartersAddress = trim($legacyAddressPrefix.$formHeadquartersAddress);
	}
}

if ($linkUsable && !$isCollecteFormPost) {
	$ip = function_exists('getUserRemoteIP') ? getUserRemoteIP() : (isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '');
	$userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
	$publicLink->logAccess($ip, $userAgent);
	if (empty($object->date_collecte_ouverture) || !empty($centraleChangedFields)) {
		$changedFields = $centraleChangedFields;
		if (empty($object->date_collecte_ouverture)) {
			$object->date_collecte_ouverture = dol_now();
			$changedFields[] = 'date_collecte_ouverture';
		}
		$object->context['trigger_reason'] = !empty($centraleChangedFields) ? 'centralepv_site_prefill' : 'public_collecte_opened';
		$object->context['changed_fields'] = array_values(array_unique($changedFields));
		if ($object->update($user) <= 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}
}

if ($linkUsable && in_array($action, array('save_for_mobile', 'submit_collecte'), true)) {
	if (!GETPOST('token', 'alpha') || (function_exists('checkToken') && !checkToken())) {
		accessforbidden($langs->trans('ErrorBadToken'));
	}
	$isSaveForMobile = $action === 'save_for_mobile';

	$clientType = $formClientType;
	$clientName = $formClientName;
	$clientSiret = preg_replace('/\D+/', '', $formClientSiret);
	$clientSiret = is_string($clientSiret) ? $clientSiret : '';
	$clientEmail = $formClientEmail;
	$clientPhone = $formClientPhone;
	$companyWithoutSiret = $clientType === 'societe' && $formCompanyWithoutSiret === 1;
	$companyInseeCode = $formCompanyInseeCode;
	$companyCapital = $formCompanyCapital;
	$companyLegalForm = (int) $formCompanyLegalForm;
	$publicEngagementCode = $formPublicEngagementCode;
	$publicServiceCode = $formPublicServiceCode;
	$representativeFunction = $formRepresentativeFunction;
	$beneficiaryCivility = $formBeneficiaryCivility;
	$representativeLastname = $formRepresentativeLastname;
	$representativeFirstname = $formRepresentativeFirstname;
	$representativeMobile = $formRepresentativeMobile;
	$headquartersAddress = $formHeadquartersAddress;
	$beneficiaryAddressComplement = $formBeneficiaryAddressComplement;
	$headquartersZip = $formHeadquartersZip;
	$headquartersTown = $formHeadquartersTown;
	$beneficiaryTownInseeCode = $formBeneficiaryTownInseeCode;
	$beneficiaryCountryId = (int) $formBeneficiaryCountryId;
	$beneficiaryCedex = $formBeneficiaryCedex;
	$producerIsBuildingOwner = $formProducerIsBuildingOwner;
	$buildingOwnerName = $formBuildingOwnerName;
	$buildingAlreadyBuilt = $formBuildingAlreadyBuilt;
	$siteName = $formSiteName;
	$productionSiteSiret = preg_replace('/\D+/', '', $formProductionSiteSiret);
	$productionSiteSiret = is_string($productionSiteSiret) ? $productionSiteSiret : '';
	$siteAddress = $formSiteAddress;
	$siteZip = $formSiteZip;
	$siteTown = $formSiteTown;
	$prm = $formPrm;
	$typeReseau = $formTypeReseau;
	$siteAlreadyConnected = $formSiteAlreadyConnected;
	$existingConnectionType = $formExistingConnectionType;
	$pdlChoice = $formPdlChoice;
	$puissanceSouscrite = $formPuissanceSouscrite;
	$pdlContractHolder = $formPdlContractHolder;
	$typeExploitation = $formTypeExploitation;
	$puissanceInstallee = (float) price2num($formPuissanceInstallee);
	$puissanceInjection = (float) price2num($formPuissanceInjection);
	$noRelatedProjectAttestation = $formNoRelatedProjectAttestation;
	$relatedProjectReferences = $formRelatedProjectReferences;
	$enedisRequestType = $formEnedisRequestType;
	$signataireNom = $formSignataireNom;
	$signataireFonction = $representativeFunction;
	$signataireEmail = $clientEmail;
	$mandateSignatureTown = $formMandateSignatureTown;
	$mandatePowers = $formMandatePowers;
	$signatureDataUrl = GETPOST('signature_data_url', 'restricthtml');
	$uploadErrors = array();
	$uploadedPieceIds = array();
	$existingPayload = $publicLink->getPayloadArray();
	if (isset($existingPayload['uploaded_piece_ids']) && is_array($existingPayload['uploaded_piece_ids'])) {
		foreach ($existingPayload['uploaded_piece_ids'] as $pieceCode => $pieceId) {
			if (is_string($pieceCode) && (int) $pieceId > 0) {
				$uploadedPieceIds[$pieceCode] = (int) $pieceId;
			}
		}
	}
	$signatureId = 0;

	if ($clientType === 'particulier') {
		$clientName = trim($representativeFirstname.' '.$representativeLastname);
		$clientSiret = '';
	} elseif ($clientType !== 'societe') {
		$companyWithoutSiret = false;
	}
	if ($clientType !== 'societe') {
		$companyInseeCode = '';
		$companyCapital = '';
		$companyLegalForm = 0;
	}
	if ($clientType !== 'collectivite') {
		$publicEngagementCode = '';
		$publicServiceCode = '';
	}
	if ($clientType !== 'societe' && $clientType !== 'collectivite') {
		$representativeFunction = '';
	}

	if ($signataireNom === '' && trim($representativeFirstname.' '.$representativeLastname) !== '') {
		$signataireNom = trim($representativeFirstname.' '.$representativeLastname);
	}
	$publicSummary = array(
		'beneficiary_status' => $clientType,
		'client_type' => $clientType,
		'client_name' => $clientName,
		'client_siret' => $clientSiret,
		'client_email' => $clientEmail,
		'client_phone' => $clientPhone,
		'company' => array(
			'without_siret' => $companyWithoutSiret,
			'insee_code' => $companyInseeCode,
			'capital' => $companyCapital,
			'legal_form' => $companyLegalForm,
		),
		'public_entity' => array(
			'engagement_code' => $publicEngagementCode,
			'service_code' => $publicServiceCode,
		),
		'beneficiary_contact' => array(
			'civility' => $beneficiaryCivility,
			'function' => $representativeFunction,
			'lastname' => $representativeLastname,
			'firstname' => $representativeFirstname,
			'mobile' => $representativeMobile,
			'address' => $headquartersAddress,
			'address_complement' => $beneficiaryAddressComplement,
			'zip' => $headquartersZip,
			'town' => $headquartersTown,
			'town_insee_code' => $beneficiaryTownInseeCode,
			'country_id' => $beneficiaryCountryId,
			'cedex' => $beneficiaryCedex,
		),
		'building' => array(
			'producer_is_building_owner' => $producerIsBuildingOwner,
			'building_owner_name' => $buildingOwnerName,
			'building_already_built' => $buildingAlreadyBuilt,
		),
		'site' => array(
			'name' => $siteName,
			'address' => $siteAddress,
			'zip' => $siteZip,
			'town' => $siteTown,
		),
		'production_site' => array(
			'siret' => $productionSiteSiret,
			'already_connected' => $siteAlreadyConnected,
			'existing_connection_type' => $existingConnectionType,
			'pdl_choice' => $pdlChoice,
			'subscribed_power' => $puissanceSouscrite,
			'pdl_contract_holder' => $pdlContractHolder,
		),
		'production' => array(
			'prm' => $prm,
			'network_type' => $typeReseau,
			'exploitation_type' => $typeExploitation,
			'installed_power_kwc' => $puissanceInstallee,
			'injection_power_kva' => $puissanceInjection,
			'no_related_project_attestation' => $noRelatedProjectAttestation,
			'related_project_references' => $relatedProjectReferences,
			'enedis_request_type' => $enedisRequestType,
		),
		'mandate' => array(
			'signer_name' => $signataireNom,
			'signature_town' => $mandateSignatureTown,
			'powers' => $mandatePowers,
		),
		'uploaded_piece_ids' => $uploadedPieceIds,
	);
	if ($isSaveForMobile) {
		$publicSummary['draft_saved_for_mobile'] = dol_now();
	}

	$collectionService = new CollectionService($db);
	if ($isSaveForMobile) {
		if ($collectionService->prelistRevision($object, $publicLink, $publicSummary, $langs, false) < 0) {
			$uploadErrors[] = $collectionService->error;
		}
		if (empty($uploadErrors)) {
			foreach (procedurespvPublicGetPieceDefinitions($clientType, $pdlChoice, $siteAlreadyConnected) as $pieceDefinition) {
				$uploadedPieceId = procedurespvPublicStoreUploadedPiece($langs, $object, $publicLink, $pieceDefinition, $uploadErrors);
				if ($uploadedPieceId > 0) {
					$uploadedPieceIds[$pieceDefinition['code']] = $uploadedPieceId;
				}
			}
			$publicSummary['uploaded_piece_ids'] = $uploadedPieceIds;
		}
		$result = empty($uploadErrors) ? $publicLink->savePayload($publicSummary) : -1;
		if ($result > 0) {
			$workflowUser = procedurespvPublicGetWorkflowUser($db, $object, $user);
			$agendaUser = is_object($workflowUser) ? $workflowUser : $user;
			$triggerResult = is_object($agendaUser)
				? $object->triggerUserAction($agendaUser, 'public_collecte_saved_mobile', array('public_payload', 'pieces'))
				: 0;
			if ($triggerResult >= 0) {
				$redirectUrl = dol_buildpath('/procedurespv/public/raccordement_collecte.php', 1).'?public_token='.urlencode($publicToken).'&saved_for_mobile=1#public-section-mandat';
				header('Location: '.$redirectUrl);
				$db->close();
				exit;
			}
			setEventMessages($object->error, $object->errors, 'errors');
		}
		if (!empty($uploadErrors)) {
			setEventMessages('', $uploadErrors, 'errors');
		} else {
			setEventMessages($langs->trans($publicLink->error !== '' ? $publicLink->error : 'Error'), null, 'errors');
		}
	}
}

if ($linkUsable && $action === 'submit_collecte') {
	$object->site_name_snapshot = $siteName;
	$object->site_address_snapshot = $siteAddress;
	$object->site_zip_snapshot = $siteZip;
	$object->site_town_snapshot = $siteTown;
	$object->prm = $prm;
	$object->type_reseau = $typeReseau;
	$object->puissance_souscrite = $puissanceSouscrite;
	$object->type_exploitation = $typeExploitation;
	$equipmentService = new RaccordementEquipment($db);
	if (!$equipmentService->hasModules((int) $object->id)) {
		$object->puissance_installee_kwc = $puissanceInstallee;
	}
	$object->puissance_injection_kva = $puissanceInjection;
	$object->date_collecte_soumission = dol_now();
	$object->date_mandat_signature = dol_now();
	$object->status = 4;
	$object->context['trigger_reason'] = 'public_collecte_submitted';
	$object->context['changed_fields'] = array('status', 'date_collecte_soumission', 'date_mandat_signature', 'site_name_snapshot', 'site_address_snapshot', 'site_zip_snapshot', 'site_town_snapshot', 'prm', 'type_reseau', 'puissance_souscrite', 'type_exploitation', 'puissance_installee_kwc', 'puissance_injection_kva');
	$isNonIndividual = $clientType !== 'particulier';
	if ($isNonIndividual && !($clientType === 'societe' && $companyWithoutSiret) && $clientSiret === '') {
		$uploadErrors[] = $langs->trans('BeneficiarySiretRequired');
	}
	$requiredBeneficiaryFields = array(
		'beneficiary_civility' => array($beneficiaryCivility, 'BeneficiaryCivility'),
		'client_email' => array($clientEmail, 'Email'),
		'representative_lastname' => array($representativeLastname, 'BeneficiaryLastname'),
		'representative_firstname' => array($representativeFirstname, 'BeneficiaryFirstname'),
		'headquarters_address' => array($headquartersAddress, 'BeneficiaryAddress'),
		'headquarters_zip' => array($headquartersZip, 'Zip'),
		'headquarters_town' => array($headquartersTown, 'Town'),
		'beneficiary_town_insee_code' => array($beneficiaryTownInseeCode, 'BeneficiaryTownInseeCode'),
		'client_phone' => array($clientPhone, 'Phone'),
		'representative_mobile' => array($representativeMobile, 'PhoneMobile'),
	);
	if ($isNonIndividual) {
		$requiredBeneficiaryFields['client_name'] = array($clientName, 'BeneficiaryOrganizationName');
	}
	if ($clientType === 'societe' || $clientType === 'collectivite') {
		$requiredBeneficiaryFields['representative_function'] = array($representativeFunction, 'BeneficiaryRepresentativeFunction');
	}
	foreach ($requiredBeneficiaryFields as $requiredBeneficiaryField) {
		if (trim((string) $requiredBeneficiaryField[0]) === '') {
			$uploadErrors[] = $langs->trans('PublicRequiredFieldMissing', $langs->trans($requiredBeneficiaryField[1]));
		}
	}
	if ($clientType === 'societe') {
		$requiredCompanyFields = array(
			'company_insee_code' => array($companyInseeCode, 'CompanyInseeCode'),
			'company_capital' => array($companyCapital, 'CompanyCapital'),
			'company_legal_form' => array($companyLegalForm, 'CompanyLegalForm'),
			'producer_is_building_owner' => array($producerIsBuildingOwner, 'ProducerIsBuildingOwner'),
			'building_already_built' => array($buildingAlreadyBuilt, 'BuildingAlreadyBuilt'),
			'site_name' => array($siteName, 'SiteName'),
			'production_site_siret' => array($productionSiteSiret, 'ProductionSiteSiret'),
			'site_address' => array($siteAddress, 'Address'),
			'site_zip' => array($siteZip, 'Zip'),
			'site_town' => array($siteTown, 'Town'),
			'site_already_connected' => array($siteAlreadyConnected, 'SiteAlreadyConnected'),
			'type_exploitation' => array($typeExploitation, 'ExploitationType'),
			'no_related_project_attestation' => array($noRelatedProjectAttestation, 'NoRelatedProjectAttestation'),
			'enedis_request_type' => array($enedisRequestType, 'EnedisRequestType'),
		);
		if ($producerIsBuildingOwner === 'no') {
			$requiredCompanyFields['building_owner_name'] = array($buildingOwnerName, 'BuildingOwnerName');
		}
		if ($siteAlreadyConnected === 'yes') {
			$requiredCompanyFields['existing_connection_type'] = array($existingConnectionType, 'ExistingConnectionType');
			$requiredCompanyFields['pdl_choice'] = array($pdlChoice, 'PdlChoice');
		}
		if ($siteAlreadyConnected === 'yes' && $pdlChoice === 'existing_same_legal_entity') {
			$requiredCompanyFields['puissance_souscrite'] = array($puissanceSouscrite, 'SubscribedPower');
			$requiredCompanyFields['prm'] = array($prm, 'PRM');
			$requiredCompanyFields['pdl_contract_holder'] = array($pdlContractHolder, 'PdlContractHolder');
		}
		if ($noRelatedProjectAttestation === 'no') {
			$requiredCompanyFields['related_project_references'] = array($relatedProjectReferences, 'RelatedProjectReferences');
		}
		foreach ($requiredCompanyFields as $requiredCompanyFieldName => $requiredCompanyField) {
			$isMissing = trim((string) $requiredCompanyField[0]) === '';
			if ($requiredCompanyFieldName === 'company_legal_form' && (int) $requiredCompanyField[0] <= 0) {
				$isMissing = true;
			}
			if ($isMissing) {
				$uploadErrors[] = $langs->trans('PublicRequiredFieldMissing', $langs->trans($requiredCompanyField[1]));
			}
		}
		if ($productionSiteSiret !== '' && !preg_match('/^\d{14}$/', $productionSiteSiret)) {
			$uploadErrors[] = $langs->trans('ProductionSiteSiretInvalid');
		}
	}
	if ($clientSiret !== '' && !preg_match('/^\d{14}$/', $clientSiret)) {
		$uploadErrors[] = $langs->trans('BeneficiarySiretInvalid');
	} elseif ($clientSiret !== '') {
		// Reject an unrelated existing beneficiary before storing any signed documents.
		$beneficiaryCheck = new BeneficiarySync($db);
		$beneficiaryCheck->findForCollection($clientSiret, $object->entity, $object->fk_soc);
		if ($beneficiaryCheck->error !== '') {
			$uploadErrors[] = $langs->trans($beneficiaryCheck->error);
		}
	}
	foreach (procedurespvPublicGetMandatePowerDefinitions() as $powerCode => $powerDefinition) {
		if (empty($mandatePowers[$powerCode])) {
			$uploadErrors[] = $langs->trans('MandatAllPowersRequired');
			break;
		}
	}
	if ($signataireNom === '' || $mandateSignatureTown === '') {
		$uploadErrors[] = $langs->trans('MandatSignerRequired');
	}
	if (strpos($signatureDataUrl, 'data:image/png;base64,') !== 0 || strlen($signatureDataUrl) > 1200000) {
		$uploadErrors[] = $langs->trans('MandatSignatureRequired');
	}

	// Store files only after validating all non-file inputs, so an invalid form does not create partial documents.
	if (empty($uploadErrors)) {
		if ($collectionService->prelistRevision($object, $publicLink, $publicSummary, $langs, false) < 0) {
			$uploadErrors[] = $collectionService->error;
		}
		foreach (procedurespvPublicGetPieceDefinitions($clientType, $pdlChoice, $siteAlreadyConnected) as $pieceDefinition) {
			$uploadedPieceId = procedurespvPublicStoreUploadedPiece($langs, $object, $publicLink, $pieceDefinition, $uploadErrors);
			if ($uploadedPieceId > 0) {
				$uploadedPieceIds[$pieceDefinition['code']] = $uploadedPieceId;
			}
		}
		$publicSummary['uploaded_piece_ids'] = $uploadedPieceIds;
	}

	if (empty($uploadErrors)) {
		$uploadDir = procedurespvGetRaccordementUploadDir($object);
		$pdfModel = procedurespvLoadMandatEnedisPdfModel($db);
		$ip = function_exists('getUserRemoteIP') ? getUserRemoteIP() : (isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '');
		$userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
		if (!is_object($pdfModel) || !method_exists($pdfModel, 'write_file')) {
			$uploadErrors[] = $langs->trans('ErrorPdfNotGenerated');
		} else {
			$pdfFilename = $pdfModel->write_file($object, $langs, $uploadDir, array(
				'client_type' => $clientType,
				'client_name' => $clientName,
				'client_siret' => $clientSiret,
				'mandant_representative' => trim($beneficiaryCivility.' '.$representativeFirstname.' '.$representativeLastname),
				'mandant_address' => implode(', ', array_filter(array($headquartersAddress, $beneficiaryAddressComplement, trim($headquartersZip.' '.$headquartersTown)))),
				'signataire_nom' => $signataireNom,
				'signature_town' => $mandateSignatureTown,
				'mandate_power_sign_contracts' => (int) $mandatePowers['sign_contracts'],
				'mandate_power_pay_connection_costs' => (int) $mandatePowers['pay_connection_costs'],
				'mandate_power_execute_l342_6' => (int) $mandatePowers['execute_l342_6'],
				'mandate_power_sign_access_contract' => (int) $mandatePowers['sign_access_contract'],
				'signature_data_url' => $signatureDataUrl,
			));
			if ($pdfFilename === '') {
				$pdfModelProperties = get_object_vars($pdfModel);
				$errorKey = (!empty($pdfModelProperties['error']) && is_scalar($pdfModelProperties['error'])) ? (string) $pdfModelProperties['error'] : 'ErrorPdfNotGenerated';
				$uploadErrors[] = $langs->trans($errorKey);
			} else {
				$pdfHash = hash_file('sha256', $uploadDir.'/'.$pdfFilename);
				$signature = new Signature($db);
				$signatureId = $signature->createSignedMandate($object, array(
					'fk_publiclink' => (int) $publicLink->id,
					'signataire_nom' => $signataireNom,
					'signataire_fonction' => $signataireFonction,
					'signataire_email' => $signataireEmail,
					'signature_ip' => $ip,
					'signature_user_agent' => $userAgent,
					'filepath' => $uploadDir,
					'filename' => $pdfFilename,
					'pdf_hash' => is_string($pdfHash) ? $pdfHash : '',
				));
				if ($signatureId <= 0) {
					$uploadErrors[] = $signature->error;
				}
			}
		}
	}

	if (empty($uploadErrors)) {
		$publicSummary['signature_id'] = $signatureId;
		$beneficiarySync = new BeneficiarySync($db);
		$workflowUser = procedurespvPublicGetWorkflowUser($db, $object, $user);
		$result = is_object($workflowUser) ? $publicLink->savePayload($publicSummary) : -1;
		if ($result > 0) {
			if ($clientSiret !== '') {
				$result = $beneficiarySync->synchronize($object, $publicSummary, $workflowUser);
				if ($result > 0) {
					$triggerResult = $object->triggerUserAction(
						$workflowUser,
						'public_collecte_submitted',
						array('fk_soc', 'status', 'date_collecte_soumission', 'date_mandat_signature', 'site_name_snapshot', 'site_address_snapshot', 'site_zip_snapshot', 'site_town_snapshot', 'prm', 'type_reseau', 'puissance_souscrite', 'type_exploitation', 'puissance_installee_kwc', 'puissance_injection_kva'),
						$langs->transnoentitiesnoconv('AgendaCollecteSubmittedDetails')
					);
					if ($triggerResult < 0) {
						$result = -1;
					}
				}
			} else {
				$result = $object->update($workflowUser);
			}
		}
		if ($result > 0 && (int) $object->fk_centrale_pv > 0) {
			$result = $centralePVAdapter->updateSiteData((int) $object->fk_centrale_pv, array(
				'site_name' => $siteName,
				'address' => $siteAddress,
				'zip' => $siteZip,
				'town' => $siteTown,
				'prm' => $prm,
				'puissance_installee_kwc' => $puissanceInstallee,
				'puissance_injection_kva' => $puissanceInjection,
			), $workflowUser);
		}
		if ($result > 0) {
			$result = $publicLink->markSubmitted();
		}
		if ($result > 0) {
			$result = $collectionService->prelistRevision($object, $publicLink, $publicSummary, $langs, true);
		}
		if ($result > 0) {
			$linkUsable = false;
			$submissionDone = true;
			$submittedLinkAvailable = true;
			setEventMessages($langs->trans('PublicCollecteSubmitted'), null, 'mesgs');
		} else {
			$errorMessage = !is_object($workflowUser) ? 'PublicWorkflowUserUnavailable' : ($centralePVAdapter->error !== '' ? $centralePVAdapter->error : ($beneficiarySync->error !== '' ? $beneficiarySync->error : ($collectionService->error !== '' ? $collectionService->error : ($publicLink->error !== '' ? $publicLink->error : $object->error))));
			setEventMessages($langs->trans($errorMessage), null, 'errors');
		}
	} else {
		setEventMessages('', $uploadErrors, 'errors');
	}
}

$companyEntity = (int) $conf->entity;
if (!empty($object->entity)) {
	$companyEntity = (int) $object->entity;
} elseif (!empty($publicLink->entity)) {
	$companyEntity = (int) $publicLink->entity;
}
$companyLogoUrl = procedurespvPublicGetCompanyLogoUrl($companyEntity);
$companyLegalData = procedurespvPublicGetCompanyLegalData($companyEntity);

llxHeader('', $langs->trans('PublicCollecteTitle'), '', '', 0, 0, '', '', '', 'mod-procedurespv page-public-collecte');

print <<<'HTML'
<style>
body.page-public-collecte #id-container,
body.page-public-collecte #id-right {
	display: block;
	width: 100%;
}
body.page-public-collecte #id-right {
	padding-top: 0;
	padding-bottom: 0;
}
body.page-public-collecte div.fiche {
	margin-left: 0 !important;
	margin-right: 0 !important;
}
.public-procedurespv {
	--public-steps-height: 60px;
	box-sizing: border-box;
	display: flex;
	justify-content: center;
	width: 100%;
	max-width: none;
	min-height: calc(100vh - 70px);
	margin: 0;
	padding: clamp(18px, 4vw, 46px);
	background: linear-gradient(180deg, #f7fbfb 0%, #eef6f2 100%);
	color: #1f2933;
}
.public-procedurespv * {
	box-sizing: border-box;
}
.public-shell {
	flex: 0 1 1120px;
	width: min(1120px, 100%);
	margin: 0 auto;
}
.public-brandbar {
	display: flex;
	justify-content: center;
	align-items: center;
	margin-bottom: 20px;
}
.public-entity-logo {
	display: block;
	max-width: min(260px, 80vw);
	max-height: 78px;
	object-fit: contain;
}
.public-brand-name {
	font-size: 1.05rem;
	font-weight: 800;
	color: #172033;
}
.public-hero {
	display: grid;
	grid-template-columns: minmax(0, 1fr) minmax(220px, 300px);
	gap: clamp(16px, 3vw, 34px);
	align-items: end;
	margin-bottom: 24px;
}
.public-eyebrow {
	margin-bottom: 8px;
	font-size: 0.78rem;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0;
	color: #0f766e;
}
.public-hero h1 {
	margin: 0;
	font-size: clamp(1.75rem, 3.2vw, 2.65rem);
	line-height: 1.08;
	font-weight: 800;
	color: #172033;
}
.public-hero p {
	max-width: 760px;
	margin: 14px 0 0;
	font-size: 1.02rem;
	line-height: 1.55;
	color: #526071;
}
.public-hero-aside {
	border-left: 4px solid #0f766e;
	padding: 12px 0 12px 16px;
	color: #526071;
	font-weight: 600;
}
.public-steps {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	position: sticky;
	top: 0;
	z-index: 10;
	margin: 0 0 22px;
	padding: 10px 0;
	list-style: none;
	background: #eef6f2;
	border-bottom: 1px solid transparent;
	transition: border-color 0.18s ease, box-shadow 0.18s ease;
}
.public-steps.is-stuck {
	border-bottom-color: #d7e3df;
	box-shadow: 0 10px 24px rgba(16, 24, 40, 0.08);
}
.public-steps li {
	margin: 0;
	padding: 0;
}
.public-steps a {
	display: block;
	border: 1px solid #d7e3df;
	border-radius: 999px;
	background: #fff;
	padding: 7px 12px;
	font-size: 0.88rem;
	font-weight: 700;
	color: #344054;
	text-decoration: none !important;
}
.public-steps a:hover,
.public-steps a:focus {
	border-color: #0f766e;
	color: #0f766e;
	box-shadow: 0 8px 18px rgba(16, 24, 40, 0.08);
	outline: none;
}
.public-steps a.is-active {
	border-color: #0f766e;
	background: #0f766e;
	color: #fff;
	box-shadow: 0 8px 18px rgba(15, 118, 110, 0.22);
}
.public-steps a.is-active:hover,
.public-steps a.is-active:focus {
	color: #fff;
}
.public-section {
	scroll-margin-top: calc(var(--public-steps-height, 60px) + 18px);
	margin: 16px 0;
	padding: clamp(16px, 2.2vw, 24px);
	border: 1px solid #dce7e3;
	border-radius: 8px;
	background: #fff;
	box-shadow: 0 12px 28px rgba(16, 24, 40, 0.07);
}
.public-section-header {
	display: flex;
	gap: 12px;
	align-items: center;
	margin-bottom: 14px;
}
.public-step {
	display: inline-flex;
	width: 34px;
	height: 34px;
	align-items: center;
	justify-content: center;
	border-radius: 999px;
	background: #0f766e;
	color: #fff;
	font-weight: 800;
}
.public-section h2 {
	margin: 0;
	font-size: 1.16rem;
	line-height: 1.3;
	color: #172033;
}
.public-subtitle {
	margin: 12px 0 4px;
	font-size: 0.92rem;
	font-weight: 800;
	color: #172033;
}
.public-form-table {
	width: 100%;
	border-collapse: separate;
	border-spacing: 0 10px;
}
.public-form-table td {
	border: 0;
	padding: 0;
	vertical-align: top;
}
.public-form-table td:first-child {
	width: 31%;
	padding-top: 9px;
	padding-right: 18px;
	font-weight: 700;
	color: #46525f;
}
.public-form-table input.flat,
.public-form-table select.flat {
	width: min(100%, 560px);
	min-height: 38px;
	border: 1px solid #cbd8d4;
	border-radius: 6px;
	background: #fff;
	padding: 8px 10px;
	box-shadow: inset 0 1px 2px rgba(16, 24, 40, 0.04);
}
.public-form-table input[type="file"].flat {
	padding: 7px;
}
.public-form-table tr[hidden] {
	display: none !important;
}
.public-form-table .select2-container {
	width: min(100%, 560px) !important;
}
.public-address-autocomplete {
	position: relative;
	width: min(100%, 560px);
}
.public-address-autocomplete input.flat {
	width: 100%;
}
.public-address-suggestions {
	position: absolute;
	top: calc(100% + 4px);
	left: 0;
	right: 0;
	z-index: 20;
	max-height: 260px;
	overflow-y: auto;
	border: 1px solid #b8c8c3;
	border-radius: 6px;
	background: #fff;
	box-shadow: 0 12px 24px rgba(16, 24, 40, 0.14);
}
.public-address-suggestion,
.public-address-suggestion-status {
	display: block;
	width: 100%;
	margin: 0;
	border: 0;
	border-bottom: 1px solid #e4ece9;
	border-radius: 0;
	padding: 9px 11px;
	text-align: left;
	color: #26323d;
	background: #fff;
}
.public-address-suggestion {
	cursor: pointer;
}
.public-address-suggestion:last-child,
.public-address-suggestion-status:last-child {
	border-bottom: 0;
}
.public-address-suggestion:hover,
.public-address-suggestion:focus,
.public-address-suggestion[aria-selected="true"] {
	outline: none;
	color: #0b5f59;
	background: #edf7f4;
}
.public-address-suggestion-status {
	color: #66737f;
}
.public-help {
	display: block;
	max-width: 620px;
	margin-top: 5px;
	color: #667085;
	font-size: 0.84rem;
	line-height: 1.4;
}
.public-unit-field {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	width: min(100%, 560px);
}
.public-unit-field input.flat {
	width: min(160px, 100%);
}
.public-signature-pad {
	width: min(100%, 620px);
	height: 190px;
	border: 1px solid #98a8a3;
	border-radius: 8px;
	background: #fff;
	touch-action: none;
	box-shadow: inset 0 1px 3px rgba(16, 24, 40, 0.08);
}
.public-mandate-intro {
	margin: 0 0 14px;
	color: #46525f;
	line-height: 1.5;
}
.public-mandate-intro p {
	margin: 0 0 8px;
}
.public-mandate-intro p:last-child {
	margin-bottom: 0;
}
.public-mandate-powers {
	display: grid;
	gap: 10px;
	max-width: 780px;
	margin-bottom: 18px;
}
.public-mandate-power {
	display: grid;
	grid-template-columns: 22px 1fr;
	gap: 10px;
	align-items: start;
	padding: 12px 14px;
	border: 1px solid #d4dfdc;
	border-radius: 8px;
	background: #f9fbfa;
	color: #344054;
	line-height: 1.45;
	cursor: default;
}
.public-mandate-power:focus-within {
	border-color: #0f766e;
	box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.12);
}
.public-mandate-power input[type="checkbox"] {
	width: 18px;
	height: 18px;
	margin: 2px 0 0;
	accent-color: #0f766e;
}
.public-mandate-power-content {
	min-width: 0;
}
.public-mandate-power-content label {
	cursor: pointer;
}
.public-mandate-power-help {
	display: inline-block;
	margin-left: 6px;
	white-space: nowrap;
}
.public-actions {
	position: sticky;
	bottom: 0;
	z-index: 2;
	display: flex;
	justify-content: flex-end;
	align-items: center;
	gap: 12px;
	margin-top: 18px;
	padding: 14px 0 0;
	background: linear-gradient(180deg, rgba(238, 246, 242, 0), #eef6f2 38%);
}
.public-actions .button-save,
.public-actions .button-save-mobile {
	min-width: 220px;
	padding: 10px 18px;
	font-weight: 800;
}
.public-legal-footer {
	margin-top: 26px;
	padding-top: 18px;
	border-top: 1px solid #d7e3df;
	color: #526071;
	font-size: 0.82rem;
	line-height: 1.5;
	text-align: center;
}
.public-legal-title {
	margin-bottom: 4px;
	font-size: 0.74rem;
	font-weight: 800;
	text-transform: uppercase;
	letter-spacing: 0;
	color: #0f766e;
}
.public-legal-company {
	font-weight: 700;
	color: #344054;
}
.public-legal-lines {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 4px 12px;
	margin-top: 5px;
}
.public-legal-label {
	font-weight: 700;
}
@media (max-width: 760px) {
	.public-procedurespv {
		padding: 16px;
	}
	.public-hero {
		grid-template-columns: 1fr;
	}
	.public-hero-aside {
		border-left: 0;
		border-top: 4px solid #0f766e;
		padding: 12px 0 0;
	}
	.public-form-table,
	.public-form-table tbody,
	.public-form-table tr,
	.public-form-table td {
		display: block;
		width: 100%;
	}
	.public-form-table {
		border-spacing: 0;
	}
	.public-form-table tr {
		margin-bottom: 13px;
	}
	.public-form-table td:first-child {
		width: 100%;
		padding: 0 0 5px;
	}
	.public-form-table input.flat,
	.public-form-table select.flat,
	.public-unit-field {
		width: 100%;
	}
	.public-steps {
		flex-wrap: nowrap;
		overflow-x: auto;
		padding-bottom: 12px;
	}
	.public-steps li {
		flex: 0 0 auto;
	}
	.public-actions {
		flex-direction: column;
	}
	.public-actions .button-save,
	.public-actions .button-save-mobile {
		width: 100%;
	}
	.public-legal-footer {
		text-align: left;
	}
	.public-legal-lines {
		display: block;
	}
	.public-legal-lines span {
		display: block;
	}
}
</style>
HTML;

print '<main class="public-procedurespv">';
print '<div class="public-shell">';
procedurespvPublicPrintBrand($langs, $companyLogoUrl, $companyLegalData['name']);
print '<header class="public-hero">';
print '<div>';
print '<div class="public-eyebrow">'.$langs->trans('PublicCollecteEyebrow').'</div>';
print '<h1>'.$langs->trans('PublicCollecteTitle').'</h1>';
print '<p>'.$langs->trans('PublicCollecteIntro').'</p>';
print '</div>';
print '<div class="public-hero-aside">'.$langs->trans('PublicCollecteAside').'</div>';
print '</header>';

if ($submissionDone) {
	print '<div class="ok">'.$langs->trans('PublicCollecteSubmitted').'</div>';
	if ($submittedLinkAvailable) {
		$downloadUrl = $_SERVER['PHP_SELF'].'?public_token='.urlencode($publicToken).'&action=download_mandat';
		print '<p class="center"><a class="button" href="'.dol_escape_htmltag($downloadUrl).'">'.$langs->trans('DownloadSignedMandatEnedis').'</a></p>';
	}
	procedurespvPublicPrintLegalFooter($langs, $companyLegalData);
	print '</div>';
	print '</main>';
	llxFooter('', 'public');
	$db->close();
	exit;
}

if (!$linkUsable) {
	print '<div class="warning">'.$langs->trans('PublicLinkUnavailable').'</div>';
	procedurespvPublicPrintLegalFooter($langs, $companyLegalData);
	print '</div>';
	print '</main>';
	llxFooter('', 'public');
	$db->close();
	exit;
}

if ($mobileSaveNotice && $currentPayloadIsMobileDraft) {
	print '<div class="ok public-mobile-save-notice">'.$langs->trans('PublicCollecteSavedForMobile').'</div>';
}

print '<ul class="public-steps" aria-label="'.$langs->trans('PublicCollecteTitle').'">';
print '<li><a class="is-active" aria-current="step" href="#public-section-client">01 '.$langs->trans('PublicSectionClient').'</a></li>';
print '<li><a href="#public-section-site">02 '.$langs->trans('PublicSectionSite').'</a></li>';
print '<li><a href="#public-section-project">03 '.$langs->trans('PublicSectionProject').'</a></li>';
print '<li><a href="#public-section-pieces">04 '.$langs->trans('PublicSectionPieces').'</a></li>';
print '<li><a href="#public-section-mandat">05 '.$langs->trans('PublicSectionMandat').'</a></li>';
print '</ul>';

print '<form class="public-collecte-form" method="POST" enctype="multipart/form-data" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="public_token" value="'.dol_escape_htmltag($publicToken).'">';
print '<input type="hidden" name="action" value="submit_collecte">';

print '<section class="public-section" id="public-section-client">';
print '<div class="public-section-header"><span class="public-step">1</span><h2>'.$langs->trans('PublicSectionClient').'</h2></div>';
print '<table class="public-form-table">';
$beneficiaryTypeLabel = $form->textwithpicto($langs->trans('BeneficiaryStatus'), $langs->trans('BeneficiaryTypeHelp'), 1, 'info', 'valignmiddle', 0, 3, 'beneficiarystatusonsmartphone');
print '<tr><td class="titlefield">'.$beneficiaryTypeLabel.'</td><td><select class="flat minwidth200" name="client_type" id="client_type">';
foreach ($beneficiaryStatuses as $value => $labelKey) {
	print '<option value="'.dol_escape_htmltag($value).'"'.($formClientType === $value ? ' selected' : '').'>'.$langs->trans($labelKey).'</option>';
}
print '</select>'.ajax_combobox('client_type').'</td></tr>';
print '<tr class="public-beneficiary-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('CompanyWithoutSiret').'</td><td>'.$form->selectyesno('company_without_siret', $formCompanyWithoutSiret, 1, false, 0, 1).'<span class="public-help">'.$langs->trans('PublicOptionalField').'</span></td></tr>';
$siretLookupUrl = $_SERVER['PHP_SELF'].'?public_token='.urlencode($publicToken).'&action=lookup_siret';
$addressAutocompleteUrl = 'https://data.geopf.fr/geocodage/search';
$franceCountryId = (int) getCountry('FR', '3', $db, $langs, 0);
$addressAutocompleteData = ' data-address-api-url="'.dol_escape_htmltag($addressAutocompleteUrl).'"';
$addressAutocompleteData .= ' data-loading-label="'.dol_escape_htmltag($langs->trans('AddressAutocompleteLoading')).'"';
$addressAutocompleteData .= ' data-no-result-label="'.dol_escape_htmltag($langs->trans('AddressAutocompleteNoResult')).'"';
$addressAutocompleteData .= ' data-unavailable-label="'.dol_escape_htmltag($langs->trans('AddressAutocompleteUnavailable')).'"';
$franceCountryData = $franceCountryId > 0 ? ' data-country-target="beneficiary_country_id" data-country-id="'.$franceCountryId.'"' : '';
print '<tr class="public-beneficiary-nonindividual-row" id="client-siret-row"'.($formClientType === 'particulier' ? ' hidden' : '').'><td>'.$langs->trans('BeneficiarySiret').'</td><td><input type="text" class="flat minwidth200" name="client_siret" id="client_siret" inputmode="numeric" maxlength="14" pattern="[0-9]{14}" data-beneficiary-nonindividual-required="1" data-lookup-url="'.dol_escape_htmltag($siretLookupUrl).'" value="'.dol_escape_htmltag($formClientSiret).'"><span class="public-help">'.$langs->trans('BeneficiarySiretHelp').'</span></td></tr>';
$organizationLabel = '<span id="beneficiary_organization_name_label" data-company-label="'.dol_escape_htmltag($langs->trans('BeneficiaryCompanyName')).'" data-public-label="'.dol_escape_htmltag($langs->trans('BeneficiaryPublicEntityName')).'" data-administration-label="'.dol_escape_htmltag($langs->trans('BeneficiaryAdministrationName')).'">'.$langs->trans($formClientType === 'societe' ? 'BeneficiaryCompanyName' : ($formClientType === 'collectivite' ? 'BeneficiaryPublicEntityName' : 'BeneficiaryAdministrationName')).'</span>';
print '<tr class="public-beneficiary-nonindividual-row"'.($formClientType === 'particulier' ? ' hidden' : '').'><td>'.$organizationLabel.'</td><td><input type="text" class="flat minwidth500" name="client_name" autocomplete="organization" data-beneficiary-nonindividual-required="1" value="'.dol_escape_htmltag($formClientName).'"></td></tr>';
print '<tr class="public-beneficiary-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('CompanyInseeCode').'</td><td><input type="text" class="flat minwidth300" name="company_insee_code" maxlength="5" data-beneficiary-company-required="1" value="'.dol_escape_htmltag($formCompanyInseeCode).'"></td></tr>';
print '<tr class="public-beneficiary-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('CompanyCapital').'</td><td><span class="public-unit-field"><input type="text" class="flat width150 right" name="company_capital" data-beneficiary-company-required="1" value="'.dol_escape_htmltag($formCompanyCapital).'"><span class="opacitymedium">EUR</span></span></td></tr>';
print '<tr class="public-beneficiary-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('CompanyLegalForm').'</td><td>'.$formcompany->select_juridicalstatus($formCompanyLegalForm, 0, '', 'company_legal_form', 'minwidth300 beneficiary-company-required').'</td></tr>';
$engagementCodeLabel = $form->textwithpicto($langs->trans('PublicEngagementCode'), $langs->trans('PublicEngagementCodeHelp'), 1, 'info');
$serviceCodeLabel = $form->textwithpicto($langs->trans('PublicServiceCode'), $langs->trans('PublicServiceCodeHelp'), 1, 'info');
print '<tr class="public-beneficiary-public-row"'.($formClientType === 'collectivite' ? '' : ' hidden').'><td>'.$engagementCodeLabel.'</td><td><input type="text" class="flat minwidth300" name="public_engagement_code" value="'.dol_escape_htmltag($formPublicEngagementCode).'"><span class="public-help">'.$langs->trans('PublicOptionalField').'</span></td></tr>';
print '<tr class="public-beneficiary-public-row"'.($formClientType === 'collectivite' ? '' : ' hidden').'><td>'.$serviceCodeLabel.'</td><td><input type="text" class="flat minwidth300" name="public_service_code" value="'.dol_escape_htmltag($formPublicServiceCode).'"><span class="public-help">'.$langs->trans('PublicOptionalField').'</span></td></tr>';
$representativeFunctionLabel = '<span id="beneficiary_representative_function_label" data-company-label="'.dol_escape_htmltag($langs->trans('CompanyRepresentativeFunction')).'" data-public-label="'.dol_escape_htmltag($langs->trans('PublicEntityRepresentativeFunction')).'">'.$langs->trans($formClientType === 'collectivite' ? 'PublicEntityRepresentativeFunction' : 'CompanyRepresentativeFunction').'</span>';
print '<tr class="public-beneficiary-representative-function-row"'.(($formClientType === 'societe' || $formClientType === 'collectivite') ? '' : ' hidden').'><td>'.$representativeFunctionLabel.'</td><td><input type="text" class="flat minwidth500" name="representative_function" id="representative_function" data-beneficiary-representative-function-required="1" value="'.dol_escape_htmltag($formRepresentativeFunction).'"></td></tr>';
print '<tr><td>'.$langs->trans('BeneficiaryCivility').'</td><td>'.$formcompany->select_civility($formBeneficiaryCivility, 'beneficiary_civility', 'minwidth200 beneficiary-required', 1).'</td></tr>';
print '<tr><td>'.$langs->trans('Email').'</td><td><input type="email" class="flat minwidth300" name="client_email" autocomplete="email" data-beneficiary-required="1" value="'.dol_escape_htmltag($formClientEmail).'"></td></tr>';
print '<tr><td>'.$langs->trans('BeneficiaryLastname').'</td><td><input type="text" class="flat minwidth300" name="representative_lastname" id="representative_lastname" autocomplete="family-name" data-beneficiary-required="1" value="'.dol_escape_htmltag($formRepresentativeLastname).'"></td></tr>';
print '<tr><td>'.$langs->trans('BeneficiaryFirstname').'</td><td><input type="text" class="flat minwidth300" name="representative_firstname" id="representative_firstname" autocomplete="given-name" data-beneficiary-required="1" value="'.dol_escape_htmltag($formRepresentativeFirstname).'"></td></tr>';
print '<tr><td>'.$langs->trans('BeneficiaryAddress').'</td><td><div class="public-address-autocomplete"'.$addressAutocompleteData.$franceCountryData.' data-address-mode="full" data-zip-target="headquarters_zip" data-town-target="headquarters_town" data-insee-target="beneficiary_town_insee_code"><input type="text" class="flat minwidth500" name="headquarters_address" autocomplete="address-line1" maxlength="33" data-beneficiary-required="1" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="headquarters-address-suggestions" value="'.dol_escape_htmltag($formHeadquartersAddress).'"><div class="public-address-suggestions" id="headquarters-address-suggestions" role="listbox" aria-label="'.dol_escape_htmltag($langs->trans('AddressAutocompleteSuggestions')).'" hidden></div></div><span class="public-help">'.$langs->trans('AddressAutocompleteHelp').'</span></td></tr>';
print '<tr><td>'.$langs->trans('BeneficiaryAddressComplement').'</td><td><input type="text" class="flat minwidth500" name="beneficiary_address_complement" autocomplete="address-line2" value="'.dol_escape_htmltag($formBeneficiaryAddressComplement).'"><span class="public-help">'.$langs->trans('PublicOptionalField').'</span></td></tr>';
print '<tr><td>'.$langs->trans('Town').'</td><td><input type="text" class="flat minwidth300" name="headquarters_town" autocomplete="address-level2" data-beneficiary-required="1" value="'.dol_escape_htmltag($formHeadquartersTown).'"></td></tr>';
print '<tr><td>'.$langs->trans('Zip').'</td><td><input type="text" class="flat maxwidth100" name="headquarters_zip" autocomplete="postal-code" maxlength="5" inputmode="numeric" pattern="[0-9]{5}" data-beneficiary-required="1" value="'.dol_escape_htmltag($formHeadquartersZip).'"></td></tr>';
print '<tr><td>'.$langs->trans('BeneficiaryTownInseeCode').'</td><td><input type="text" class="flat maxwidth100" name="beneficiary_town_insee_code" maxlength="5" pattern="[0-9A-Za-z]{5}" data-beneficiary-required="1" value="'.dol_escape_htmltag($formBeneficiaryTownInseeCode).'"></td></tr>';
print '<tr><td>'.$langs->trans('Country').' <span class="opacitymedium">('.$langs->trans('PublicOptionalField').')</span></td><td>'.$form->select_country($formBeneficiaryCountryId, 'beneficiary_country_id', '', 0, 'minwidth300', '', 1).'</td></tr>';
print '<tr><td>'.$langs->trans('BeneficiaryCedex').'</td><td><input type="text" class="flat minwidth200" name="beneficiary_cedex" value="'.dol_escape_htmltag($formBeneficiaryCedex).'"><span class="public-help">'.$langs->trans('PublicOptionalField').'</span></td></tr>';
print '<tr><td>'.$langs->trans('Phone').'</td><td><input type="text" class="flat minwidth200" name="client_phone" autocomplete="tel" data-beneficiary-required="1" value="'.dol_escape_htmltag($formClientPhone).'"></td></tr>';
print '<tr><td>'.$langs->trans('PhoneMobile').'</td><td><input type="text" class="flat minwidth200" name="representative_mobile" autocomplete="tel" data-beneficiary-required="1" value="'.dol_escape_htmltag($formRepresentativeMobile).'"></td></tr>';
print '</table>';
print '</section>';

print '<section class="public-section" id="public-section-site">';
print '<div class="public-section-header"><span class="public-step">2</span><h2>'.$langs->trans('PublicSectionSite').'</h2></div>';
print '<table class="public-form-table">';
print '<tr><td class="titlefield">'.$langs->trans('SiteName').'</td><td><input type="text" class="flat minwidth300" name="site_name" data-company-required="1" value="'.dol_escape_htmltag($formSiteName).'"></td></tr>';
print '<tr class="public-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('ProducerIsBuildingOwner').'</td><td><select class="flat minwidth150" name="producer_is_building_owner" id="producer_is_building_owner" data-company-required="1"><option value="yes"'.($formProducerIsBuildingOwner === 'yes' ? ' selected' : '').'>'.$langs->trans('Yes').'</option><option value="no"'.($formProducerIsBuildingOwner === 'no' ? ' selected' : '').'>'.$langs->trans('No').'</option></select>'.ajax_combobox('producer_is_building_owner').'</td></tr>';
print '<tr class="public-company-row public-building-owner-row"'.($formClientType === 'societe' && $formProducerIsBuildingOwner === 'no' ? '' : ' hidden').'><td>'.$langs->trans('BuildingOwnerName').'</td><td><input type="text" class="flat minwidth300" name="building_owner_name" id="building_owner_name" value="'.dol_escape_htmltag($formBuildingOwnerName).'"></td></tr>';
print '<tr class="public-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('BuildingAlreadyBuilt').'</td><td><select class="flat minwidth150" name="building_already_built" id="building_already_built" data-company-required="1"><option value="yes"'.($formBuildingAlreadyBuilt === 'yes' ? ' selected' : '').'>'.$langs->trans('Yes').'</option><option value="no"'.($formBuildingAlreadyBuilt === 'no' ? ' selected' : '').'>'.$langs->trans('No').'</option></select>'.ajax_combobox('building_already_built').'</td></tr>';
print '<tr class="public-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('ProductionSiteSiret').'</td><td><input type="text" class="flat minwidth200" name="production_site_siret" id="production_site_siret" inputmode="numeric" maxlength="14" pattern="[0-9]{14}" data-company-required="1" value="'.dol_escape_htmltag($formProductionSiteSiret).'"><span class="public-help">'.$langs->trans('ProductionSiteSiretHelp').'</span></td></tr>';
print '<tr><td>'.$langs->trans('Address').'</td><td><div class="public-address-autocomplete"'.$addressAutocompleteData.' data-address-mode="full" data-zip-target="site_zip" data-town-target="site_town"><input type="text" class="flat minwidth500" name="site_address" autocomplete="street-address" data-company-required="1" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="site-address-suggestions" value="'.dol_escape_htmltag($formSiteAddress).'"><div class="public-address-suggestions" id="site-address-suggestions" role="listbox" aria-label="'.dol_escape_htmltag($langs->trans('AddressAutocompleteSuggestions')).'" hidden></div></div><span class="public-help">'.$langs->trans('AddressAutocompleteHelp').'</span></td></tr>';
print '<tr><td>'.$langs->trans('Zip').'</td><td><input type="text" class="flat maxwidth100" name="site_zip" autocomplete="postal-code" maxlength="5" inputmode="numeric" pattern="[0-9]{5}" data-company-required="1" value="'.dol_escape_htmltag($formSiteZip).'"></td></tr>';
print '<tr><td>'.$langs->trans('Town').'</td><td><input type="text" class="flat minwidth300" name="site_town" autocomplete="address-level2" data-company-required="1" value="'.dol_escape_htmltag($formSiteTown).'"></td></tr>';
print '<tr><td>'.$langs->trans('PRM').'</td><td><input type="text" class="flat minwidth200" name="prm" value="'.dol_escape_htmltag($formPrm).'"></td></tr>';
print '<tr><td>'.$langs->trans('NetworkType').'</td><td><select class="flat minwidth200" name="type_reseau" id="type_reseau">';
foreach (array('monophase' => 'NetworkMonophase', 'triphase' => 'NetworkTriphase', 'unknown' => 'Unknown') as $value => $labelKey) {
	print '<option value="'.dol_escape_htmltag($value).'"'.($formTypeReseau === $value ? ' selected' : '').'>'.$langs->trans($labelKey).'</option>';
}
print '</select>'.ajax_combobox('type_reseau').'</td></tr>';
print '<tr class="public-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td colspan="2"><div class="public-subtitle">'.$langs->trans('ExistingGridConnectionDetails').'</div></td></tr>';
print '<tr class="public-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('SiteAlreadyConnected').'</td><td><select class="flat minwidth150" name="site_already_connected" id="site_already_connected" data-company-required="1"><option value="yes"'.($formSiteAlreadyConnected === 'yes' ? ' selected' : '').'>'.$langs->trans('Yes').'</option><option value="no"'.($formSiteAlreadyConnected === 'no' ? ' selected' : '').'>'.$langs->trans('No').'</option></select>'.ajax_combobox('site_already_connected').'</td></tr>';
print '<tr class="public-company-row public-existing-connection-row"'.($formClientType === 'societe' && $formSiteAlreadyConnected === 'yes' ? '' : ' hidden').'><td>'.$langs->trans('ExistingConnectionType').'</td><td><select class="flat minwidth300" name="existing_connection_type" id="existing_connection_type" data-company-required="1">';
foreach (array('bt_soutirage' => 'ExistingConnectionBTSoutirage', 'hta_soutirage' => 'ExistingConnectionHTASoutirage', 'bt_injection' => 'ExistingConnectionBTInjection', 'hta_injection' => 'ExistingConnectionHTAInjection') as $value => $labelKey) {
	print '<option value="'.dol_escape_htmltag($value).'"'.($formExistingConnectionType === $value ? ' selected' : '').'>'.$langs->trans($labelKey).'</option>';
}
print '</select>'.ajax_combobox('existing_connection_type').'</td></tr>';
print '<tr class="public-company-row public-existing-connection-row"'.($formClientType === 'societe' && $formSiteAlreadyConnected === 'yes' ? '' : ' hidden').'><td>'.$langs->trans('PdlChoice').'</td><td><select class="flat minwidth500" name="pdl_choice" id="pdl_choice" data-company-required="1">';
foreach (array('new_pdl' => 'PdlChoiceNew', 'existing_same_legal_entity' => 'PdlChoiceExistingSameLegalEntity', 'existing_other_legal_entity' => 'PdlChoiceExistingOtherLegalEntity') as $value => $labelKey) {
	print '<option value="'.dol_escape_htmltag($value).'"'.($formPdlChoice === $value ? ' selected' : '').'>'.$langs->trans($labelKey).'</option>';
}
print '</select>'.ajax_combobox('pdl_choice').'</td></tr>';
print '<tr class="public-company-row public-existing-pdl-detail-row"'.($formClientType === 'societe' && $formSiteAlreadyConnected === 'yes' && $formPdlChoice === 'existing_same_legal_entity' ? '' : ' hidden').'><td>'.$langs->trans('SubscribedPower').'</td><td><span class="public-unit-field"><input type="text" class="flat width150 right" name="puissance_souscrite" data-company-required="1" value="'.dol_escape_htmltag($formPuissanceSouscrite).'"><span class="opacitymedium">kVA</span></span></td></tr>';
print '<tr class="public-company-row public-existing-pdl-detail-row"'.($formClientType === 'societe' && $formSiteAlreadyConnected === 'yes' && $formPdlChoice === 'existing_same_legal_entity' ? '' : ' hidden').'><td>'.$langs->trans('PdlContractHolder').'</td><td><input type="text" class="flat minwidth300" name="pdl_contract_holder" data-company-required="1" value="'.dol_escape_htmltag($formPdlContractHolder).'"></td></tr>';
print '</table>';
print '</section>';

print '<section class="public-section" id="public-section-project">';
print '<div class="public-section-header"><span class="public-step">3</span><h2>'.$langs->trans('PublicSectionProject').'</h2></div>';
print '<table class="public-form-table">';
print '<tr><td class="titlefield">'.$langs->trans('ExploitationType').'</td><td><select class="flat minwidth300" name="type_exploitation" id="type_exploitation" data-company-required="1">';
foreach (array('autoconsommation_totale' => 'ExploitationAutoconsommationTotale', 'autoconsommation_surplus' => 'ExploitationAutoconsommationSurplus', 'injection_totale' => 'ExploitationInjectionTotale', 'autoconsommation_collective' => 'ExploitationAutoconsommationCollective') as $value => $labelKey) {
	print '<option value="'.dol_escape_htmltag($value).'"'.($formTypeExploitation === $value ? ' selected' : '').'>'.$langs->trans($labelKey).'</option>';
}
print '</select>'.ajax_combobox('type_exploitation').'</td></tr>';
$publicEquipmentService = new RaccordementEquipment($db);
$installedPowerIsDerived = $publicEquipmentService->hasModules((int) $object->id);
print '<tr><td>'.$langs->trans('InstalledPowerKwc').'</td><td><span class="public-unit-field"><input type="text" class="flat width100 right" name="puissance_installee_kwc"'.($installedPowerIsDerived ? ' readonly' : '').' value="'.dol_escape_htmltag($formPuissanceInstallee).'"><span class="opacitymedium">kWc</span></span>'.($installedPowerIsDerived ? '<span class="public-help">'.$langs->trans('InstalledPowerDerivedFromModules').'</span>' : '').'</td></tr>';
print '<tr><td>'.$langs->trans('InjectionPowerKva').'</td><td><span class="public-unit-field"><input type="text" class="flat width100 right" name="puissance_injection_kva" value="'.dol_escape_htmltag($formPuissanceInjection).'"><span class="opacitymedium">kVA</span></span></td></tr>';
print '<tr class="public-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('NoRelatedProjectAttestation').'</td><td><select class="flat minwidth300" name="no_related_project_attestation" id="no_related_project_attestation" data-company-required="1"><option value="yes"'.($formNoRelatedProjectAttestation === 'yes' ? ' selected' : '').'>'.$langs->trans('NoRelatedProjectYes').'</option><option value="no"'.($formNoRelatedProjectAttestation === 'no' ? ' selected' : '').'>'.$langs->trans('NoRelatedProjectNo').'</option></select>'.ajax_combobox('no_related_project_attestation').'<span class="public-help">'.$langs->trans('NoRelatedProjectAttestationHelp').'</span></td></tr>';
print '<tr class="public-company-row public-related-project-row"'.($formClientType === 'societe' && $formNoRelatedProjectAttestation === 'no' ? '' : ' hidden').'><td>'.$langs->trans('RelatedProjectReferences').'</td><td><input type="text" class="flat minwidth500" name="related_project_references" data-company-required="1" value="'.dol_escape_htmltag($formRelatedProjectReferences).'"></td></tr>';
print '<tr class="public-company-row"'.($formClientType === 'societe' ? '' : ' hidden').'><td>'.$langs->trans('EnedisRequestType').'</td><td><select class="flat minwidth500" name="enedis_request_type" id="enedis_request_type" data-company-required="1">';
foreach (array('enedis_full' => 'EnedisRequestTypeFullEnedis', 'l342_2' => 'EnedisRequestTypeL3422', 'prac' => 'EnedisRequestTypePrac') as $value => $labelKey) {
	print '<option value="'.dol_escape_htmltag($value).'"'.($formEnedisRequestType === $value ? ' selected' : '').'>'.$langs->trans($labelKey).'</option>';
}
print '</select>'.ajax_combobox('enedis_request_type').'</td></tr>';
print '</table>';
print '</section>';

print '<section class="public-section" id="public-section-pieces">';
print '<div class="public-section-header"><span class="public-step">4</span><h2>'.$langs->trans('PublicSectionPieces').'</h2></div>';
print '<table class="public-form-table">';
foreach (procedurespvPublicGetPieceDefinitions($formClientType, $formPdlChoice, $formSiteAlreadyConnected) as $pieceDefinition) {
	$rowClasses = array();
	if ((int) $pieceDefinition['company_only']) {
		$rowClasses[] = 'public-company-row';
	}
	if ((int) $pieceDefinition['pdl_other_only']) {
		$rowClasses[] = 'public-pdl-other-piece-row';
	}
	$rowClass = !empty($rowClasses) ? ' class="'.implode(' ', $rowClasses).'"' : '';
	$rowHidden = ((int) $pieceDefinition['company_only'] && $formClientType !== 'societe') || ((int) $pieceDefinition['pdl_other_only'] && ($formSiteAlreadyConnected !== 'yes' || $formPdlChoice !== 'existing_other_legal_entity')) ? ' hidden' : '';
	print '<tr'.$rowClass.$rowHidden.'><td class="titlefield">'.$langs->trans($pieceDefinition['label']).'</td><td><input type="file" class="flat" name="'.dol_escape_htmltag($pieceDefinition['input']).'" accept=".pdf,.jpg,.jpeg,.png"><span class="public-help">'.$langs->trans($pieceDefinition['help']).'</span></td></tr>';
}
print '</table>';
print '</section>';

print '<section class="public-section" id="public-section-mandat">';
print '<div class="public-section-header"><span class="public-step">5</span><h2>'.$langs->trans('PublicSectionMandat').'</h2></div>';
print '<div class="public-mandate-intro">';
print '<p>'.$langs->trans('MandatEnedisInterlocutorText').'</p>';
print '<p>'.$langs->trans('MandatEnedisPowersIntro').'</p>';
print '</div>';
$mandateDocumentsTooltip = '<ul class="nomargin">';
foreach (array(
	'MandatEnedisDocumentPrac',
	'MandatEnedisDocumentPtf',
	'MandatEnedisDocumentConnectionAgreement',
	'MandatEnedisDocumentDirectConnectionAgreement',
	'MandatEnedisDocumentOperatingAgreement',
	'MandatEnedisDocumentL3422',
	'MandatEnedisDocumentAmendment',
) as $mandateDocumentKey) {
	$mandateDocumentsTooltip .= '<li>'.dol_escape_htmltag($langs->transnoentitiesnoconv($mandateDocumentKey)).'</li>';
}
$mandateDocumentsTooltip .= '</ul><div class="small topspace">'.dol_escape_htmltag($langs->transnoentitiesnoconv('MandatEnedisPowerDocumentsInformation')).'</div>';
print '<div class="public-mandate-powers">';
foreach (procedurespvPublicGetMandatePowerDefinitions() as $powerCode => $powerDefinition) {
	$checked = !empty($formMandatePowers[$powerCode]) ? ' checked' : '';
	$inputId = 'public-'.str_replace('_', '-', $powerDefinition['input']);
	print '<div class="public-mandate-power">';
	print '<input type="checkbox" id="'.dol_escape_htmltag($inputId).'" name="'.dol_escape_htmltag($powerDefinition['input']).'" value="1" required'.$checked.'>';
	print '<div class="public-mandate-power-content"><label for="'.dol_escape_htmltag($inputId).'">'.$langs->trans($powerDefinition['label']).'</label>';
	if ($powerCode === 'sign_contracts') {
		print $form->textwithpicto('', $mandateDocumentsTooltip, 1, 'info', 'public-mandate-power-help valignmiddle', 1, 3, 'mandatedocumentsonsmartphone');
	}
	print '</div></div>';
}
print '</div>';
print '<table class="public-form-table">';
print '<tr><td class="titlefield">'.$langs->trans('SignerName').'</td><td><input type="text" class="flat minwidth300" name="signataire_nom" id="signataire_nom" autocomplete="name" required value="'.dol_escape_htmltag($formSignataireNom).'"></td></tr>';
print '<tr><td>'.$langs->trans('MandatSignatureTown').'</td><td><input type="text" class="flat minwidth300" name="mandate_signature_town" autocomplete="address-level2" required value="'.dol_escape_htmltag($formMandateSignatureTown).'"></td></tr>';
print '<tr><td>'.$langs->trans('Signature').'</td><td>';
print '<canvas class="public-signature-pad" id="mandat-signature-pad" width="620" height="190"></canvas>';
print '<input type="hidden" name="signature_data_url" id="signature_data_url">';
print '<span class="public-help">'.$langs->trans('PublicSignatureHelp').'</span>';
print '<br><button type="button" class="button" id="clear-signature">'.$langs->trans('ClearSignature').'</button>';
print '</td></tr>';
print '</table>';
print '</section>';

print '<script>
(function () {
	var clientType = document.getElementById("client_type");
	var siretInput = document.getElementById("client_siret");
	var companyWithoutSiret = document.getElementById("company_without_siret");
	var productionSiretInput = document.getElementById("production_site_siret");
	var representativeLastname = document.getElementById("representative_lastname");
	var representativeFirstname = document.getElementById("representative_firstname");
	var representativeFunction = document.getElementById("representative_function");
	var organizationNameLabel = document.getElementById("beneficiary_organization_name_label");
	var representativeFunctionLabel = document.getElementById("beneficiary_representative_function_label");
	var signerName = document.getElementById("signataire_nom");
	var producerIsBuildingOwner = document.getElementById("producer_is_building_owner");
	var siteAlreadyConnected = document.getElementById("site_already_connected");
	var pdlChoice = document.getElementById("pdl_choice");
	var noRelatedProjectAttestation = document.getElementById("no_related_project_attestation");
	var canvas = document.getElementById("mandat-signature-pad");
	var hidden = document.getElementById("signature_data_url");
	var clearButton = document.getElementById("clear-signature");
	function setRowsHidden(selector, hiddenState) {
		document.querySelectorAll(selector).forEach(function (row) {
			row.hidden = hiddenState;
		});
	}
	function syncSignerName() {
		if (!signerName || signerName.dataset.userEdited === "1") return;
		var fullname = "";
		if (representativeFirstname && representativeFirstname.value) fullname += representativeFirstname.value.trim();
		if (representativeLastname && representativeLastname.value) fullname += (fullname ? " " : "") + representativeLastname.value.trim();
		if (fullname) signerName.value = fullname;
	}
	function refreshPublicForm() {
		if (!clientType) return;
		var isCompany = clientType.value === "societe";
		var isIndividual = clientType.value === "particulier";
		var isPublicEntity = clientType.value === "collectivite";
		var isAdministration = clientType.value === "administration";
		var hasNoSiret = isCompany && companyWithoutSiret && companyWithoutSiret.value === "1";
		setRowsHidden(".public-company-row", !isCompany);
		setRowsHidden(".public-beneficiary-company-row", !isCompany);
		setRowsHidden(".public-beneficiary-nonindividual-row", isIndividual);
		setRowsHidden(".public-beneficiary-public-row", !isPublicEntity);
		setRowsHidden(".public-beneficiary-representative-function-row", !(isCompany || isPublicEntity));
		setRowsHidden(".public-building-owner-row", !(isCompany && producerIsBuildingOwner && producerIsBuildingOwner.value === "no"));
		setRowsHidden(".public-existing-connection-row", !(isCompany && siteAlreadyConnected && siteAlreadyConnected.value === "yes"));
		setRowsHidden(".public-existing-pdl-detail-row", !(isCompany && siteAlreadyConnected && siteAlreadyConnected.value === "yes" && pdlChoice && pdlChoice.value === "existing_same_legal_entity"));
		setRowsHidden(".public-pdl-other-piece-row", !(isCompany && siteAlreadyConnected && siteAlreadyConnected.value === "yes" && pdlChoice && pdlChoice.value === "existing_other_legal_entity"));
		setRowsHidden(".public-related-project-row", !(isCompany && noRelatedProjectAttestation && noRelatedProjectAttestation.value === "no"));
		document.querySelectorAll("[data-company-required]").forEach(function (field) {
			var row = field.closest("tr");
			field.required = isCompany && (!row || !row.hidden);
		});
		document.querySelectorAll("[data-beneficiary-required], .beneficiary-required").forEach(function (field) {
			field.required = true;
		});
		document.querySelectorAll("[data-beneficiary-nonindividual-required]").forEach(function (field) {
			var row = field.closest("tr");
			field.required = !isIndividual && (!row || !row.hidden);
		});
		document.querySelectorAll("[data-beneficiary-company-required], .beneficiary-company-required").forEach(function (field) {
			var row = field.closest("tr");
			field.required = isCompany && (!row || !row.hidden);
		});
		document.querySelectorAll("[data-beneficiary-representative-function-required]").forEach(function (field) {
			field.required = isCompany || isPublicEntity;
		});
		if (siretInput) {
			siretInput.disabled = hasNoSiret;
			siretInput.required = !isIndividual && !hasNoSiret;
		}
		if (organizationNameLabel) {
			if (isCompany) organizationNameLabel.textContent = organizationNameLabel.dataset.companyLabel;
			else if (isPublicEntity) organizationNameLabel.textContent = organizationNameLabel.dataset.publicLabel;
			else if (isAdministration) organizationNameLabel.textContent = organizationNameLabel.dataset.administrationLabel;
		}
		if (representativeFunctionLabel) {
			representativeFunctionLabel.textContent = isPublicEntity ? representativeFunctionLabel.dataset.publicLabel : representativeFunctionLabel.dataset.companyLabel;
		}
		syncSignerName();
	}
	function bindDynamicSelect(field) {
		if (!field) return;
		field.addEventListener("change", refreshPublicForm);
		if (window.jQuery) {
			window.jQuery(field).on("change select2:select select2:clear select2:unselect", refreshPublicForm);
		}
	}
	[clientType, companyWithoutSiret, producerIsBuildingOwner, siteAlreadyConnected, pdlChoice, noRelatedProjectAttestation].forEach(bindDynamicSelect);
	[representativeLastname, representativeFirstname].forEach(function (field) {
		if (field) field.addEventListener("input", function () {
			syncSignerName();
		});
	});
	if (signerName) {
		if (signerName.value.trim() !== "") signerName.dataset.userEdited = "1";
		signerName.addEventListener("input", function () {
			signerName.dataset.userEdited = "1";
		});
	}
	[siretInput, productionSiretInput].forEach(function (field) {
		if (!field) return;
		field.addEventListener("input", function () {
			this.value = this.value.replace(/\\D/g, "").slice(0, 14);
		});
	});
	function setFieldValue(name, value) {
		if (!name || value === undefined || value === null || value === "") return;
		var field = document.querySelector("[name=\"" + name + "\"]");
		if (!field) return;
		field.value = value;
		if (window.jQuery) window.jQuery(field).trigger("change");
	}
	function initAddressAutocomplete(container) {
		if (!container || !window.fetch) return;
		var input = container.querySelector("input[role=\"combobox\"]");
		var suggestions = container.querySelector("[role=\"listbox\"]");
		var apiUrl = container.dataset.addressApiUrl || "";
		var searchTimer = 0;
		var requestNumber = 0;
		var activeIndex = -1;
		var abortController = null;
		if (!input || !suggestions || !apiUrl) return;
		function optionButtons() {
			return Array.prototype.slice.call(suggestions.querySelectorAll("[role=\"option\"]"));
		}
		function closeSuggestions() {
			suggestions.hidden = true;
			suggestions.innerHTML = "";
			input.setAttribute("aria-expanded", "false");
			activeIndex = -1;
		}
		function showStatus(message) {
			suggestions.innerHTML = "";
			var status = document.createElement("div");
			status.className = "public-address-suggestion-status";
			status.setAttribute("aria-live", "polite");
			status.textContent = message;
			suggestions.appendChild(status);
			suggestions.hidden = false;
			input.setAttribute("aria-expanded", "true");
			activeIndex = -1;
		}
		function setActiveOption(index) {
			var buttons = optionButtons();
			if (!buttons.length) return;
			activeIndex = Math.max(0, Math.min(index, buttons.length - 1));
			buttons.forEach(function (button, buttonIndex) {
				button.setAttribute("aria-selected", buttonIndex === activeIndex ? "true" : "false");
			});
			buttons[activeIndex].scrollIntoView({block: "nearest"});
		}
		function chooseAddress(properties) {
			var addressValue = container.dataset.addressMode === "split" ? properties.street : properties.name;
			if (!addressValue) addressValue = properties.name || properties.label || "";
			input.value = addressValue;
			input.dispatchEvent(new Event("change", {bubbles: true}));
			setFieldValue(container.dataset.zipTarget, properties.postcode);
			setFieldValue(container.dataset.townTarget, properties.city);
			setFieldValue(container.dataset.inseeTarget, properties.citycode);
			if (container.dataset.countryId) {
				setFieldValue(container.dataset.countryTarget, container.dataset.countryId);
			}
			closeSuggestions();
		}
		function renderSuggestions(features) {
			var validFeatures = features.filter(function (feature) {
				var properties = feature && feature.properties ? feature.properties : {};
				return properties.label && properties.postcode && properties.city && properties.citycode;
			});
			if (!validFeatures.length) {
				showStatus(container.dataset.noResultLabel || "");
				return;
			}
			suggestions.innerHTML = "";
			validFeatures.forEach(function (feature) {
				var button = document.createElement("button");
				button.type = "button";
				button.className = "public-address-suggestion";
				button.setAttribute("role", "option");
				button.setAttribute("aria-selected", "false");
				button.textContent = feature.properties.label;
				button.addEventListener("mousedown", function (event) {
					event.preventDefault();
				});
				button.addEventListener("click", function () {
					chooseAddress(feature.properties);
				});
				suggestions.appendChild(button);
			});
			suggestions.hidden = false;
			input.setAttribute("aria-expanded", "true");
			activeIndex = -1;
		}
		function searchAddress() {
			var query = input.value.trim();
			if (query.length < 3) {
				closeSuggestions();
				return;
			}
			var zipField = container.dataset.zipTarget ? document.querySelector("[name=\"" + container.dataset.zipTarget + "\"]") : null;
			var townField = container.dataset.townTarget ? document.querySelector("[name=\"" + container.dataset.townTarget + "\"]") : null;
			var contextualQuery = query;
			if (zipField && zipField.value.trim()) contextualQuery += " " + zipField.value.trim();
			if (townField && townField.value.trim()) contextualQuery += " " + townField.value.trim();
			requestNumber++;
			var currentRequest = requestNumber;
			if (abortController) abortController.abort();
			abortController = window.AbortController ? new AbortController() : null;
			showStatus(container.dataset.loadingLabel || "");
			var url = apiUrl + "?q=" + encodeURIComponent(contextualQuery) + "&index=address&autocomplete=1&type=housenumber&limit=6";
			var options = {method: "GET", mode: "cors", credentials: "omit", headers: {Accept: "application/json"}};
			if (abortController) options.signal = abortController.signal;
			window.fetch(url, options)
				.then(function (response) {
					if (!response.ok) throw new Error("address_lookup_failed");
					return response.json();
				})
				.then(function (payload) {
					if (currentRequest !== requestNumber) return;
					renderSuggestions(payload && Array.isArray(payload.features) ? payload.features : []);
				})
				.catch(function (error) {
					if (error && error.name === "AbortError") return;
					if (currentRequest === requestNumber) showStatus(container.dataset.unavailableLabel || "");
				});
		}
		input.addEventListener("input", function () {
			window.clearTimeout(searchTimer);
			if (input.value.trim().length < 3) {
				closeSuggestions();
				return;
			}
			searchTimer = window.setTimeout(searchAddress, 350);
		});
		input.addEventListener("keydown", function (event) {
			var buttons = optionButtons();
			if (!buttons.length) return;
			if (event.key === "ArrowDown") {
				event.preventDefault();
				setActiveOption(activeIndex + 1);
			} else if (event.key === "ArrowUp") {
				event.preventDefault();
				setActiveOption(activeIndex <= 0 ? buttons.length - 1 : activeIndex - 1);
			} else if (event.key === "Enter" && activeIndex >= 0) {
				event.preventDefault();
				buttons[activeIndex].click();
			} else if (event.key === "Escape") {
				closeSuggestions();
			}
		});
		document.addEventListener("mousedown", function (event) {
			if (!container.contains(event.target)) closeSuggestions();
		});
	}
	document.querySelectorAll(".public-address-autocomplete").forEach(initAddressAutocomplete);
	function prefillBeneficiaryFromSiret() {
		if (!siretInput || siretInput.value.length !== 14 || !siretInput.dataset.lookupUrl) return;
		window.fetch(siretInput.dataset.lookupUrl + "&siret=" + encodeURIComponent(siretInput.value), {credentials: "same-origin"})
			.then(function (response) { return response.ok ? response.json() : {result: {}}; })
			.then(function (payload) {
				var result = payload && payload.result ? payload.result : {};
				if (!result.fk_soc) return;
				setFieldValue("client_name", result.client_name);
				setFieldValue("client_email", result.client_email);
				setFieldValue("client_phone", result.client_phone);
				setFieldValue("headquarters_address", result.address);
				setFieldValue("headquarters_zip", result.zip);
				setFieldValue("headquarters_town", result.town);
				setFieldValue("beneficiary_country_id", result.country_id);
				var contact = result.contact || {};
				setFieldValue("beneficiary_civility", contact.civility);
				setFieldValue("representative_lastname", contact.lastname);
				setFieldValue("representative_firstname", contact.firstname);
				setFieldValue("representative_function", contact.function);
				setFieldValue("representative_mobile", contact.mobile);
				if (contact.email) setFieldValue("client_email", contact.email);
				if (contact.phone) setFieldValue("client_phone", contact.phone);
				syncSignerName();
			});
	}
	if (siretInput) siretInput.addEventListener("blur", prefillBeneficiaryFromSiret);
	refreshPublicForm();
	var stepsNav = document.querySelector(".public-steps");
	var stepLinks = stepsNav ? Array.prototype.slice.call(stepsNav.querySelectorAll("a[href^=\"#public-section-\"]")) : [];
	var stepSections = stepLinks.map(function (link) {
		var sectionId = link.getAttribute("href");
		return sectionId ? document.querySelector(sectionId) : null;
	});
	var stepsCssTarget = stepsNav ? stepsNav.closest(".public-procedurespv") : null;
	var pendingStepIndex = -1;
	var pendingStepTimer = null;
	function setActiveStep(activeIndex) {
		stepLinks.forEach(function (link, index) {
			if (index === activeIndex) {
				link.classList.add("is-active");
				link.setAttribute("aria-current", "step");
			} else {
				link.classList.remove("is-active");
				link.removeAttribute("aria-current");
			}
		});
	}
	function refreshStepsMetrics() {
		if (!stepsNav) return;
		(stepsCssTarget || document.documentElement).style.setProperty("--public-steps-height", stepsNav.offsetHeight + "px");
	}
	function refreshActiveStep() {
		if (!stepsNav || stepSections.length === 0) return;
		var stepsRect = stepsNav.getBoundingClientRect();
		var visibleContentHeight = Math.max(0, window.innerHeight - stepsRect.bottom);
		var activationOffset = Math.min(120, Math.max(48, visibleContentHeight * 0.12));
		var readingLine = stepsRect.bottom + activationOffset;
		var activeIndex = 0;
		stepsNav.classList.toggle("is-stuck", stepsRect.top <= 0 && window.pageYOffset > 0);
		if (pendingStepIndex >= 0) {
			setActiveStep(pendingStepIndex);
			return;
		}
		stepSections.forEach(function (section, index) {
			if (section && section.getBoundingClientRect().top <= readingLine) {
				activeIndex = index;
			}
		});
		setActiveStep(activeIndex);
	}
	function refreshStepsState() {
		refreshStepsMetrics();
		refreshActiveStep();
	}
	refreshStepsState();
	stepLinks.forEach(function (link, index) {
		link.addEventListener("click", function () {
			pendingStepIndex = index;
			setActiveStep(index);
			if (pendingStepTimer !== null) {
				window.clearTimeout(pendingStepTimer);
			}
			pendingStepTimer = window.setTimeout(function () {
				pendingStepIndex = -1;
				pendingStepTimer = null;
				refreshStepsState();
			}, 700);
		});
	});
	window.addEventListener("scroll", refreshActiveStep, {passive:true});
	window.addEventListener("resize", refreshStepsState);
	if (!canvas || !hidden) return;
	var ctx = canvas.getContext("2d");
	var drawing = false;
	var hasInk = false;
	ctx.lineWidth = 2;
	ctx.lineCap = "round";
	ctx.strokeStyle = "#111";
	function position(evt) {
		var rect = canvas.getBoundingClientRect();
		var point = evt.touches && evt.touches.length ? evt.touches[0] : evt;
		return {
			x: (point.clientX - rect.left) * (canvas.width / rect.width),
			y: (point.clientY - rect.top) * (canvas.height / rect.height)
		};
	}
	function start(evt) {
		drawing = true;
		var pos = position(evt);
		ctx.beginPath();
		ctx.moveTo(pos.x, pos.y);
		evt.preventDefault();
	}
	function move(evt) {
		if (!drawing) return;
		var pos = position(evt);
		ctx.lineTo(pos.x, pos.y);
		ctx.stroke();
		hasInk = true;
		hidden.value = canvas.toDataURL("image/png");
		evt.preventDefault();
	}
	function stop() {
		drawing = false;
		if (hasInk) hidden.value = canvas.toDataURL("image/png");
	}
	canvas.addEventListener("mousedown", start);
	canvas.addEventListener("mousemove", move);
	canvas.addEventListener("mouseup", stop);
	canvas.addEventListener("mouseleave", stop);
	canvas.addEventListener("touchstart", start, {passive:false});
	canvas.addEventListener("touchmove", move, {passive:false});
	canvas.addEventListener("touchend", stop);
	if (clearButton) {
		clearButton.addEventListener("click", function () {
			ctx.clearRect(0, 0, canvas.width, canvas.height);
			hasInk = false;
			hidden.value = "";
		});
	}
}());
</script>';

print '<div class="public-actions">';
print '<button type="submit" name="save_for_mobile" value="1" class="button button-save-mobile" formnovalidate>'.$langs->trans('SaveAndSignOnMobile').'</button>';
print '<button type="submit" class="button button-save">'.$langs->trans('SubmitCollecte').'</button>';
print '</div>';
print '</form>';
procedurespvPublicPrintLegalFooter($langs, $companyLegalData);
print '</div>';
print '</main>';

llxFooter('', 'public');
$db->close();
