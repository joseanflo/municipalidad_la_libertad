document.addEventListener('DOMContentLoaded', () => {
	const header = document.querySelector('.site-header');
	const revealElements = document.querySelectorAll('.reveal-up');
	const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
	const reducedMotion = motionPreference.matches;
	const navigationAvailable = !!(window.bootstrap?.Collapse && window.bootstrap?.Dropdown);

	const updateHeader = () => {
		header?.classList.toggle('is-scrolled', window.scrollY > 24);
	};

	updateHeader();
	window.addEventListener('scroll', updateHeader, { passive: true });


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
				link: dropdown.querySelector('.nav-link'),
				returningFocus: false,
				instance: bootstrap.Dropdown.getOrCreateInstance(toggle),
				closeTimer: null,
				pointerOverlay: false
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

	const wideNavigation = window.matchMedia('(min-width: 992px)');
	const hoverPointer = window.matchMedia('(any-hover: hover) and (any-pointer: fine)');
	const navigationPanel = document.querySelector('#menu-principal');
	const closeAllDropdowns = () => closeOthers(null);
	const clearPointerOverlay = (state) => {
		cancelClose(state);
		state.pointerOverlay = false;
		state.dropdown.classList.remove('narrow-pointer-menu');
		state.dropdown.style.removeProperty('--pointer-menu-top');
		state.dropdown.style.removeProperty('--pointer-menu-max-height');
	};
	const placePointerOverlay = (state) => {
		if (!state.pointerOverlay || wideNavigation.matches) return;
		const menu = state.dropdown.querySelector('.dropdown-menu');
		if (!menu.classList.contains('show')) return;
		// Read first; only the flyout offset is written. Never change page/panel scroll.
		const row = state.dropdown.getBoundingClientRect();
		const height = menu.scrollHeight + menu.offsetHeight - menu.clientHeight;
		const viewportHeight = document.documentElement.clientHeight;
		if (row.bottom <= 0 || row.top >= viewportHeight) {
			state.instance.hide();
			return;
		}
		const above = Math.max(0, row.top - 8);
		const below = Math.max(0, viewportHeight - row.bottom - 8);
		const useBelow = below >= height || below >= above;
		const available = useBelow ? below : above;
		const top = useBelow ? row.bottom : row.top - Math.min(height, available);
		state.dropdown.style.setProperty('--pointer-menu-max-height', `${available}px`);
		state.dropdown.style.setProperty('--pointer-menu-top', `${top - row.top}px`);
	};
	const openFromPointer = (state) => {
		closeOthers(state);
		if (!wideNavigation.matches) {
			state.pointerOverlay = true;
			state.dropdown.classList.add('narrow-pointer-menu');
		}
		state.instance.show();
		placePointerOverlay(state);
	};
	const resetNavigationContext = () => {
		const focused = document.activeElement;
		const state = dropdownStates.find(({ dropdown }) => dropdown.contains(focused));
		const returnFocus = state && (focused !== state.link && focused !== state.toggle
			|| wideNavigation.matches && focused === state.toggle);
		closeAllDropdowns();
		dropdownStates.forEach(clearPointerOverlay);
		if (returnFocus) {
			state.returningFocus = true;
			try { (wideNavigation.matches ? state.link : state.toggle).focus(); }
			finally { state.returningFocus = false; }
		}
	};
	wideNavigation.addEventListener?.('change', resetNavigationContext);
	hoverPointer.addEventListener?.('change', resetNavigationContext);

	// Bind once; each event reads the current layout and actual pointer capability.
	dropdownStates.forEach((state) => {
		state.dropdown.addEventListener('pointerenter', (event) => {
			if (event.pointerType === 'mouse' && hoverPointer.matches) openFromPointer(state);
		});
		state.dropdown.addEventListener('pointerleave', (event) => {
			if (event.pointerType === 'mouse' && hoverPointer.matches) scheduleClose(state);
		});
		state.dropdown.addEventListener('focusin', (event) => {
			cancelClose(state);
			if (wideNavigation.matches && !state.returningFocus && event.target !== state.toggle) openDropdown(state);
		});
		state.dropdown.addEventListener('focusout', (event) => {
			if (wideNavigation.matches && !state.dropdown.contains(event.relatedTarget)) scheduleClose(state);
		});
		state.dropdown.addEventListener('hidden.bs.dropdown', () => clearPointerOverlay(state));
		state.toggle.addEventListener('click', (event) => {
			closeOthers(state);
			if (!wideNavigation.matches && event.pointerType === 'mouse' && hoverPointer.matches
				&& state.toggle.getAttribute('aria-expanded') === 'true') {
				state.pointerOverlay = true;
				state.dropdown.classList.add('narrow-pointer-menu');
				placePointerOverlay(state);
			} else {
				clearPointerOverlay(state);
			}
		});
		state.dropdown.addEventListener('keydown', (event) => {
			if (wideNavigation.matches && event.target === state.link && (event.key === ' ' || event.key === 'ArrowDown')) {
				event.preventDefault();
				openDropdown(state);
				state.dropdown.querySelector('.dropdown-item')?.focus();
			}
		});
	});
	// A keyboard or touch interaction retains the normal inline narrow presentation.
	navigationPanel?.addEventListener('keydown', () => {
		if (!wideNavigation.matches) dropdownStates.forEach(clearPointerOverlay);
	}, true);
	const repositionPointerOverlay = () => dropdownStates.forEach(placePointerOverlay);
	window.addEventListener('resize', repositionPointerOverlay, { passive: true });
	window.addEventListener('scroll', (event) => {
		if (dropdownStates.some(({ dropdown }) => dropdown.querySelector('.dropdown-menu').contains(event.target))) return;
		repositionPointerOverlay();
	}, { passive: true, capture: true });
	navigationPanel?.addEventListener('hidden.bs.collapse', closeAllDropdowns);
	// Bootstrap delegates Escape in document capture; restore focus before that handler.
	window.addEventListener('keydown', (event) => {
		if (event.key !== 'Escape') return;
		const state = dropdownStates.find(({ dropdown }) => dropdown.contains(event.target));
		if (!state) return;
		event.preventDefault();
		event.stopPropagation();
		cancelClose(state);
		state.instance.hide();
		state.returningFocus = true;
		try { (wideNavigation.matches ? state.link : state.toggle).focus(); }
		finally { state.returningFocus = false; }
	}, true);
	// Prepare reveals only after navigation has reached its final layout.
	if (reducedMotion) {
		revealElements.forEach((element) => element.classList.add('is-visible'));
	} else if ('IntersectionObserver' in window) {
		// Observe inert layout references, never the translated content itself.
		const anchors = document.createElement('div');
		anchors.className = 'reveal-observers';
		anchors.setAttribute('aria-hidden', 'true');
		const records = new Map();
		let entryObserver, exitObserver, layoutObserver, frame = null, stopped = false;
		const stopReveals = () => {
			stopped = true;
			entryObserver?.disconnect();
			exitObserver?.disconnect();
			layoutObserver?.disconnect();
			if (frame !== null) window.cancelAnimationFrame(frame);
			window.removeEventListener('resize', scheduleLayout);
			window.removeEventListener('pageshow', scheduleLayout);
			document.removeEventListener('load', onImageLoad, true);
			document.removeEventListener('focusin', onRevealFocus);
			document.fonts?.removeEventListener('loadingdone', scheduleLayout);
			motionPreference.removeEventListener?.('change', stopReveals);
			records.forEach(({ element }) => element.classList.remove('reveal-ready', 'is-visible'));
			anchors.remove();
		};
		const safely = (callback) => (...args) => {
			if (stopped) return;
			try { callback(...args); } catch { stopReveals(); }
		};
		const outside = (rect) => rect.bottom <= 0 || rect.top >= document.documentElement.clientHeight;
		const layoutBox = (element) => {
			let top = 0, left = 0;
			for (let node = element; node; node = node.offsetParent) {
				top += node.offsetTop; left += node.offsetLeft;
				if (node !== element) { top += node.clientTop; left += node.clientLeft; }
			}
			return { top, left, width: element.offsetWidth, height: element.offsetHeight };
		};
		const refreshLayout = safely(() => {
			frame = null;
			// Batch layout reads before any style writes. No geometry scan on scroll.
			const boxes = Array.from(records, ([anchor, record]) => ({ anchor, record, box: layoutBox(record.element) }));
			boxes.forEach(({ anchor, record, box }) => {
				record.box = box;
				anchor.style.cssText = `top:${box.top}px;left:${box.left}px;width:${box.width}px;height:${box.height}px`;
			});
		});
		function scheduleLayout() {
			if (!stopped && frame === null) frame = window.requestAnimationFrame(refreshLayout);
		}
		function onImageLoad(event) { if (event.target.tagName === 'IMG') scheduleLayout(); }
		function onRevealFocus(event) {
			if (stopped) return;
			records.forEach((record) => {
				if (record.element.contains(event.target)) {
					record.element.classList.remove('reveal-ready', 'is-visible');
					record.presented = true;
				}
			});
		}
		try {
			revealElements.forEach((element) => {
				const anchor = document.createElement('span');
				anchor.className = 'reveal-anchor';
				anchors.append(anchor);
				records.set(anchor, { element, presented: false });
			});
			document.body.append(anchors);
			refreshLayout();
			if (stopped) throw new Error('Reveal layout unavailable');
			entryObserver = new IntersectionObserver(safely((entries) => {
				const entering = entries.filter((entry) => entry.isIntersecting && !outside(entry.target.getBoundingClientRect()));
				entering.forEach(({ target }) => {
					const record = records.get(target);
					if (!record.presented) {
						record.element.classList.add('is-visible');
						record.presented = true;
					}
				});
			}), { threshold: 0.15, rootMargin: '0px 0px -8% 0px' });
			exitObserver = new IntersectionObserver(safely((entries) => {
				const leaving = entries.filter((entry) => !entry.isIntersecting && outside(entry.target.getBoundingClientRect()));
				leaving.forEach(({ target }) => {
					const record = records.get(target);
					if (record.presented) {
						record.element.classList.remove('is-visible');
						record.element.classList.add('reveal-ready');
						record.presented = false;
					}
				});
			}));
			if ('ResizeObserver' in window) {
				layoutObserver = new ResizeObserver(scheduleLayout);
				layoutObserver.observe(document.body);
				revealElements.forEach((element) => layoutObserver.observe(element));
			}
			window.addEventListener('resize', scheduleLayout);
			window.addEventListener('pageshow', scheduleLayout);
			document.addEventListener('load', onImageLoad, true);
			document.addEventListener('focusin', onRevealFocus);
			document.fonts?.addEventListener('loadingdone', scheduleLayout);
			motionPreference.addEventListener?.('change', stopReveals);
			const initial = Array.from(records, ([anchor, record]) => ({ anchor, record, outside: outside({ top: record.box.top - window.scrollY, bottom: record.box.top + record.box.height - window.scrollY }) }));
			// Install both observers before hiding anything. Already presented content
			// stays visible; only off-screen content is prepared for its next entrance.
			initial.forEach(({ anchor }) => { entryObserver.observe(anchor); exitObserver.observe(anchor); });
			initial.forEach(({ record, outside: offscreen }) => {
				record.presented = !offscreen;
				if (offscreen && !record.element.contains(document.activeElement)) record.element.classList.add('reveal-ready');
			});
		} catch { stopReveals(); }
	} else {
		revealElements.forEach((element) => element.classList.add('is-visible'));
	}

});
