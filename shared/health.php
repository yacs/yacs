<?php
/**
 * check the health of the site
 *
 * This class runs a series of read-only checks on content, search engine
 * optimization and server setup, and gathers results for control/health.php.
 * Nothing is changed: each result points to the page or to the tool where an
 * associate can decide what to do.
 *
 * Each check is cheap enough to run on demand, but none of them runs when a
 * regular page is rendered.
 *
 * Extensions can add their own checks through the hook 'control/health.php'.
 * The hooked script is included after core checks, and calls Health::add().
 * Example of a hook declaration:
 *
 * [php]
 * $hooks[] = array(
 *	'id'		=> 'control/health.php',
 *	'type'		=> 'include',
 *	'script'	=> 'included/mymodule/health.php',
 *	'label_en'	=> 'Check my module',
 *	'label_fr'	=> 'Contrôle de mon module',
 *	'source'	=> 'http://www.yacs.fr/' );
 * [/php]
 *
 * and the hooked script itself:
 *
 * [php]
 * Health::add_group('mymodule', 'My module');
 * Health::add('mymodule', 'Pending requests', Health::WARNING, 3, array(), 'mymodule/index.php');
 * [/php]
 *
 * @see control/health.php
 *
 * @author Christian Loubechine
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */
defined('YACS') or exit('Script must be included');

