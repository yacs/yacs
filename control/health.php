<?php
/**
 * check the health of the site
 *
 * This page runs read-only checks on search engine optimization, content,
 * media and server setup, and lists what should be reviewed by an associate.
 * Nothing is changed here: each line links to the page or the tool that
 * helps to fix the issue.
 *
 * Checks are implemented in [script]shared/health.php[/script]. Extensions
 * add their own checks through the hook 'control/health.php'.
 *
 * Longer checks, such as broken links to other web sites, are not run here,
 * but listed at the bottom of the page.
 *
 * To run this script, the surfer has to be an associate.
 *
 * @see shared/health.php
 *
 * @author Christian Loubechine
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */

// common definitions and initial processing
include_once '../shared/global.php';
include_once $context['path_to_root'].'shared/health.php';

// load localized strings
i18n::bind('control');

// load the skin
load_skin('control');

// do not index this page
$context->sif('robots','noindex');

// the path to this page
$context['path_bar'] = array( 'control/' => i18n::s('Control Panel') );

// the title of the page
$context['page_title'] = i18n::s('Health of the site');

// the user has to be an associate
if(!Surfer::is_associate()) {
	Safe::header('Status: 401 Unauthorized', TRUE, 401);
	Logger::error(i18n::s('You are not allowed to perform this operation.'));

	// forward to the control panel
	$menu = array('control/' => i18n::s('Control Panel'));
	$context['text'] .= Skin::build_list($menu, 'menu_bar');

// run all checks
} else {

	// some time may be needed to scan files on disk
	Safe::set_time_limit(60);

	$groups = Health::run();

	// summary
	$counts = Health::summarize($groups);
	$context['text'] .= '<p class="health-summary">'
		.sprintf(i18n::s('%d problems, %d points to be reviewed, %d checks passed.'),
			$counts[Health::PROBLEM], $counts[Health::WARNING], $counts[Health::OK])
		.'</p>'."\n";
	$context['text'] .= '<p>'.i18n::s('Nothing is changed by this page. Follow the links to review each point.').'</p>'."\n";

	// one table per group of checks
	foreach($groups as $id => $group) {
		if(!count($group['results']))
			continue;

		$text = '<table class="health" id="health_'.encode_field($id).'">'."\n"
			.'<caption>'.$group['label'].'</caption>'."\n"
			.'<thead><tr><th scope="col">'.i18n::s('Check').'</th><th scope="col">'.i18n::s('Status').'</th><th scope="col">'.i18n::s('Result').'</th></tr></thead>'."\n"
			.'<tbody>'."\n";

		foreach($group['results'] as $result) {

			// what has been checked, and why it matters
			$label = $result['label'];
			if($result['hint'])
				$label .= '<span class="health-hint">'.$result['hint'].'</span>';

			// the status, written in plain words
			$status = '<span class="health-status health-'.encode_field($result['status']).'">'.Health::get_status_label($result['status']).'</span>';

			// the value, a link to the tool, and the list of items to review
			$value = '<span class="health-value">'.$result['value'].'</span>';
			if($result['link'])
				$value .= ' '.Skin::build_link($result['link'], i18n::s('Open'), 'basic');
			if(count($result['details']))
				$value .= '<details><summary>'.i18n::s('Show the list').'</summary>'
					.'<ul><li>'.implode('</li><li>', $result['details']).'</li></ul></details>';

			$text .= '<tr class="health-'.encode_field($result['status']).'"><th scope="row">'.$label.'</th><td>'.$status.'</td><td>'.$value.'</td></tr>'."\n";
		}

		$text .= '</tbody>'."\n".'</table>'."\n";
		$context['text'] .= $text;
	}

	// longer checks, run on demand
	$tools = array();
	$tools['links/check.php'] = i18n::s('Broken links to other web sites');
	$tools['images/check.php'] = i18n::s('Unused images');
	$tools['articles/check.php'] = i18n::s('Orphan pages');
	$tools['sections/check.php'] = i18n::s('Orphan sections');
	$tools['categories/check.php'] = i18n::s('Orphan categories');
	$tools['comments/check.php'] = i18n::s('Orphan comments');
	$tools['files/check.php'] = i18n::s('Orphan files');
	$tools['tools/check_content.php'] = i18n::s('Suspicious content');
	$tools['scripts/check.php'] = i18n::s('Integrity of the software');
	$context['text'] .= Skin::build_box(i18n::s('Other checks'), Skin::build_list($tools, 'menu_bar'), 'header1', 'health_tools');

	// a few styles, to be refined by the skin
	Page::insert_style(
		'table.health { width: 100%; border-collapse: collapse; margin: 0 0 2em 0; }'."\n"
		.'table.health caption { caption-side: top; text-align: left; font-size: 1.25em; font-weight: bold; font-style: normal; color: inherit; padding: .5em 0; }'."\n"
		.'table.health th, table.health td { text-align: left; vertical-align: top; padding: .5em; border-bottom: 1px solid #ccc; }'."\n"
		.'table.health tbody th { font-weight: normal; }'."\n"
		.'.health-hint { display: block; font-size: .9em; color: #555; margin-top: .25em; }'."\n"
		.'.health-status { display: inline-block; padding: .1em .5em; border-radius: .25em; white-space: nowrap; font-weight: bold; }'."\n"
		.'.health-status.health-ok { background: #e3f4e6; color: #1b5e20; }'."\n"
		.'.health-status.health-info { background: #e8eef7; color: #1a3d6d; }'."\n"
		.'.health-status.health-warning { background: #fff1d6; color: #6b4300; }'."\n"
		.'.health-status.health-problem { background: #fbe3e3; color: #8a1c1c; }'."\n"
		.'table.health details { margin-top: .5em; }'."\n"
		);

	// back to the control panel
	$context['page_tools'][] = Skin::build_link('control/', i18n::s('Control Panel'));
}

// render the skin
render_skin();
