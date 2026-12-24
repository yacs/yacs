<?php
/**
 * Base skin -- helpers for the template
 *
 * Builds the accessible parts of the page that the core renders otherwise:
 * main menu, bread crumbs, search form and footer.
 * Derived skins may override any of these functions.
 *
 * @see skins/base/template.php
 * @see skins/skin_skeleton.php
 *
 * @author Christian Loubechine
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */

// stop hackers
defined('YACS') or exit('Script must be included');

Class Skin extends Skin_Skeleton {

	/**
	 * skin settings
	 *
	 * NO_KNACSS: this skin brings its own reset and layout, only yacss (styles of core components) is kept.
	 *
	 * BASE_ACCESSIBILITY: compliance level shown in the footer, as required by French law
	 * for public bodies -- 'none', 'partial' or 'full'.
	 * The statement is displayed only if an article has the nick name 'accessibility'.
	 */
	public static function initialize() {

		if(!defined('NO_KNACSS'))
			define('NO_KNACSS', TRUE);

		if(!defined('BASE_ACCESSIBILITY'))
			define('BASE_ACCESSIBILITY', 'none');
	}

	/**
	 * main menu, built from the regular site tabs
	 *
	 * The core list is reshaped:
	 * - the nav gets an id and an accessible name
	 * - a real button replaces the label used as a toggle on small screens
	 * - class 'init' stops Yacs.prepareMenus(), which turns a click on a tab into a drop-down command
	 * - the current tab gets aria-current
	 *
	 * @return string the menu, or an empty string
	 */
	public static function base_menu() {
		global $context;

		// tabs of the core, without sub-menus
		ob_start();
		Page::tabs(TRUE);
		$text = trim(ob_get_clean());
		if(!$text)
			return '';

		// remove the toggle label of the core
		$text = preg_replace('#<label[^>]*tabs-mini-toggle[^>]*>.*?</label>#s', '', $text);

		// the button to show the menu on small screens -- hidden until base.js handles it
		$button = '<button type="button" class="base-menu-toggle" aria-expanded="true" aria-controls="site_menu_list" hidden>'
			.i18n::s('Menu').'</button>';

		// identify the nav and the list
		$text = preg_replace('#<nav class="([^"]*)"\s*>\s*<ul\s*>#',
			'<nav class="$1 init" id="site_menu" aria-label="'.encode_field(i18n::s('Main menu')).'">'."\n".$button."\n".'<ul id="site_menu_list">',
			$text, 1);

		// flag the current tab
		if($top = Page::top_focus()) {
			$current = ($top == 'tab_home') ? 'page' : 'true';
			$text = preg_replace('#(<li id="'.preg_quote($top, '#').'"[^>]*>\s*<a )#', '$1aria-current="'.$current.'" ', $text, 1);
		}

		return $text."\n";
	}

	/**
	 * bread crumbs, as a list of links ended by the current page
	 *
	 * @return string the navigation, or an empty string at the front page
	 */
	public static function base_breadcrumb() {
		global $context;

		// nothing at the front page
		if($context['skin_variant'] == 'home')
			return '';

		$items = array();

		// always start from the front page
		$items[] = '<li><a href="'.$context['url_to_root'].'">'.i18n::s('Home').'</a></li>';

		// the path given by the script
		if(isset($context['path_bar']) && is_array($context['path_bar'])) {
			foreach($context['path_bar'] as $url => $label) {
				if(is_array($label))
					$label = $label[0];
				if($url == $context['url_to_root'])
					continue;
				$items[] = '<li>'.Skin::build_link($url, $label, 'basic').'</li>';
			}
		}

		// the current page, not linked
		if(isset($context['page_title']) && ($title = trim(strip_tags($context['page_title']))))
			$items[] = '<li aria-current="page">'.$title.'</li>';

		// only the front page: no need for crumbs
		if(count($items) < 2)
			return '';

		return '<nav class="base-breadcrumb" aria-label="'.encode_field(i18n::s('Breadcrumb')).'">'."\n"
			.'<ol>'."\n".implode("\n", $items)."\n".'</ol>'."\n"
			.'</nav>'."\n";
	}

	/**
	 * search form of the header
	 *
	 * @return string the form
	 */
	public static function base_search() {
		global $context;

		$value = '';
		if(isset($_REQUEST['search']) && is_string($_REQUEST['search']))
			$value = encode_field(strip_tags($_REQUEST['search']));

		return '<form id="base_search" class="base-search" role="search" action="'.$context['url_to_root'].'search.php" method="get">'."\n"
			.'<label for="base_search_words">'.i18n::s('Search on this site').'</label>'."\n"
			.'<input type="search" id="base_search_words" name="search" value="'.$value.'" maxlength="128">'."\n"
			.'<button type="submit">'.i18n::s('Search').'</button>'."\n"
			.'</form>'."\n";
	}

	/**
	 * links of the footer
	 *
	 * Legal pages expected on any public site: about (legal notice),
	 * privacy statement, site map, accessibility statement.
	 *
	 * @return string the list of links
	 */
	public static function base_footer() {
		global $context;

		$links = array();

		// accessibility statement, if the site has one
		if(is_callable(array('Articles', 'get')) && ($item = Articles::get('accessibility')) && ($item['active'] == 'Y')) {
			switch(BASE_ACCESSIBILITY) {
			case 'full':
				$label = i18n::s('Accessibility: fully compliant');
				break;
			case 'partial':
				$label = i18n::s('Accessibility: partially compliant');
				break;
			default:
				$label = i18n::s('Accessibility: not compliant');
				break;
			}
			$links[] = Skin::build_link(Articles::get_permalink($item), $label, 'basic');
		}

		// legal notice and privacy statement, created at installation
		if(is_callable(array('Articles', 'get_url'))) {
			$links[] = Skin::build_link(Articles::get_url('about'), i18n::s('about this site'), 'basic');
			$links[] = Skin::build_link(Articles::get_url('privacy'), i18n::s('privacy statement'), 'basic');
		}

		// the site map, second way to reach content after the menu (RGAA 12.1)
		$links[] = Skin::build_link('sections/', i18n::s('Site map'), 'basic');

		// a command to authenticate
		if(is_callable(array('Surfer', 'is_logged')) && !Surfer::is_logged())
			$links[] = Skin::build_link('users/login.php', i18n::s('login'), 'basic');

		$text = '<ul class="base-footer-links">'."\n".'<li>'.implode('</li>'."\n".'<li>', $links).'</li>'."\n".'</ul>'."\n";

		// copyright and reference to YACS
		$details = array();
		if(isset($context['site_copyright']) && $context['site_copyright'])
			$details[] = '&copy; '.$context['site_copyright'];
		if($context['host_name'] != 'www.yacs.fr')
			$details[] = sprintf(i18n::s('powered by %s'), Skin::build_link(i18n::s('http://www.yacs.fr/'), 'Yacs', 'external'));
		if($details)
			$text .= '<p class="base-copyright">'.implode(' &ndash; ', $details).'</p>'."\n";

		return $text;
	}

}
