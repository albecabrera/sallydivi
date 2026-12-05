(function () {
	'use strict';

	document.documentElement.classList.add('js');

	function initializeMenu() {
		var toggle = document.querySelector('.site-menu-toggle');
		var navigation = document.getElementById('site-navigation');

		if (!toggle || !navigation) {
			return;
		}

		toggle.addEventListener('click', function () {
			var expanded = toggle.getAttribute('aria-expanded') === 'true';
			toggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
			navigation.classList.toggle('is-open', !expanded);
		});
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', initializeMenu);
	} else {
		initializeMenu();
	}
}());
