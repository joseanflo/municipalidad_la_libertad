document.addEventListener('DOMContentLoaded', () => {
	const header = document.querySelector('.site-header');
	const revealElements = document.querySelectorAll('.reveal-up');

	const updateHeader = () => {
		header?.classList.toggle('is-scrolled', window.scrollY > 24);
	};

	updateHeader();
	window.addEventListener('scroll', updateHeader, { passive: true });

	if ('IntersectionObserver' in window) {
		const revealObserver = new IntersectionObserver((entries, observer) => {
			entries.forEach((entry) => {
				if (entry.isIntersecting) {
					entry.target.classList.add('is-visible');
					observer.unobserve(entry.target);
				}
			});
		}, { threshold: 0.15 });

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
