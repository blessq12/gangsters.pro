<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    {{-- Shell defaults; SPA перезапишет через usePageHead + apps/public/config/site.js --}}
    <title>Доставка суши и роллов в Томске | Gangster's Sushi</title>
    @include('inc.head-meta')
    @include('inc.verification')
    @include('inc.favicon')
    {{-- Метрика в head: _ym_status-check / отладка требуют ранней загрузки tag.js --}}
    @include('inc.yandex-metrika')
    <script>
        window.__PUBLIC__ = {
            reverb: {
                key: @json((string) config('broadcasting.connections.reverb.key')),
                host: @json((string) (config('broadcasting.connections.reverb.options.host') ?: 'localhost')),
                port: {{ (int) (config('broadcasting.connections.reverb.options.port') ?: 8082) }},
                scheme: @json((string) (config('broadcasting.connections.reverb.options.scheme') ?: 'http')),
            },
        };
    </script>
    @vite(['apps/public/app.js'], 'build/public')
</head>

<body>
    <div id="app"></div>
</body>

</html>
