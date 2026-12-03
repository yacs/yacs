<?php
/**
 * Base skin -- descriptor
 *
 * @author Christian Loubechine
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */

// stop hackers
defined('YACS') or exit('Script must be included');

// let share this skin
global $skins;
$skins['skins/base'] = array(
	'label_en' => 'Base',
	'label_fr' => 'Base',
	'description_en' => 'A simple and accessible skin (RGAA, WCAG 2.2 AA), in one or two columns, made to be adapted',
	'description_fr' => 'Un habillage simple et accessible (RGAA, WCAG 2.2 AA), sur une ou deux colonnes, fait pour être adapté',
	'thumbnail' => 'preview.png',
	'home_url' => 'http://www.yacs.fr' );
