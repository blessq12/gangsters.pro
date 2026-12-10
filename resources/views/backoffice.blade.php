<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    {{-- font-size ≥16px на input — основной анти-zoom; user-scalable не отключаем --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    {{-- HTML нельзя кешировать: иначе после deploy остаются ссылки на удалённые hashed-чанки. --}}
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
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
        // После deploy старый HTML/граф чанков → reload один раз (Vite preloadError).
        window.addEventListener('vite:preloadError', function (event) {
            event.preventDefault();
            try {
                if (sessionStorage.getItem('bo.vite.chunk.reload') === '1') {
                    return;
                }
                sessionStorage.setItem('bo.vite.chunk.reload', '1');
            } catch (e) {
                /* private / blocked storage */
            }
            window.location.reload();
        });
        // Если module-бандл не дошёл до mount — явный текст вместо тихого белого экрана.
        window.__BO_HTML_TS = Date.now();
        window.addEventListener('DOMContentLoaded', function () {
            window.setTimeout(function () {
                var root = document.getElementById('app');
                if (!root || root.childNodes.length > 0) {
                    return;
                }
                root.innerHTML =
                    '<div style="min-height:100dvh;display:flex;align-items:center;justify-content:center;padding:1.5rem;font-family:system-ui,sans-serif;background:#191919;color:#ececec">' +
                    '<div style="max-width:28rem">' +
                    '<p style="margin:0 0 .75rem;font-size:1.125rem;font-weight:600">Бэкофис не загрузился</p>' +
                    '<p style="margin:0;font-size:.875rem;line-height:1.45;color:#a3a3a3">JS-бандл не смонтировал приложение. Сделай hard refresh или открой инкогнито. Если повторяется — в Network проверь <code style="color:#ececec">/build/backoffice/assets/app-*.js</code> и отсутствие <code style="color:#ececec">public/hot-backoffice</code>.</p>' +
                    '</div></div>';
            }, 4000);
        });
    </script>
    @vite(['apps/backoffice/app.js'], 'build/backoffice')
</head>

<body>
    <div id="app"></div>
</body>

</html>
