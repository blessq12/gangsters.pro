# Gangsters - Система заказа еды

Веб-приложение для заказа еды с интерактивной системой мотивации клиентов.

## Описание

Система управления заказами еды с современным интерфейсом, включающая:

- **Каталог товаров** с категориями и фильтрацией
- **Корзину покупок** с интерактивным прогресс-баром
- **Систему подарков** - мотивация клиентов при достижении определенных сумм заказа
- **Оформление заказов** с доставкой и самовывозом
- **Административную панель** для управления товарами и заказами
- **Интеграции** с Telegram и другими сервисами

## Технологии

- **Backend**: Laravel 12, PHP 8+
- **Frontend**: Vue.js 3, Vite, Tailwind CSS, GSAP
- **База данных**: MySQL
- **Дополнительно**: Pinia, Laravel Sanctum (API), Material Design Icons

## Архитектура (кратко)

- Бэкенд: вертикали **Domain / Application / Infrastructure** (`App\Domain\*`, `App\Application\*`, `App\Infrastructure\*`), HTTP + `FormRequest`.
- **Корзина, избранное, черновик чекаута** — сервер (`/api/shopping`, cookie-сессия, см. `docs/shopping-session-csrf.md`); заказ может собираться из серверной корзины.
- **Очереди (database):** WebPush staff/client → `push` (after_commit); realtime sync. См. [docs/ops-queues.md](docs/ops-queues.md). Worker: `php artisan queue:work database --queue=push,realtime,mail,sms,default`.
- Детальные правила для ИИ и разработки: [`.cursor/rules/project-core.mdc`](.cursor/rules/project-core.mdc).

## Особенности

- Адаптивный дизайн для всех устройств
- Интерактивные анимации и переходы
- Система уведомлений в реальном времени
- Многоязычная поддержка
- Интеграция с платежными системами
