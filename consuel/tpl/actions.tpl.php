<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
$hidden = '<input type="hidden" name="token" value="'.newToken().'">'
	.'<input type="hidden" name="entitycheck" value="'.$object->entity.'">'
	.'<input type="hidden" name="revision" value="'.$object->revision.'">';
$dialogs = array();
print '<div class="tabsAction">';
if ($versions) {
	print '<a class="butAction" href="'.$card.'&amp;popup=versions" data-pv-dialog="versions">'.$langs->trans('PVShowVersion').'</a>';
}
if ($write && !$version) {
	if (!$project) {
		print '<a class="butAction" href="'.dol_escape_htmltag($worksheet).'">'.$langs->trans('PVLinkProject').'</a>';
		print '<span class="butActionRefused classfortooltip" title="'.$langs->trans('PVLinkHelp').'">'.$langs->trans('PVValidate').'</span>';
	} else {
		$secondary = '';
		foreach ($actions as $key=>[$next, $label]) {
			$title = $langs->trans($label);
			if (in_array($key, array('finishcorrection','refuse','abandon'), true)) {
				$dialogs[$key] = $title;
				$other = $key !== 'finishcorrection';
				$link = '<a class="'.($other ? 'butActionDelete' : 'butAction').'" href="'.$card.'&amp;popup='.$key.'" data-pv-dialog="'.$key.'">'.$title.'</a>';
				if ($other) {
					$secondary .= $link;
				} else {
					print $link;
				}
			} else {
				print '<form method="post" class="inline-block" action="'.$card.'">'.$hidden
					.'<button type="submit" class="butAction" name="action" value="'.$key.'">'.$title.'</button></form>';
			}
		}
		if ($secondary) {
			print '<details class="inline-block valignmiddle"><summary class="cursorpointer">'.$langs->trans('PVOtherActions').'</summary>'.$secondary.'</details>';
		}
	}
}
if ($version) {
	print '<a class="butAction" href="'.$card.'">'.$langs->trans('PVCurrentVersion').'</a>';
}
print '</div>';
$popup = GETPOST('popup','aZ09');
foreach ($dialogs as $key=>$title) {
	$correcting = $key === 'finishcorrection';
	print '<div id="pv-dialog-'.$key.'" title="'.dol_escape_htmltag($title).'"'.($popup === $key ? ' data-pv-open="1"' : ' hidden').'>';
	print '<form enctype="multipart/form-data" method="post" action="'.$card.'">'.$hidden
		.'<input type="hidden" name="action" value="'.$key.'"><input type="hidden" name="confirm" value="yes">';
	if ($correcting) {
		print '<p>'.$langs->trans('PVConfirmCorrection', (int) array_key_first($versions) + 1).'</p>';
		print '<label class="fieldrequired" for="pv-reason">'.$langs->trans('PVCorrectionReason').'</label>'
			.'<textarea class="flat centpercent" id="pv-reason" name="note" rows="4" maxlength="500" required></textarea>';
		if (getDolGlobalString('MAIN_UPLOAD_DOC')) {
			print '<p><label for="pv-proof">'.$langs->trans('PVProof').'</label><br>'
				.'<input id="pv-proof" type="file" name="proof" accept=".pdf,.jpg,.jpeg,.png"></p>';
		}
	} else {
		print '<p>'.$langs->trans('PVConfirmSecondary', $title, dol_escape_htmltag($object->ref)).'</p>'
			.'<input class="flat centpercent" name="note" maxlength="500" placeholder="'.$langs->trans('PVNote').'">';
	}
	print '<div class="center"><button type="submit" class="button">'.$title.'</button>'
		.' <a class="button button-cancel" href="'.$card.'" data-pv-cancel>'.$langs->trans('Cancel').'</a></div></form></div>';
}
if ($versions) {
	require __DIR__.'/versions.tpl.php';
}
