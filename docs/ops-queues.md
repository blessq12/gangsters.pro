# Ops: database queues (Phase 1)

## Канон очередей

`App\Shared\Queue\QueueName`: `push`, `realtime`, `mail`, `sms`, `default`.

Phase 1: staff/client **WebPush** → очередь `push` (after_commit).  
Realtime (Reverb) — **sync** `ShouldBroadcastNow` в HTTP.  
Write-listeners (`domain_events`) — **sync**.  
`mail` / `sms` / `realtime` — зарезервированы.

## Worker

```bash
php artisan migrate
php artisan queue:work database --queue=push,realtime,mail,sms,default
```

`.env`: `QUEUE_CONNECTION=database` (см. `.env.example`).

## Поток

Domain Event (sync) → `notification.listen` / client status → integration event → queued listener → port (WebPush).
