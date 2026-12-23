<?php
if (PHP_SAPI !== 'cli') {
	exit;
}
define('DOL_DOCUMENT_ROOT', str_replace('\\', '/', dirname(__DIR__, 2).'/dolibarr/htdocs'));
define('DOL_URL_ROOT', '');
define('DOL_DATA_ROOT', __DIR__.'/../.qa-stan/documents');
define('MAIN_DB_PREFIX', 'erp_');
define('DOL_VERSION', '25.0.0-alpha');
if (is_file(DOL_DOCUMENT_ROOT.'/core/lib/html.lib.php')) {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/html.lib.php';
}
