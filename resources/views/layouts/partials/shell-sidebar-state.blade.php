{{-- Persisted sidebar mode (expanded | rail); runs before shell markup paints. --}}
<script>
(function () {
    try {
        const valid = ['rail', 'expanded'];
        const saved = localStorage.getItem('ui.sidebar');
        if (valid.includes(saved)) {
            document.body.setAttribute('data-sidebar', saved);
        }
    } catch (e) {}
})();
(function () {
    let mode = 'default';
    try {
        const validDensity = ['default', 'compact'];
        const savedDensity = localStorage.getItem('ui.density');
        if (validDensity.includes(savedDensity)) {
            mode = savedDensity;
        }
    } catch (e) {}
    document.body.setAttribute('data-density', mode);
})();
</script>
