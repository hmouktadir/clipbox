<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>ClipBox</title>
    <script>
        // Applique le thème avant le premier rendu pour éviter un flash.
        (function () {
            var stored = localStorage.getItem('clipbox-theme');
            var dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', dark);
        })();
    </script>
    @viteReactRefresh
    @vite('resources/js/main.tsx')
</head>
<body>
    <div id="root"></div>
    <noscript>ClipBox a besoin de JavaScript.</noscript>
</body>
</html>
