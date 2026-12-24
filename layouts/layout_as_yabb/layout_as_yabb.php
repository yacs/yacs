<?php
/**
 * layout entites as boards in a yabb forum
 *
 * This script layouts sections as boards in a discussion forum.
 *
 * The title of each section is also a link to the section itself.
 * A title attribute of the link displays the reference to use to link to the page.
 *
 * Moderators are listed below each board, if any.
 * Moderators of a board are the members who have been explicitly assigned as editors of the related section.
 *
 * The script also lists children boards, if any.
 * This helps to provide a comprehensive view to forum surfers.
 * 
 * The title of each article is also a link to the article itself.
 * A title attribute of the link displays the reference to use to link to the page (Thanks to Anatoly).
 *
 * Articles can be sorted from the headers of the table, see layout_as_yabb.js.
 * The table has the class 'yabb_board', because 'yabb' is also used for threads of comments.
 *
 * @see sections/view.php
 *
 * The initial development of YACS forum has been heavily inspired by YABB.
 *
 * @link http://www.yabbforum.com/ Yet Another Bulletin Board
 *
 * @author Bernard Paques
 * @author GnapZ
 * @author Thierry Pinelli [email]contact@vdp-digital.com[/email]
 * @author Alexis Raimbault
 * @tester Anatoly
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */
Class Layout_as_yabb extends Layout_interface {
    
    
        /**
	 * the preferred number of items for this layout
	 *
	 * @return 50
	 *
	 * @see layouts/layout.php
	 */
	function items_per_page() {
		return 50;
	}
    

	/**
	 * list sections as boards, or articles as topics, in a forum
	 *
	 * @param resource the SQL result
	 * @return string the rendered text
	 *
	 * @see layouts/layout.php
	 */
	function layout($result) {

		// empty list
		if(!SQL::count($result))
			return '';

		$text = '';

		// one table per family of sections
		if($this->listed_type == 'section') {
			$family = '';
			$rows = array();
			while($item = SQL::fetch($result)) {

				// change the family
				if(isset($item['family']) && ($item['family'] != $family)) {
					$text .= $this->build_table($rows, $family);
					$family = $item['family'];
					$rows = array();
				}

				$rows[] = $this->build_board($item);
			}
			$text .= $this->build_table($rows, $family);

		// only one table of articles
		} else {
			$rows = array();
			while($item = SQL::fetch($result))
				$rows[] = $this->build_topic($item);
			$text .= $this->build_table($rows);
		}

		// end of processing
		SQL::free($result);

		$this->load_scripts_n_styles();
		return $text;
	}

	/**
	 * build one table
	 *
	 * Roles are explicit because rows are turned to blocks on small screens, and
	 * some browsers do not expose a table to assistive technologies in this case.
	 * On small screens, headers are replaced by the attribute data-label of cells.
	 *
	 * @param array rows, each of them being a list of array($content, $sort_key)
	 * @param string title of the table, if any
	 * @return string some HTML
	 */
	protected function build_table($rows, $family='') {
		static $count = 0;

		// nothing to show
		if(!count($rows))
			return '';

		// labels of columns, and related classes
		if($this->listed_type == 'section') {
			$name = i18n::s('Board');
			$headers = array(
				array(i18n::s('Board'), 'yabb_main'),
				array(i18n::s('Topics'), 'yabb_number'),
				array(i18n::s('Last post'), 'yabb_last'));
			$sortable = '';
		} else {
			$name = i18n::s('Topics');
			$headers = array(
				array(i18n::s('Topic'), 'yabb_main'),
				array(i18n::s('Poster'), 'yabb_poster'),
				array(i18n::s('Replies'), 'yabb_number'),
				array(i18n::s('Views'), 'yabb_number'),
				array(i18n::s('Last post'), 'yabb_last'));
			$sortable = ' yabb_sortable';
		}

		// the table is named after the family, if any
		$text = '';
		if($family) {
			$id = 'yabb_family_'.(++$count);
			$text .= '<h2 id="'.$id.'"><span>'.$family.'</span></h2>'."\n";
			$naming = 'aria-labelledby="'.$id.'"';
		} else
			$naming = 'aria-label="'.encode_field($name).'"';

		// headers
		$text .= '<table class="yabb yabb_board'.$sortable.'" role="table" '.$naming.'>'."\n"
			.'<thead role="rowgroup"><tr role="row">';
		foreach($headers as $header)
			$text .= '<th scope="col" role="columnheader" class="'.$header[1].'">'.$header[0].'</th>';
		$text .= '</tr></thead>'."\n".'<tbody role="rowgroup">'."\n";

		// one row per item
		foreach($rows as $index => $cells) {
			$text .= '<tr role="row" class="'.(($index % 2) ? 'even' : 'odd').'">';
			foreach($cells as $column => $cell)
				$text .= '<td role="cell" class="'.$headers[$column][1].'"'
					.' data-label="'.encode_field($headers[$column][0]).'"'
					.' data-sort="'.encode_field($cell[1]).'">'.$cell[0].'</td>';
			$text .= '</tr>'."\n";
		}

		return $text.'</tbody></table>'."\n";
	}

	/**
	 * describe one section
	 *
	 * @param array attributes of the section
	 * @return array cells of the row
	 */
	protected function build_board($item) {

		$entity = new $this->listed_type($item);
		$text = $this->build_title($entity, $item);

		// more details
		$more = array();

		// board moderators -- this is some HTML, hence the count of links
		if($moderators = Sections::list_editors_by_name($item, 0, 7, 'comma5'))
			$more[] = sprintf(i18n::ns('Moderator: %s', 'Moderators: %s', substr_count($moderators, '<a ')), $moderators);

		// children boards -- this is some HTML as well
		if($children = Sections::list_by_title_for_anchor('section:'.$item['id'], 0, COMPACT_LIST_SIZE, 'comma'))
			$more[] = sprintf(i18n::ns('Child board: %s', 'Child boards: %s', substr_count($children, '<a ')), $children);

		if(count($more))
			$text .= '<ul'.tag::_class('/compact details').'><li>'.implode('</li><li>', $more).'</li></ul>';

		// count posts here, and in children sections
		$anchors = Sections::get_branch_at_anchor('section:'.$item['id']);
		$count = (int)Articles::count_for_anchor($anchors);

		// get last post
		$last_post = '--';
		$stamp = '';
		$article = Articles::get_newest_for_anchor($anchors, TRUE);
		if(!empty($article['id'])) {
			$last_post = Skin::build_link(Articles::get_permalink($article), Codes::beautify_title($article['title']), 'basic')
				.$this->build_flag($article)
				.$this->build_edition($article);
			$stamp = $article['edit_date'];
		}

		return array(
			array($text, $entity->get_title()),
			array(Skin::build_number($count), $count),
			array($last_post, $stamp));
	}

	/**
	 * describe one article
	 *
	 * @param array attributes of the article
	 * @return array cells of the row
	 */
	protected function build_topic($item) {
		global $context;

		$entity = new $this->listed_type($item);
		$text = $this->build_title($entity, $item);

		// the number of comments is not provided by all queries
		if(isset($item['comments_count']))
			$count = (int)$item['comments_count'];
		else
			$count = (int)Comments::count_for_anchor('article:'.$item['id']);

		// shortcuts to pages of comments
		include_once $context['path_to_root'].'comments/layout_comments_as_updates.php';
		$layout = new Layout_comments_as_updates();
		$pages = (int)ceil($count / $layout->items_per_page());
		if($pages > 1) {
			$links = array();
			for($index = 1; $index <= $pages; $index++)
				$links[] = '<li><a href="'.$context['url_to_root'].'comments/list.php?id=article:'.$item['id'].'&amp;page='.$index.'"'
					.' aria-label="'.encode_field(sprintf(i18n::s('Comments, page %d'), $index)).'">'.$index.'</a></li>';
			$text .= '<ul class="yabb_pages">'.implode('', $links).'</ul>';
		}

		// links to sections and categories
		$anchors = array();

		// the main anchor link
		if(is_object($entity->anchor) && (!isset($this->focus) || ($item['anchor'] != $this->focus)))
			$anchors[] = Skin::build_link($entity->anchor->get_url(), ucfirst($entity->anchor->get_title()), 'basic');

		// list categories by title, if any
		if($members = Members::list_categories_by_title_for_member('article:'.$item['id'], 0, 7, 'raw')) {
			foreach($members as $category_id => $attributes) {

				if(isset($this->focus) && ($this->focus == 'category:'.$category_id))
					continue;

				// the color is beside the label, and not behind it, to preserve contrast
				$label = $attributes['title'];
				if(isset($attributes['background_color']) && $attributes['background_color'])
					$label = '<span class="yabb_color" style="border-color: '.encode_field($attributes['background_color']).'">'.$label.'</span>';

				$anchors[] = Skin::build_link(Categories::get_permalink($attributes), $label, 'basic');
			}
		}

		// list section and categories
		if(count($anchors))
			$text .= '<p class="tags">'.implode(' ', $anchors).'</p>';

		// the creator of this article
		$starter = '';
		if($item['create_name'])
			$starter = Users::get_link($item['create_name'], $item['create_address'], $item['create_id']);

		// the last editor
		$last_post = $this->build_edition($item);

		// signal locked articles
		if(isset($item['locked']) && ($item['locked'] == 'Y') && Articles::is_owned($item, $entity->anchor))
			$last_post .= ' '.LOCKED_FLAG;

		return array(
			array($text, $entity->get_title()),
			array($starter, $item['create_name']),
			array(Skin::build_number($count), $count),
			array(Skin::build_number($item['hits']), (int)$item['hits']),
			array($last_post, $item['edit_date']));
	}

	/**
	 * build the thumbnail, the title and the introduction of an item
	 *
	 * @param object the item
	 * @param array attributes of the item
	 * @return string some HTML
	 */
	protected function build_title($entity, $item) {

		$text = '';
		$url = $entity->get_permalink($item);

		// the thumbnail is clickable, but the title that follows is the only link exposed to assistive technologies
		if(($this->listed_type == 'section') && $item['thumbnail_url'])
			$text .= '<a href="'.$url.'" class="yabb_thumbnail" tabindex="-1" aria-hidden="true">'
				.'<img src="'.$item['thumbnail_url'].'" alt="" loading="lazy" /></a>';

		// signal articles to be published
		if(isset($item['publish_date']) && (($item['publish_date'] <= NULL_DATE) || ($item['publish_date'] > gmdate('Y-m-d H:i:s'))))
			$text .= DRAFT_FLAG;

		// signal restricted and private items
		if($item['active'] == 'N')
			$text .= PRIVATE_FLAG;
		elseif($item['active'] == 'R')
			$text .= RESTRICTED_FLAG;

		// use the title as a link to the page -- members also get the reference of the item
		$title = Codes::beautify_title($entity->get_title());
		$hover = NULL;
		if(Surfer::is_member())
			$hover = strip_tags($title).' ['.$entity.']';
		$text .= '<strong class="yabb_title">'.Skin::build_link($url, $title, 'basic', $hover).'</strong>'.$this->build_flag($item);

		// rating
		if(isset($item['rating_count']) && $item['rating_count'] && !$entity->has_option('without_rating'))
			$text .= ' '.Skin::build_link(Articles::get_url($item['id'], 'like'), Skin::build_rating_img((int)round($item['rating_sum'] / $item['rating_count'])), 'basic nofollow');

		// introduction
		if($introduction = Codes::beautify_introduction($entity->get_introduction()))
			$text .= '<div class="yabb_introduction">'.$introduction.'</div>';

		// insert overlay data, if any
		if(is_object($entity->overlay))
			$text .= $entity->overlay->get_text('list', $item);

		return $text;
	}

	/**
	 * signal items that have expired, or that have changed recently
	 *
	 * @param array attributes of the item
	 * @return string some HTML
	 */
	protected function build_flag($item) {
		global $context;

		if(($item['expiry_date'] > NULL_DATE) && ($item['expiry_date'] <= $context['now']))
			return ' '.EXPIRED_FLAG;
		if($item['create_date'] >= $context['fresh'])
			return ' '.NEW_FLAG;
		if($item['edit_date'] >= $context['fresh'])
			return ' '.UPDATED_FLAG;
		return '';
	}

	/**
	 * describe the last edition of an article
	 *
	 * @param array attributes of the article
	 * @return string some HTML
	 */
	protected function build_edition($item) {

		if(!$item['edit_date'] || ($item['edit_date'] <= NULL_DATE))
			return '';

		// label the action
		if(isset($item['edit_action']) && $item['edit_action'])
			$text = Anchors::get_action_label($item['edit_action']);
		else
			$text = i18n::s('edited');

		// name of last editor, if any
		if($item['edit_name'])
			$text = sprintf(i18n::s('%s by %s'), $text, Users::get_link($item['edit_name'], $item['edit_address'], $item['edit_id']));

		// dates are GMT in the database
		return '<div'.tag::_class('details /yabb_edition').'>'.$text
			.' <time datetime="'.str_replace(' ', 'T', $item['edit_date']).'Z">'.Skin::build_date($item['edit_date']).'</time></div>';
	}
}
