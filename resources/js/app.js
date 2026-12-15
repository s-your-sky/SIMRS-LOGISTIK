document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('app-sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const openBtn = document.getElementById('sidebar-open-btn');

    if (!sidebar || !backdrop) {
        return;
    }

    const desktopMediaQuery = window.matchMedia('(min-width: 1024px)');

    const openMobileSidebar = () => {
        sidebar.classList.remove('-translate-x-full');
        sidebar.classList.add('translate-x-0');
        backdrop.classList.remove('hidden');
        openBtn?.setAttribute('aria-expanded', 'true');
        document.body.classList.add('overflow-hidden');
    };

    const closeMobileSidebar = () => {
        sidebar.classList.add('-translate-x-full');
        sidebar.classList.remove('translate-x-0');
        backdrop.classList.add('hidden');
        openBtn?.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('overflow-hidden');
    };

    window.toggleSidebar = () => {
        if (desktopMediaQuery.matches) {
            const collapsed = sidebar.classList.toggle('is-collapsed');
            localStorage.setItem('simrs_sidebar_collapsed', collapsed ? '1' : '0');
            openBtn?.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            return;
        }

        const isOpen = sidebar.classList.contains('translate-x-0');
        if (isOpen) {
            closeMobileSidebar();
        } else {
            openMobileSidebar();
        }
    };

    backdrop.addEventListener('click', closeMobileSidebar);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !desktopMediaQuery.matches && sidebar.classList.contains('translate-x-0')) {
            closeMobileSidebar();
        }
    });

    desktopMediaQuery.addEventListener('change', (event) => {
        closeMobileSidebar();
        if (event.matches && localStorage.getItem('simrs_sidebar_collapsed') === '1') {
            sidebar.classList.add('is-collapsed');
        } else if (!event.matches) {
            sidebar.classList.remove('is-collapsed');
        }
    });
});
