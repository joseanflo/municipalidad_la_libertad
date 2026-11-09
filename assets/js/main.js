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
		// Bootstrap delegates Escape in document capture: handle our desktop link first.
		window.addEventListener('keydown', (event) => {
			if (event.key !== 'Escape') return;
			const state = dropdownStates.find(({ dropdown }) => dropdown.contains(event.target));
			if (!state) return;
			event.preventDefault();
			event.stopPropagation();
			cancelClose(state);
			state.instance.hide();
			state.returningFocus = true;
			try { state.link.focus(); } finally { state.returningFocus = false; }
		}, true);
		dropdownStates.forEach((state) => {
			state.dropdown.addEventListener('mouseenter', () => openDropdown(state));
			state.dropdown.addEventListener('mouseleave', () => scheduleClose(state));
			state.dropdown.addEventListener('focusin', (event) => {
				// Bootstrap returns focus here after Escape; do not reopen the menu.
				cancelClose(state);
				if (!state.returningFocus && event.target !== state.toggle) openDropdown(state);
			});
			state.dropdown.addEventListener('focusout', (event) => {
				if (!state.dropdown.contains(event.relatedTarget)) scheduleClose(state);
			});
			state.dropdown.addEventListener('keydown', (event) => {
				if (event.target === state.link && (event.key === ' ' || event.key === 'ArrowDown')) {
					event.preventDefault();
					openDropdown(state);
					state.dropdown.querySelector('.dropdown-item')?.focus();
				}
			});
		});
	} else {
		dropdownStates.forEach((state) => {
			state.toggle.addEventListener('click', () => closeOthers(state));
		});
	}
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
