<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Keep the editor's CSRF token usable when the preview opens in a separate tab.
define('NOTOKENRENEWAL', 1);
define('PROCEDURESPV_CONSUEL_PREVIEW', 1);
require __DIR__.'/consuel.php';
