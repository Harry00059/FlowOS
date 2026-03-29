/** Login page preloader API (`SSTPreloader`); loaded by `Auth/Login.vue`. */
(function (global) {
    var shown = false;

    function runOnce() {
        if (shown) return;
        shown = true;
        var el = document.getElementById('sst-preloader');
        if (el && el.parentNode) {
            el.parentNode.removeChild(el);
        }
    }

    global.SSTPreloader = {
        run: function (opts) {
            opts = opts || {};
            var text = opts.text || 'Loading';
            var showOnFirstOnly = opts.showOnFirstOnly !== false;

            if (showOnFirstOnly) {
                try {
                    if (sessionStorage.getItem('sst_preloader_seen') === '1') return;
                    sessionStorage.setItem('sst_preloader_seen', '1');
                } catch (e) {}
            }

            if (document.getElementById('sst-preloader')) return;

            var wrap = document.createElement('div');
            wrap.id = 'sst-preloader';
            wrap.setAttribute('aria-hidden', 'true');
            wrap.style.cssText =
                'position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;' +
                'background:var(--bg,#0b0e0f);color:var(--text,#e8eaed);font-family:system-ui,sans-serif;' +
                'font-size:14px;font-weight:600;letter-spacing:.04em;transition:opacity .45s ease;';
            var inner = document.createElement('div');
            inner.style.cssText = 'text-align:center;';
            inner.innerHTML =
                '<div style="width:36px;height:36px;margin:0 auto 14px;border:3px solid rgba(255,255,255,.12);' +
                'border-top-color:var(--accent,#ffee32);border-radius:50%;animation:sst-spin .75s linear infinite"></div>' +
                '<div>' + String(text).replace(/</g, '&lt;') + '</div>';
            wrap.appendChild(inner);
            document.body.appendChild(wrap);

            if (!document.getElementById('sst-preloader-style')) {
                var st = document.createElement('style');
                st.id = 'sst-preloader-style';
                st.textContent = '@keyframes sst-spin{to{transform:rotate(360deg)}}';
                document.head.appendChild(st);
            }

            setTimeout(runOnce, 420);
        },
    };
})(typeof window !== 'undefined' ? window : this);
