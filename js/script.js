
document.addEventListener('DOMContentLoaded', () => {

    const header = document.getElementById('siteHeader');
    const progress = document.getElementById('scrollProgress');
    const menuToggle = document.getElementById('menuToggle');
    const mainNav = document.getElementById('mainNav');

    // Navbar e progresso do scroll
    function updateScroll() {
        const scrollTop = window.scrollY;
        const pageHeight =
            document.documentElement.scrollHeight - window.innerHeight;

        if (header) {
            header.classList.toggle('scrolled', scrollTop > 40);
        }

        if (progress) {
            const percentage = pageHeight > 0
                ? (scrollTop / pageHeight) * 100
                : 0;

            progress.style.width = percentage + '%';
        }
    }

    window.addEventListener('scroll', updateScroll, { passive: true });
    updateScroll();

    // Menu mobile
    if (menuToggle && mainNav) {
        menuToggle.addEventListener('click', () => {
            const isOpen = mainNav.classList.toggle('open');

            menuToggle.setAttribute('aria-expanded', isOpen);
            menuToggle.setAttribute(
                'aria-label',
                isOpen ? 'Fechar menu' : 'Abrir menu'
            );
        });

        mainNav.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => {
                mainNav.classList.remove('open');
                menuToggle.setAttribute('aria-expanded', 'false');
            });
        });
    }

    // Animações quando os elementos entram no ecrã
    const revealElements = document.querySelectorAll('.reveal');

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries, obs) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('visible');
                    obs.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.12,
            rootMargin: '0px 0px -40px 0px'
        });

        revealElements.forEach(element => observer.observe(element));
    } else {
        revealElements.forEach(element => {
            element.classList.add('visible');
        });
    }

    // Entrada suave após refresh ou carregamento
    document.body.classList.add('page-loaded');

});
