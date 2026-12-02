<!DOCTYPE html>
{{--
    Visitas sin señal. El service worker guarda esta página para abrirla sin internet,
    así que no debe traer datos de clientes: las visitas se leen del celular (resources/js/sin-senal).
--}}
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Visitas sin señal - {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#17222e">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <script>
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/sin-senal.js'])
</head>
<body class="min-h-screen bg-zinc-100 text-zinc-900 antialiased">
    <div id="sin-senal" data-test="sin-senal">
        <p class="p-6 text-center text-sm text-zinc-600">Cargando visitas guardadas…</p>
    </div>
    <noscript>
        <p class="p-6 text-center text-sm">Activa JavaScript para usar las visitas sin señal.</p>
    </noscript>
</body>
</html>
