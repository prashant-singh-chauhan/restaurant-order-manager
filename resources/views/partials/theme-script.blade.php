{{-- Applies the stored theme before first paint to avoid a flash of the default theme.
     Must stay inline in <head>; a deferred/bundled script runs too late. --}}
<script>
    (() => {
        try {
            const stored = localStorage.getItem('theme');

            if (stored) {
                document.documentElement.setAttribute('data-theme', stored);
            }
        } catch (e) {
            // localStorage unavailable (private mode) — fall back to the default theme.
        }
    })();
</script>
