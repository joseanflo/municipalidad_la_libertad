document.addEventListener('DOMContentLoaded', () => {
	const header = document.querySelector('.site-header');
	const revealElements = document.querySelectorAll('.reveal-up');
	const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	const navigationAvailable = !!(window.bootstrap?.Collapse && window.bootstrap?.Dropdown);

	const updateHeader = () => {
		header?.classList.toggle('is-scrolled', window.scrollY > 24);
	};

	updateHeader();
	window.addEventListener('scroll', updateHeader, { passive: true });

	if (reducedMotion) {
		revealElements.forEach((element) => element.classList.add('is-visible'));
	} else if ('IntersectionObserver' in window) {
		const revealObserver = new IntersectionObserver((entries) => {
			entries.forEach((entry) => {
				if (entry.isIntersecting) {
					entry.target.classList.add('is-visible');
				} else {
					entry.target.classList.remove('is-visible');
				}
			});
		}, { threshold: 0.15, rootMargin: '0px 0px -8% 0px' });

		revealElements.forEach((element) => revealObserver.observe(element));
	} else {
		revealElements.forEach((element) => element.classList.add('is-visible'));
	}

	document.querySelectorAll('.navbar-nav a').forEach((link) => {
		link.addEventListener('click', () => {
			const menu = document.querySelector('.navbar-collapse.show');
			if (menu && navigationAvailable) {
				bootstrap.Collapse.getOrCreateInstance(menu).hide();
			}
		});
	});

	const dropdownCloseDelay = 100;
	const dropdownStates = [...document.querySelectorAll('.nav-item.dropdown')]
		.map((dropdown) => {
			const toggle = dropdown.querySelector('.nav-dropdown-toggle');
			if (!toggle || !navigationAvailable) return null;

			return {
				dropdown,
				toggle,
				instance: bootstrap.Dropdown.getOrCreateInstance(toggle),
				closeTimer: null
			};
		})
		.filter(Boolean);

	if (navigationAvailable) {
		bootstrap.Collapse.getOrCreateInstance(document.querySelector('#menu-principal'), { toggle: false });
		document.documentElement.classList.add('navigation-enhanced');
	}

	const cancelClose = (state) => {
		window.clearTimeout(state.closeTimer);
		state.closeTimer = null;
	};

	const closeOthers = (currentState) => {
		dropdownStates.forEach((state) => {
			cancelClose(state);
			if (state !== currentState) state.instance.hide();
		});
	};

	const openDropdown = (state) => {
		closeOthers(state);
		cancelClose(state);
		state.instance.show();
	};

	const scheduleClose = (state) => {
		cancelClose(state);
		state.closeTimer = window.setTimeout(() => state.instance.hide(), dropdownCloseDelay);
	};

	if (window.matchMedia('(min-width: 992px)').matches) {
		dropdownStates.forEach((state) => {
			state.dropdown.addEventListener('mouseenter', () => openDropdown(state));
			state.dropdown.addEventListener('mouseleave', () => scheduleClose(state));
			state.dropdown.addEventListener('focusin', () => openDropdown(state));
			state.dropdown.addEventListener('focusout', (event) => {
				if (!state.dropdown.contains(event.relatedTarget)) scheduleClose(state);
			});
			state.toggle.addEventListener('keydown', (event) => {
				if (event.key === 'Escape') {
					cancelClose(state);
					state.instance.hide();
					state.toggle.focus();
				}
			});
		});
	} else {
		dropdownStates.forEach((state) => {
			state.toggle.addEventListener('click', () => closeOthers(state));
		});
	}
});
