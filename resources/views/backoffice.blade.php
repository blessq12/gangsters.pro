<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    {{-- font-size ≥16px на input — основной анти-zoom; user-scalable не отключаем --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Бэкофис | Gangster's Sushi</title>
    @php
        $backofficeBoot = [
            'authRequired' => (bool) config('backoffice.auth_required'),
            'reverb' => [
                'key' => (string) config('broadcasting.connections.reverb.key'),
                'host' => (string) (config('broadcasting.connections.reverb.options.host') ?: 'localhost'),
                'port' => (int) (config('broadcasting.connections.reverb.options.port') ?: 8082),
                'scheme' => (string) (config('broadcasting.connections.reverb.options.scheme') ?: 'http'),
            ],
        ];
    @endphp
    <script>
        window.__BACKOFFICE__ = @json($backofficeBoot);
    </script>
    @vite(['apps/backoffice/app.js'], 'build/backoffice')
</head>

<body>
    <div id="app"></div>
</body>

</html>
