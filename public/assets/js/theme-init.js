/**
 * SST Ventures OS — Theme init (run before theme.css to avoid flash)
 * Injects favicon so /favicon.ico is not the only icon request (reduces 404 on subfolder deploys).
 */
(function () {
    try {
        var t = localStorage.getItem('sst-theme');
        document.documentElement.setAttribute('data-theme', t === 'dark' || t === 'light' ? t : 'light');
    } catch (e) {
        document.documentElement.setAttribute('data-theme', 'light');
    }

    if (document.querySelector('link[data-sst-favicon]')) return;
    var href = '';
    var cur = document.currentScript;
    if (cur && cur.src) {
        var base = cur.src.replace(/\/[^/]+$/, '');
        href = base.replace(/\/js$/, '/img') + '/favicon.svg';
    } else {
        var scripts = document.getElementsByTagName('script');
        for (var i = scripts.length - 1; i >= 0; i--) {
            var src = scripts[i].src || '';
            if (src.indexOf('theme-init.js') >= 0) {
                var b = src.replace(/\/[^/]+$/, '');
                href = b.replace(/\/js$/, '/img') + '/favicon.svg';
                break;
            }
        }
    }
    if (!href) return;
    var link = document.createElement('link');
    link.rel = 'icon';
    link.type = 'image/svg+xml';
    link.href = href;
    link.setAttribute('data-sst-favicon', '1');
    document.head.appendChild(link);
})();
