/**
 * Base skin -- main menu on small screens
 *
 * Without javascript the menu is always displayed.
 * With it, a button shows or hides the menu on small screens; on large
 * screens the button is hidden by the style sheet and the menu always shown.
 *
 * @see skins/base/skin.php, Skin::base_menu()
 *
 * $author Christian Loubechine
 * $reference
 * $license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */
(function () {
	'use strict';

	var button = document.querySelector('.base-menu-toggle');
	var menu = document.getElementById('site_menu');
	if (!button || !menu) {
		return;
	}

	function toggle(open) {
		button.setAttribute('aria-expanded', open ? 'true' : 'false');
	}

	// closed at start, the style sheet hides the list on small screens only
	toggle(false);
	button.hidden = false;

	button.addEventListener('click', function () {
		toggle(button.getAttribute('aria-expanded') !== 'true');
	});

	// Escape closes the menu and gives the focus back to the button
	menu.addEventListener('keydown', function (event) {
		if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true' && button.offsetParent !== null) {
			toggle(false);
			button.focus();
		}
	});
})();
