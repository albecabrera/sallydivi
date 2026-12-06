(function () {
	'use strict';

	function initializeMenu() {
		var toggle = document.querySelector('.site-menu-toggle');
		var navigation = document.getElementById('site-navigation');

		if (!toggle || !navigation) {
			return;
		}

		function closeMenu(restoreFocus) {
			toggle.setAttribute('aria-expanded', 'false');
			navigation.classList.remove('is-open');

			if (restoreFocus) {
				toggle.focus();
			}
		}

		toggle.addEventListener('click', function () {
			var expanded = toggle.getAttribute('aria-expanded') === 'true';
			if (expanded) {
				closeMenu(false);
				return;
			}

			toggle.setAttribute('aria-expanded', 'true');
			navigation.classList.add('is-open');
		});

		navigation.addEventListener('click', function (event) {
			if (event.target.closest('a') && window.matchMedia('(max-width: 900px)').matches) {
				closeMenu(false);
			}
		});

		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
				closeMenu(true);
			}
		});
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', initializeMenu);
	} else {
		initializeMenu();
	}
}());