Class Health {

	// status of one check, from the best to the worst
	const OK = 'ok';
	const INFO = 'info';
	const WARNING = 'warning';
	const PROBLEM = 'problem';

	// maximum number of items listed below one check
	const MAX_DETAILS = 50;

	// sections created by the setup, that are not meant to be visited -- 'default' and 'global'
	// are left out on purpose, as they host regular pages, e.g., 'about' and 'privacy'
	const SYSTEM_SECTIONS = array('covers', 'extra_boxes', 'gadget_boxes', 'navigation_boxes',
		'processed_queries', 'queries', 'templates', 'threads');

	// articles created by the setup, that are not meant to be visited
	const SYSTEM_ARTICLES = array('cover', 'menu', 'extra_rss', 'event_template', 'information_template',
		'question_template', 'simple_template', 'thread_template', 'wiki_template');

	/**
	 * labels of groups, in display order
	 *
	 * @var array
	 */
	private static $groups = array();

	/**
	 * results of checks, per group
	 *
	 * @var array
	 */
	private static $results = array();

	/**
	 * record the result of one check
	 *
	 * @param string the group of this check, as declared with add_group()
	 * @param string what has been checked
	 * @param string one of Health::OK, Health::INFO, Health::WARNING, Health::PROBLEM
	 * @param mixed the value found, e.g., a number of items, or some text
	 * @param array items to be reviewed, as HTML strings
	 * @param string web address of the page that helps to fix it, if any, relative to the root
	 * @param string some explanation, if any
	 */
	public static function add($group, $label, $status, $value='', $details=array(), $link=NULL, $hint='') {

		// a group that has not been declared
		if(!isset(self::$groups[$group]))
			self::add_group($group, $group);

		self::$results[$group][] = array(
			'label'		=> $label,
			'status'	=> $status,
			'value'		=> $value,
			'details'	=> is_array($details) ? $details : array(),
			'link'		=> $link,
			'hint'		=> $hint);
	}

	/**
	 * declare a group of checks
	 *
	 * @param string the group id
	 * @param string the label displayed to the surfer
	 */
	public static function add_group($group, $label) {
		if(!isset(self::$groups[$group])) {
			self::$groups[$group] = $label;
			self::$results[$group] = array();
		}
	}

	/**
	 * run all checks
	 *
	 * @return array of groups, each with 'label' and 'results'
	 */
	public static function run() {
		global $context;

		self::$groups = array();
		self::$results = array();

		self::add_group('seo', i18n::s('Search engines'));
		self::add_group('content', i18n::s('Content and media'));
		self::add_group('system', i18n::s('Server and security'));

		self::check_seo();
		self::check_content();
		self::check_system();

		// let extensions add their own checks
		if(is_callable(array('Hooks', 'include_scripts')))
			Hooks::include_scripts('control/health.php');

		$groups = array();
		foreach(self::$groups as $group => $label)
			$groups[$group] = array('label' => $label, 'results' => self::$results[$group]);
		return $groups;
	}

	/**
	 * count results by status
	 *
	 * @param array as returned by run()
	 * @return array of status => count
	 */
	public static function summarize($groups) {
		$counts = array(self::PROBLEM => 0, self::WARNING => 0, self::INFO => 0, self::OK => 0);
		foreach($groups as $group)
			foreach($group['results'] as $result)
				if(isset($counts[$result['status']]))
					$counts[$result['status']]++;
		return $counts;
	}

	/**
	 * get the label of a status
	 *
	 * @param string the status
	 * @return string the label displayed to the surfer
	 */
	public static function get_status_label($status) {
		switch($status) {
		case self::OK:
			return i18n::s('OK');
		case self::INFO:
			return i18n::s('For information');
		case self::WARNING:
			return i18n::s('To be reviewed');
		case self::PROBLEM:
		default:
			return i18n::s('Problem');
		}
	}

	/**
	 * search engine optimization
	 */
	private static function check_seo() {
		global $context;

		$articles = SQL::table_name('articles');
		$sections = SQL::table_name('sections');
		$categories = SQL::table_name('categories');
		$files = SQL::table_name('files');
		$images = SQL::table_name('images');
		$members = SQL::table_name('members');

		// pages that a visitor can read: public, published, not expired, not a technical page
		$visible_articles = "(a.active = 'Y')"
			." AND (a.publish_date > '".NULL_DATE."') AND (a.publish_date <= '".SQL::escape($context['now'])."')"
			." AND ((a.expiry_date IS NULL) OR (a.expiry_date <= '".NULL_DATE."') OR (a.expiry_date > '".SQL::escape($context['now'])."'))"
			." AND ((a.nick_name IS NULL) OR (a.nick_name NOT IN ('".implode("', '", self::SYSTEM_ARTICLES)."')))"
			." AND NOT ((a.anchor_type = 'section') AND a.anchor_id IN (SELECT ss.id FROM ".$sections." AS ss"
			." WHERE ss.nick_name IN ('".implode("', '", self::SYSTEM_SECTIONS)."')))";
		$visible_sections = "(s.active = 'Y')"
			." AND ((s.nick_name IS NULL) OR (s.nick_name NOT IN ('".implode("', '", self::SYSTEM_SECTIONS)."')))";

		// sections without any text, page, sub-section or file -- a soft 404 for search engines
		// an overlay or a specific view script (option view_as_xxx) provides content of its own
		$query = "SELECT s.id, s.title, s.nick_name FROM ".$sections." AS s"
			." WHERE ".$visible_sections
			." AND ((s.description IS NULL) OR (TRIM(s.description) = ''))"
			." AND ((s.overlay IS NULL) OR (s.overlay = ''))"
			." AND (COALESCE(s.options, '') NOT LIKE '%view_as_%')"
			." AND NOT EXISTS (SELECT 1 FROM ".$articles." AS a WHERE (a.anchor_type = 'section') AND (a.anchor_id = s.id) AND ".$visible_articles.")"
			." AND NOT EXISTS (SELECT 1 FROM ".$sections." AS c WHERE (c.anchor_type = 'section') AND (c.anchor_id = s.id) AND (c.active = 'Y'))"
			." AND NOT EXISTS (SELECT 1 FROM ".$files." AS f WHERE (f.anchor_type = 'section') AND (f.anchor_id = s.id) AND (f.active = 'Y'))"
			." ORDER BY s.title";
		self::add_list('seo', i18n::s('Empty sections open to search engines'), $query, 'section', self::WARNING,
			i18n::s('A page without content is reported as a soft 404. Add some text, publish pages, or restrict access.'));

		// categories without any text, member or sub-category -- weekly and monthly archives are not indexed
		$query = "SELECT c.id, c.title, c.nick_name FROM ".$categories." AS c"
			." WHERE (c.active = 'Y')"
			." AND ((c.nick_name IS NULL) OR ((c.nick_name NOT IN ('weekly', 'monthly'))"
			." AND (c.nick_name NOT LIKE 'week %') AND (c.nick_name NOT LIKE 'month %')))"
			." AND ((c.description IS NULL) OR (TRIM(c.description) = ''))"
			." AND NOT EXISTS (SELECT 1 FROM ".$members." AS m WHERE (m.anchor_type = 'category') AND (m.anchor_id = c.id))"
			." AND NOT EXISTS (SELECT 1 FROM ".$categories." AS k WHERE (k.anchor_type = 'category') AND (k.anchor_id = c.id) AND (k.active = 'Y'))"
			." ORDER BY c.title";
		self::add_list('seo', i18n::s('Empty categories open to search engines'), $query, 'category', self::WARNING,
			i18n::s('A page without content is reported as a soft 404. Add some text, assign pages, or delete the category.'));

		// pages without introduction nor text -- no meta description at all
		$query = "SELECT a.id, a.title, a.nick_name FROM ".$articles." AS a"
			." WHERE ".$visible_articles
			." AND ((a.introduction IS NULL) OR (TRIM(a.introduction) = ''))"
			." AND ((a.description IS NULL) OR (TRIM(a.description) = ''))"
			." ORDER BY a.edit_date DESC";
		self::add_list('seo', i18n::s('Published pages without introduction nor text'), $query, 'article', self::WARNING,
			i18n::s('Search engines get no description for these pages.'));

		// pages without introduction -- the meta description is cut from the text
		$query = "SELECT a.id, a.title, a.nick_name FROM ".$articles." AS a"
			." WHERE ".$visible_articles
			." AND ((a.introduction IS NULL) OR (TRIM(a.introduction) = ''))"
			." AND NOT ((a.description IS NULL) OR (TRIM(a.description) = ''))"
			." ORDER BY a.edit_date DESC";
		self::add_list('seo', i18n::s('Published pages without introduction'), $query, 'article', self::INFO,
			i18n::s('The description given to search engines is cut from the beginning of the text. An introduction written for this purpose is better.'));

		// same title on several pages
		$query = "SELECT a.title, COUNT(*) AS total, SUBSTRING_INDEX(GROUP_CONCAT(a.id ORDER BY a.id), ',', 20) AS ids FROM ".$articles." AS a"
			." WHERE ".$visible_articles
			." GROUP BY a.title HAVING COUNT(*) > 1 ORDER BY total DESC, a.title";
		$details = array();
		$value = '?';
		$count = 0;
		if($result = SQL::query($query)) {
			$value = 0;
			while($row = SQL::fetch($result)) {
				$count++;
				$value += $row['total'];
				if(count($details) >= self::MAX_DETAILS)
					continue;
				$links = array();
				foreach(explode(',', $row['ids']) as $id)
					$links[] = Skin::build_link(Articles::get_url($id), '#'.(int)$id, 'basic');
				if($row['total'] > count($links))
					$links[] = '...';
				$details[] = self::encode_title($row['title']).' ('.implode(', ', $links).')';
			}
		}
		self::add('seo', i18n::s('Published pages that share the same title'),
			$value === '?' ? self::INFO : ($value ? self::WARNING : self::OK),
			$value, self::complete_list($details, $count), NULL,
			i18n::s('Search engines may consider these pages as duplicates.'));

		// long titles are cut in search results
		$query = "SELECT a.id, a.title, a.nick_name FROM ".$articles." AS a"
			." WHERE ".$visible_articles." AND (CHAR_LENGTH(a.title) > 70)"
			." ORDER BY CHAR_LENGTH(a.title) DESC";
		self::add_list('seo', i18n::s('Titles longer than 70 characters'), $query, 'article', self::INFO,
			i18n::s('Search engines cut long titles in their results.'));

		// pages without an image of their own -- the image of the skin is used when sharing them
		$query = "SELECT a.id, a.title, a.nick_name FROM ".$articles." AS a"
			." WHERE ".$visible_articles
			." AND ((a.icon_url IS NULL) OR (a.icon_url = ''))"
			." AND NOT EXISTS (SELECT 1 FROM ".$images." AS i WHERE (i.anchor_type = 'article') AND (i.anchor_id = a.id))"
			." ORDER BY a.edit_date DESC";
		self::add_list('seo', i18n::s('Published pages without image'), $query, 'article', self::INFO,
			i18n::s('Social networks and search engines get the default image of the site for these pages.'));

		// default image to share pages, as in Anchor::get_share_image()
		$default_image = '';
		if(isset($context['skin']) && $context['skin']) {
			foreach(array('og-default.jpg', 'og-default.png', 'logo.png', 'logo.jpg') as $name) {
				if(file_exists($context['path_to_root'].$context['skin'].'/'.$name)) {
					$default_image = $name;
					break;
				}
			}
		}
		self::add('seo', i18n::s('Default image to share pages'),
			$default_image ? self::OK : self::WARNING,
			$default_image ? $default_image : i18n::s('missing'), array(), NULL,
			i18n::s('Put og-default.jpg or og-default.png at the root of the skin, at least 1200 pixels wide.'));

		// relative links break when the site is moved
		$query = "SELECT a.id, a.title, a.nick_name FROM ".$articles." AS a"
			." WHERE ".$visible_articles
			." AND ((a.description LIKE '%\"../%') OR (a.description LIKE '%''../%')"
			." OR (a.description LIKE '%]../%') OR (a.description LIKE '%[../%'))"
			." ORDER BY a.edit_date DESC";
		self::add_list('seo', i18n::s('Pages with relative links (../)'), $query, 'article', self::WARNING,
			i18n::s('These links are broken as soon as the site moves to another folder. Prefer links starting with a slash.'));

		// description of the site
		$description = isset($context['site_description']) ? trim(strip_tags($context['site_description'])) : '';
		if(!$description || ($description == 'YACS Community'))
			self::add('seo', i18n::s('Description of the site'), self::PROBLEM, i18n::s('missing or left by default'),
				array(), 'skins/configure.php',
				i18n::s('This text describes the front page to search engines.'));
		else
			self::add('seo', i18n::s('Description of the site'), self::OK, sprintf(i18n::s('%d characters'), function_exists('mb_strlen') ? mb_strlen($description) : strlen($description)),
				array(), 'skins/configure.php');

		// the site is hidden to search engines
		$blocked = array();
		$robots = Safe::file_get_contents($context['path_to_root'].'robots.txt');
		if($robots === FALSE || $robots === '')
			self::add('seo', 'robots.txt', self::WARNING, i18n::s('missing'), array(), NULL,
				i18n::s('Search engines will crawl technical folders of the server.'));
		else {
			if(self::is_blocked_by_robots($robots))
				$blocked[] = i18n::s('robots.txt forbids the whole site.');
			self::add('seo', 'robots.txt', $blocked ? self::PROBLEM : self::OK, $blocked ? $blocked[0] : i18n::s('present'));
		}
		if(isset($context['site_head']) && preg_match('/<meta[^>]+name=["\']?robots["\']?[^>]+noindex/i', $context['site_head']))
			self::add('seo', i18n::s('Additional meta tags'), self::PROBLEM, 'noindex', array(), 'skins/configure.php',
				i18n::s('A noindex tag has been added to every page of the site.'));
	}

	/**
	 * content and media
	 */
	private static function check_content() {
		global $context;

		$articles = SQL::table_name('articles');

		// images that are not on disk anymore
		$details = array();
		$count = 0;
		$query = "SELECT id, anchor, image_name FROM ".SQL::table_name('images')." ORDER BY anchor LIMIT 0, 50000";
		if($result = SQL::query($query)) {
			while($row = SQL::fetch($result)) {
				if(file_exists($context['path_to_root'].Files::get_path($row['anchor'], 'images').'/'.$row['image_name']))
					continue;
				$count++;
				if(count($details) < self::MAX_DETAILS)
					$details[] = Skin::build_link(Images::get_url($row['id']), self::encode_title($row['image_name']), 'basic')
						.' '.self::encode_title($row['anchor']);
			}
			self::add('content', i18n::s('Images missing on disk'), $count ? self::PROBLEM : self::OK, $count, self::complete_list($details, $count), 'images/check.php');
		}

		// big images slow pages down
		$details = array();
		$count = 0;
		$query = "SELECT id, image_name, image_size FROM ".SQL::table_name('images')
			." WHERE image_size > 1048576 ORDER BY image_size DESC";
		if($result = SQL::query($query)) {
			while($row = SQL::fetch($result)) {
				$count++;
				if(count($details) < self::MAX_DETAILS)
					$details[] = Skin::build_link(Images::get_url($row['id']), self::encode_title($row['image_name']), 'basic')
						.' ('.self::format_size($row['image_size']).')';
			}
			self::add('content', i18n::s('Images heavier than 1 MB'), $count ? self::WARNING : self::OK, $count, self::complete_list($details, $count), NULL,
				i18n::s('Heavy images slow pages down, and search engines take loading time into account.'));
		}

		// files that are not on disk anymore -- remote files are not checked
		$details = array();
		$count = 0;
		$query = "SELECT id, anchor, file_name FROM ".SQL::table_name('files')
			." WHERE (file_href IS NULL) OR (file_href = '') ORDER BY anchor LIMIT 0, 50000";
		if($result = SQL::query($query)) {
			while($row = SQL::fetch($result)) {
				if(file_exists($context['path_to_root'].Files::get_path($row['anchor']).'/'.$row['file_name']))
					continue;
				$count++;
				if(count($details) < self::MAX_DETAILS)
					$details[] = Skin::build_link(Files::get_url($row['id']), self::encode_title($row['file_name']), 'basic')
						.' '.self::encode_title($row['anchor']);
			}
			self::add('content', i18n::s('Files missing on disk'), $count ? self::PROBLEM : self::OK, $count, self::complete_list($details, $count), 'files/check.php');
		}

		// pages waiting for publication
		$query = "SELECT COUNT(*) FROM ".$articles." AS a"
			." WHERE ((a.publish_date IS NULL) OR (a.publish_date <= '".NULL_DATE."'))";
		if(($count = SQL::query_scalar($query)) !== NULL)
			self::add('content', i18n::s('Pages waiting for publication'), $count ? self::INFO : self::OK, (int)$count, array(), 'articles/review.php');
	}

	/**
	 * server and security
	 */
	private static function check_system() {
		global $context;

		// version of PHP
		$status = version_compare(PHP_VERSION, '8.1.0', '<') ? self::PROBLEM : self::OK;
		self::add('system', 'PHP', $status, phpversion(), array(), NULL,
			$status == self::OK ? '' : i18n::s('This version of PHP is not supported anymore.'));

		// version of YACS
		self::add('system', 'YACS', self::INFO, encode_field(implode(', ', Scripts::get_version())), array(), 'scripts/');

		// server switched off
		if(file_exists($context['path_to_root'].'parameters/switch.off'))
			self::add('system', i18n::s('Server switch'), self::PROBLEM, i18n::s('off'), array(), 'control/switch.php');

		// demonstration mode
		if(file_exists($context['path_to_root'].'parameters/demo.flag'))
			self::add('system', i18n::s('Demonstration mode'), self::WARNING, i18n::s('on'));

		// debug mode writes a lot to the disk
		$debug = isset($context['with_debug']) && ($context['with_debug'] == 'Y');
		self::add('system', i18n::s('Debug mode'), $debug ? self::WARNING : self::OK, $debug ? i18n::s('on') : i18n::s('off'),
			array(), Surfer::has_all() ? 'control/configure.php' : NULL,
			$debug ? i18n::s('Turn it off once the investigation is over.') : '');

		// upgrade scripts waiting for execution
		$scripts = Safe::glob($context['path_to_root'].'scripts/run_once/*.php');
		$count = is_array($scripts) ? count($scripts) : 0;
		self::add('system', i18n::s('Scripts to run once'), $count ? self::WARNING : self::OK, $count,
			$count ? array_map(function($path) { return encode_field(basename($path)); }, $scripts) : array(),
			$count ? 'scripts/run_once.php' : NULL);

		// javascript bundles older than their sources
		$stale = array();
		$bundles = array(
			'temporary/library_js_header.min.js' => array('included/browser/js_header/*.js'),
			'temporary/library_js_endpage.min.js' => array('included/browser/js_endpage/*.js', 'shared/yacs.js'));
		foreach($bundles as $bundle => $sources) {
			if(!$stamp = Safe::filemtime($context['path_to_root'].$bundle))
				continue;
			foreach($sources as $pattern) {
				$paths = (strpos($pattern, '*') !== FALSE) ? Safe::glob($context['path_to_root'].$pattern) : array($context['path_to_root'].$pattern);
				if(!is_array($paths))
					continue;
				foreach($paths as $path)
					if(Safe::filemtime($path) > $stamp)
						$stale[] = encode_field(substr($path, strlen($context['path_to_root'])));
			}
		}
		self::add('system', i18n::s('Javascript bundles'), $stale ? self::WARNING : self::OK,
			$stale ? i18n::s('older than their sources') : i18n::s('up to date'), $stale,
			$stale ? 'tools/jsmin.php' : NULL);

		// background processing -- ticks are also triggered by page views, hourly jobs are not
		$stamp = Values::get_stamp('cron.hourly');
		if(!$stamp || ($stamp <= NULL_DATE))
			self::add('system', i18n::s('Scheduled tasks'), self::WARNING, i18n::s('never'), array(), 'agents/',
				i18n::s('cron.php is not launched by the server. Hourly and daily jobs do not run.'));
		elseif(SQL::strtotime($stamp) < time() - 3*3600)
			self::add('system', i18n::s('Scheduled tasks'), self::WARNING, Skin::build_date($stamp), array(), 'agents/',
				i18n::s('cron.php has not run for more than three hours.'));
		else
			self::add('system', i18n::s('Scheduled tasks'), self::OK, Skin::build_date($stamp), array(), 'agents/');

		// logs and backups must not be served
		if(!file_exists($context['path_to_root'].'temporary/.htaccess'))
			self::add('system', i18n::s('Protection of the temporary folder'), self::PROBLEM, i18n::s('missing'), array(), NULL,
				i18n::s('temporary/.htaccess is missing: logs and backups can be downloaded by anyone.'));

		// backups left on the server
		$backups = array();
		foreach(array('temporary/*.sql', 'temporary/*.sql.gz', 'temporary/backup_*.zip', '*.sql', '*.sql.gz') as $pattern)
			if($paths = Safe::glob($context['path_to_root'].$pattern))
				foreach($paths as $path)
					$backups[] = encode_field(substr($path, strlen($context['path_to_root'])));
		self::add('system', i18n::s('Backups left on the server'), $backups ? self::WARNING : self::OK, count($backups), $backups,
			NULL, $backups ? i18n::s('Download them, then delete them from the server.') : '');

		// database tools left at the root of the site
		$tools = array();
		foreach(array('adminer*.php', '*phpmyadmin*', 'phpinfo*.php', 'info.php') as $pattern)
			if($paths = Safe::glob($context['path_to_root'].$pattern))
				foreach($paths as $path)
					$tools[] = encode_field(basename($path));
		self::add('system', i18n::s('Administration tools at the root of the site'), $tools ? self::PROBLEM : self::OK, count($tools), $tools,
			NULL, $tools ? i18n::s('Anyone can try to use them. Delete them once the work is over.') : '');

		// the installation window is still open
		if(file_exists($context['path_to_root'].'parameters/install.open'))
			self::add('system', i18n::s('Installation window'), self::WARNING, 'parameters/install.open', array(), NULL,
				i18n::s('The installation is over, delete this file.'));

		// slow scripts, from figures gathered by agents/profiles.php since the last purge
		$profiles = SQL::table_name('profiles');
		if(SQL::has_table('profiles')) {
			$query = "SELECT url, total_hits, total_time / total_hits AS average FROM ".$profiles
				." WHERE (total_hits > 20) AND (total_time / total_hits > 1)"
				." ORDER BY average DESC";
			if($result = SQL::query($query)) {
				$details = array();
				while($row = SQL::fetch($result))
					$details[] = encode_field($row['url']).' ('.sprintf(i18n::s('%s s on average, %d calls'),
						number_format($row['average'], 2, ($context['language'] == 'fr') ? ',' : '.', ' '), $row['total_hits']).')';
				self::add('system', i18n::s('Slow scripts'), $details ? self::WARNING : self::OK, count($details),
					self::complete_list(array_slice($details, 0, self::MAX_DETAILS), count($details)), 'agents/',
					i18n::s('Scripts that take more than one second on average, over more than 20 calls. See the tab Performance.'));
			}
		}

		// size of the temporary folder
		$size = 0;
		if($paths = Safe::glob($context['path_to_root'].'temporary/*'))
			foreach($paths as $path)
				if(is_file($path))
					$size += (int)Safe::filesize($path);
		self::add('system', i18n::s('Temporary folder'), $size > 100*1048576 ? self::WARNING : self::INFO,
			self::format_size($size), array(), 'control/purge.php');
	}

	/**
	 * run a query and record the items it finds
	 *
	 * @param string the group of this check
	 * @param string what has been checked
	 * @param string the SQL query, with columns id, title and nick_name
	 * @param string 'article', 'section' or 'category'
	 * @param string the status when some items are found, Health::WARNING or Health::INFO
	 * @param string some explanation, if any
	 */
	private static function add_list($group, $label, $query, $type, $status, $hint='') {

		// the query has failed -- the reason is in the log
		if(!$result = SQL::query($query)) {
			self::add($group, $label, self::INFO, '?', array(), NULL, $hint);
			return;
		}

		$items = array();
		$count = 0;
		while($row = SQL::fetch($result)) {
			$count++;
			if($count > self::MAX_DETAILS)
				continue;

			switch($type) {
			case 'section':
				$url = Sections::get_url($row['id'], 'view', $row['title'], $row['nick_name']);
				break;
			case 'category':
				$url = Categories::get_url($row['id'], 'view', $row['title']);
				break;
			case 'article':
			default:
				$url = Articles::get_url($row['id'], 'view', $row['title'], $row['nick_name']);
				break;
			}
			$title = trim(self::encode_title($row['title']));
			$items[] = Skin::build_link($url, $title ? $title : '#'.(int)$row['id'], 'basic');
		}

		self::add($group, $label, $count ? $status : self::OK, $count, self::complete_list($items, $count), NULL, $hint);
	}

	/**
	 * tell that a list has been cut
	 *
	 * @param array items to be displayed, as HTML strings
	 * @param int number of items actually found
	 * @return array the same list, with one more line if some items are missing
	 */
	private static function complete_list($items, $count) {
		if($count > count($items))
			$items[] = sprintf(i18n::s('and %d more'), $count - count($items));
		return $items;
	}

	/**
	 * check that robots.txt forbids the whole site to every robot
	 *
	 * A rule given to some robots only, e.g., GPTBot, is a legitimate choice of the webmaster.
	 *
	 * @param string content of the file
	 * @return boolean TRUE if 'Disallow: /' applies to 'User-agent: *'
	 */
	private static function is_blocked_by_robots($robots) {

		$everyone = FALSE;	// current group applies to all robots
		$in_rules = FALSE;	// at least one rule has been read in current group
		$blocked = FALSE;
		foreach(preg_split('/\R/', $robots) as $line) {

			// drop comments
			$line = trim(preg_replace('/#.*$/', '', $line));
			if(!preg_match('/^([a-z-]+)\s*:\s*(.*)$/i', $line, $matches))
				continue;
			$name = strtolower($matches[1]);

			// several user agents can share the same rules
			if($name == 'user-agent') {
				if($in_rules)
					$everyone = FALSE;
				$in_rules = FALSE;
				if($matches[2] == '*')
					$everyone = TRUE;

			} elseif(($name == 'disallow') || ($name == 'allow')) {
				$in_rules = TRUE;
				if($everyone && in_array($matches[2], array('/', '/*'))) {

					// at the same length, the less restrictive rule wins
					if($name == 'allow')
						return FALSE;
					$blocked = TRUE;
				}
			}
		}
		return $blocked;
	}

	/**
	 * protect a title before display
	 *
	 * @param string the title, as stored in the database
	 * @return string safe HTML
	 */
	private static function encode_title($title) {
		return encode_field(strip_tags((string)$title));
	}

	/**
	 * format a size in megabytes
	 *
	 * @param int number of bytes
	 * @return string
	 */
	private static function format_size($bytes) {
		global $context;
		$value = number_format($bytes / 1048576, 1, ($context['language'] == 'fr') ? ',' : '.', ' ');
		return sprintf(i18n::s('%s MB'), $value);
	}

}
