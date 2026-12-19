    <script>
        // Mobile sidebar toggle
        (function () {
            var btn = document.getElementById('sidebarToggle');
            var sidebar = document.getElementById('adminSidebar');
            var backdrop = document.getElementById('sidebarBackdrop');
            function close() { sidebar.classList.remove('open'); backdrop.classList.remove('show'); }
            if (btn) btn.addEventListener('click', function () { sidebar.classList.add('open'); backdrop.classList.add('show'); });
            if (backdrop) backdrop.addEventListener('click', close);
            // Auto-hide success alerts after a few seconds
            setTimeout(function () {
                document.querySelectorAll('.alert-success').forEach(function (el) {
                    el.style.transition = 'opacity .5s'; el.style.opacity = '0';
                    setTimeout(function () { el.remove(); }, 600);
                });
            }, 4000);
        })();
    </script>
</body>
</html>
