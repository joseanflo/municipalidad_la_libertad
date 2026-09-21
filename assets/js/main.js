document.addEventListener('DOMContentLoaded', () => {
	const header = document.querySelector('.site-header');
	const revealElements = document.querySelectorAll('.reveal-up');
	const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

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

	document.querySelectorAll('.navbar-nav .nav-link').forEach((link) => {
		link.addEventListener('click', () => {
			const menu = document.querySelector('.navbar-collapse.show');
			if (menu && window.bootstrap) {
				bootstrap.Collapse.getOrCreateInstance(menu).hide();
			}
		});
	});
});
