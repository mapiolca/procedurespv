<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
// The tab builder in PowerPlantPV 1.12.3 calls this helper even on Dolibarr 20.
// Load this fallback only for the document page on a core without the helper.
if (defined('DOL_DOCUMENT_ROOT') && !function_exists('dolBuildUrl')) {
	function dolBuildUrl($url, $parameters = array())
	{
		return $url.($parameters ? (str_contains($url, '?') ? '&' : '?').http_build_query($parameters) : '');
	}
}
