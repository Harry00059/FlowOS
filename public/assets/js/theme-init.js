(function () {
    try {
        var stored = localStorage.getItem('sst-theme');
        if (stored === 'light' || stored === 'dark') {
            document.documentElement.setAttribute('data-theme', stored);
            return;
        }
    } catch (e) {}
    try {
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) {
            document.documentElement.setAttribute('data-theme', 'light');
        } else {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    } catch (e2) {
        document.documentElement.setAttribute('data-theme', 'dark');
    }
})();
