<?php
/**
 * Base skin -- page template
 *
 * A simple and accessible skin (RGAA 4.1 / WCAG 2.2 AA), made to be adapted.
 *
 * Structure:
 * - quick access links
 * - header: site name, slogan, search form, main menu, bread crumbs
 * - main content, then one side column with navigation and extra components
 * - footer: legal links
 *
 * The side column is rendered only if it has some content: the page then has
 * two columns on large screens, else one. On small screens everything is
 * stacked, main content first.
 *
 * Settings (colors, fonts, widths, side of the column) are in tune.scss.
 *
 * /!\ Yacs Vercors or upper required /!\
 *
 * @author Christian Loubechine
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */

// stop hackers
defined('YACS') or exit('Script must be included');

// language of the page
$language = isset($context['page_language']) ? $context['page_language'] : $context['language'];

// build components first, so that empty ones are not rendered at all
$menu = Skin::base_menu();
$breadcrumb = Skin::base_breadcrumb();

ob_start();
Page::content();
$content = ob_get_clean();

ob_start();
Page::side();
Page::extra_panel(NULL, FALSE);
$aside = trim(ob_get_clean());

// an aside with no text and no image is dropped
if(!trim(strip_tags($aside, '<img><svg><iframe><video><form>')))
	$aside = '';

// start the page
echo '<!doctype html>'."\n"
	.'<html lang="'.encode_field($language).'">'."\n"
	.'<head>'."\n";

// not given by Page::meta()
echo '<meta charset="'.encode_field($context['charset']).'">'."\n"
	.'<meta name="viewport" content="width=device-width, initial-scale=1">'."\n";

// icon of the skin, unless the site has its own
if(!$context['site_icon'])
	echo '<link rel="icon" href="'.$context['url_to_root'].$context['skin'].'/favicon32.png" type="image/png">'."\n";

// other head directives, including the style sheet of the skin
Page::meta();

echo '</head>'."\n";

// body id is the skin variant, as with Page::body()
$classes = array('base');
if($aside)
	$classes[] = 'base-has-aside';
echo '<body'.($context['skin_variant'] ? ' id="'.encode_field($context['skin_variant']).'"' : '').' class="'.implode(' ', $classes).'">'."\n";

// quick access links, shown when they get the focus
echo '<nav class="y-away base-skiplinks" aria-label="'.encode_field(i18n::s('Quick access')).'">'."\n"
	.'<ul>'."\n"
	.'<li><a href="#main_content">'.i18n::s('Skip to main content').'</a></li>'."\n";
if($menu)
	echo '<li><a href="#site_menu">'.i18n::s('Skip to main menu').'</a></li>'."\n";
echo '<li><a href="#base_search_words">'.i18n::s('Skip to search').'</a></li>'."\n"
	.'</ul>'."\n"
	.'</nav>'."\n";

// page header
echo '<header id="header_panel" class="base-header">'."\n"
	.'<div class="base-header-inner">'."\n"
	.'<div class="base-brand">'."\n";

// the site name, a link to the front page -- not a heading, the page title is the h1
if($context['site_name'])
	echo '<p id="header_title"><a href="'.$context['url_to_root'].'">'.$context['site_name'].'</a></p>'."\n";

if(isset($context['site_slogan']) && $context['site_slogan'])
	echo '<p id="header_slogan">'.$context['site_slogan'].'</p>'."\n";

echo '</div>'."\n";

echo Skin::base_search();

echo '</div>'."\n";

echo $menu;

echo '</header>'."\n";

// main content and side column
echo '<div class="base-layout">'."\n";

echo $breadcrumb;

echo '<main id="main_content" class="base-main" tabindex="-1">'."\n"
	.$content
	.'</main>'."\n";

if($aside)
	echo '<div id="side_panel" class="base-aside">'."\n".$aside."\n".'</div>'."\n";

echo '</div>'."\n";

// page footer
echo '<footer id="footer_panel" class="base-footer">'."\n"
	.'<div class="base-footer-inner">'."\n"
	.Skin::base_footer()
	.'</div>'."\n"
	.'</footer>'."\n";

// dynamic footer of the page, including scripts -- after the footer, never in it
echo $context['page_footer'];

// menu button for small screens
Page::defer_script($context['skin'].'/base-menu.js', TRUE);

echo '</body>'."\n"
	.'</html>';
