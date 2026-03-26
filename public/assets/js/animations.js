(function () {
    function clamp(n, min, max) {
        return Math.min(max, Math.max(min, n));
    }

    function bindMagnetic(root) {
        var nodes = (root || document).querySelectorAll('.sst-magnetic');
        for (var i = 0; i < nodes.length; i++) {
            (function (el) {
                function onMove(e) {
                    var rect = el.getBoundingClientRect();
                    var cx = rect.left + rect.width / 2;
                    var cy = rect.top + rect.height / 2;
                    var dx = (e.clientX - cx) / (rect.width / 2);
                    var dy = (e.clientY - cy) / (rect.height / 2);
                    dx = clamp(dx, -1, 1);
                    dy = clamp(dy, -1, 1);
                    el.style.transform = 'translate(' + dx * 5 + 'px,' + dy * 5 + 'px)';
                }
                function onLeave() {
                    el.style.transform = '';
                }
                el.addEventListener('mousemove', onMove);
                el.addEventListener('mouseleave', onLeave);
            })(nodes[i]);
        }
    }

    function bindDirHover(root) {
        var el = (root || document).querySelector('.sst-dir-hover');
        if (!el) return;
        function onMove(e) {
            var rect = el.getBoundingClientRect();
            var px = (e.clientX - rect.left) / rect.width - 0.5;
            var py = (e.clientY - rect.top) / rect.height - 0.5;
            px = clamp(px, -0.5, 0.5);
            py = clamp(py, -0.5, 0.5);
            el.style.transform =
                'perspective(900px) rotateY(' + px * 4 + 'deg) rotateX(' + -py * 4 + 'deg)';
        }
        function onLeave() {
            el.style.transform = '';
        }
        el.addEventListener('mousemove', onMove);
        el.addEventListener('mouseleave', onLeave);
    }

    bindMagnetic(document);
    bindDirHover(document);
})();
