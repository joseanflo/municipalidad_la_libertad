document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('.identity-carousel').forEach((carousel) => {
		if (carousel.classList.contains('is-enhanced')) return;
		const slides = [...carousel.querySelectorAll('.identity-slides img')];
		const controls = carousel.querySelector('.identity-controls');
		const position = carousel.querySelector('.identity-position');
		const announcement = carousel.querySelector('.identity-announcement');
		const playback = carousel.querySelector('.identity-playback');
		const buttons = [...carousel.querySelectorAll('[data-identity-step]')];
		const visibility = carousel.closest('.identity-visibility');
		if (slides.length !== 3 || !controls || !position || !announcement || !playback ||
			buttons.length !== 2 || !visibility || !('IntersectionObserver' in window)) return;
		const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
		let current = 0, timer = null, animation = null, observer, resizeObserver, pointerPause = null;
		let paused = motion.matches || carousel.contains(document.activeElement);
		let hovered = carousel.matches(':hover'), sufficientlyVisible = false;
		const listeners = [];
		const listen = (target, event, handler) => {
			target.addEventListener(event, handler);
			listeners.push(() => target.removeEventListener(event, handler));
		};
		const cancelTimer = () => {
			if (timer !== null) window.clearTimeout(timer);
			timer = null;
		};
		const canAdvance = () => !paused && !hovered && sufficientlyVisible && !document.hidden;
		const show = (index, manual = false) => {
			animation?.cancel();
			animation = null;
			const next = (index + slides.length) % slides.length;
			const changed = next !== current;
			current = next;
			slides.forEach((slide, i) => { slide.hidden = i !== current; });
			position.textContent = `${current + 1} de ${slides.length}`;
			if (manual) announcement.textContent = `Fotografía ${position.textContent}`;
			if (changed && !motion.matches && slides[current].animate) {
				animation = slides[current].animate([{ opacity: 0.65 }, { opacity: 1 }], {
					duration: 180, easing: 'ease-out'
				});
			}
		};
		const sync = () => {
			cancelTimer();
			playback.textContent = paused ? 'Reanudar' : 'Pausar';
			playback.setAttribute('aria-label', `${playback.textContent} avance automático`);
			if (canAdvance()) {
				timer = window.setTimeout(() => {
					timer = null;
					if (canAdvance()) show(current + 1);
					sync();
				}, 7000);
			}
		};
		// offsetTop follows layout, not the translateY used by the reveal animation.
		const layoutTop = (element) => {
			let top = 0;
			for (let node = element; node; node = node.offsetParent) top += node.offsetTop;
			return top;
		};
		const refreshVisibility = () => {
			sufficientlyVisible = false;
			sync();
			observer.unobserve(visibility);
			observer.observe(visibility);
		};
		try {
			observer = new window.IntersectionObserver(([entry]) => {
				// Observe the untransformed wrapper and derive the carousel's stable box.
				const top = entry.boundingClientRect.top + layoutTop(carousel) - layoutTop(visibility);
				const height = carousel.offsetHeight;
				const root = entry.rootBounds;
				const overlap = root ? Math.max(0, Math.min(top + height, root.bottom) - Math.max(top, root.top)) : 0;
				const visible = entry.isIntersecting && height > 0 && overlap / height >= 0.6;
				if (visible !== sufficientlyVisible) {
					sufficientlyVisible = visible;
					// Fetch the other small WebPs only once this lower section is in view.
					if (visible) slides.forEach(slide => { slide.loading = 'eager'; });
					sync();
				}
			}, { threshold: Array.from({ length: 101 }, (_, i) => i / 100) });
			buttons.forEach((button) => listen(button, 'click', () => {
				paused = true;
				show(current + Number(button.dataset.identityStep), true);
				sync();
			}));
			// Pointer focus pauses before click; preserve the action requested on pointerdown.
			listen(playback, 'pointerdown', () => { pointerPause = !paused; });
			listen(playback, 'pointercancel', () => { pointerPause = null; });
			listen(playback, 'click', (event) => {
				paused = event.detail > 0 && pointerPause !== null ? pointerPause : !paused;
				pointerPause = null;
				sync();
			});
			listen(carousel, 'mouseenter', () => { hovered = true; sync(); });
			listen(carousel, 'mouseleave', () => { hovered = false; sync(); });
			listen(carousel, 'focusin', (event) => {
				if (!carousel.contains(event.relatedTarget)) { paused = true; sync(); }
			});
			listen(document, 'visibilitychange', sync);
			listen(motion, 'change', () => {
				if (motion.matches) { paused = true; animation?.cancel(); animation = null; }
				sync();
			});
			listen(window, 'resize', refreshVisibility);
			show(0);
			carousel.setAttribute('aria-roledescription', 'carrusel');
			carousel.classList.add('is-enhanced');
			controls.hidden = false;
			sync();
			observer.observe(visibility);
			if ('ResizeObserver' in window) {
				resizeObserver = new window.ResizeObserver(refreshVisibility);
				resizeObserver.observe(visibility);
			}
		} catch {
			cancelTimer();
			animation?.cancel();
			observer?.disconnect();
			resizeObserver?.disconnect();
			listeners.forEach(remove => remove());
			slides.forEach((slide) => { slide.hidden = false; });
			controls.hidden = true;
			carousel.classList.remove('is-enhanced');
			carousel.removeAttribute('aria-roledescription');
		}
	});
});
