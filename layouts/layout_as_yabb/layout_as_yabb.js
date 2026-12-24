/**
 * yabb layout: sort a table of threads from its headers
 *
 * Buttons are added here, so that nothing useless is displayed without javascript.
 * The current order is given to assistive technologies by the attribute aria-sort.
 *
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */
(function() {

	// compare two rows on one column -- keys are numbers, dates, or some text
	function compare(a, b, column, numeric) {
		var x = a.cells[column].getAttribute('data-sort') || '';
		var y = b.cells[column].getAttribute('data-sort') || '';
		if(numeric)
			return x - y;
		return x.localeCompare(y, document.documentElement.lang || undefined, {sensitivity: 'base', numeric: true});
	}

	// sort rows, then reflect the new order in headers
	function sort(table, header) {
		var column = header.cellIndex;
		var numeric = header.classList.contains('yabb_number');
		var current = header.getAttribute('aria-sort');

		// first click: biggest numbers and newest dates first, but names from A to Z
		var descending = current ? (current === 'ascending') : (numeric || header.classList.contains('yabb_last'));

		var body = table.tBodies[0];
		var rows = Array.prototype.slice.call(body.rows);
		rows.sort(function(a, b) {
			return descending ? compare(b, a, column, numeric) : compare(a, b, column, numeric);
		});
		rows.forEach(function(row, index) {
			row.classList.toggle('odd', index % 2 === 0);
			row.classList.toggle('even', index % 2 === 1);
			body.appendChild(row);
		});

		Array.prototype.forEach.call(header.parentNode.cells, function(cell) {
			cell.removeAttribute('aria-sort');
		});
		header.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
	}

	function prepare() {
		document.querySelectorAll('table.yabb_sortable').forEach(function(table) {

			// nothing to sort, or already prepared
			if((table.tBodies[0].rows.length < 2) || table.querySelector('.yabb_sort'))
				return;

			Array.prototype.forEach.call(table.tHead.rows[0].cells, function(header) {
				var button = document.createElement('button');
				button.type = 'button';
				button.className = 'yabb_sort';
				button.textContent = header.textContent;
				button.addEventListener('click', function() {
					sort(table, header);
				});
				header.textContent = '';
				header.appendChild(button);
			});
		});
	}

	if(document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', prepare);
	else
		prepare();
})();
