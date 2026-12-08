<?php

namespace App\Application\Notification\Listener;

use App\Application\Notification\Event\StaffPushDeliveryRequested;
use App\Application\Notification\Mapper\DomainEventToNotificationMapper;
use App\Application\Shared\IntegrationEventPublisher;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Supporting\Notification\Port\RealtimeNotifierPort;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Единственный handler матрицы notification.listen:
 * Domain Event → Mapper → Realtime sync (Phase 1) + Push через integration event → queue `push`.
 *
 * Application не знает про Laravel Queue / WebPush flush.
 */
final class NotifyOnDomainEvent
{
    public function __construct(
        private readonly DomainEventToNotificationMapper $mapper,
        private readonly RealtimeNotifierPort $realtime,
        private readonly IntegrationEventPublisher $integrationEvents,
    ) {}

    public function handle(object $event): void
    {
        $handleStarted = hrtime(true);
        $mapped = 0;
        $realtimeMsTotal = 0.0;
        $pushDispatchMsTotal = 0.0;

        foreach ($this->mapper->map($event) as $notification) {
            if ($notification->branchId < 1) {
                continue;
            }

            $mapped++;

            if ($event instanceof OrderNoteAdded || $notification->audience === 'notes') {
                $kind = $notification->realtimeChannelKind();
                Log::info('ops.broadcast.note', [
                    'event' => $event::class,
                    'type' => $notification->type,
                    'order_id' => $notification->orderId,
                    'branch_id' => $notification->branchId,
                    'actor_employee_id' => $notification->actorEmployeeId,
                    'audience' => $notification->audience,
                    'channels' => $kind !== null
                        ? ['private-branch.'.$notification->branchId.'.'.$kind]
                        : [],
                ]);
            }

            // Phase 1: realtime sync (ShouldBroadcastNow) — BO list latency.
            $realtimeStarted = hrtime(true);
            try {
                $this->realtime->notify($notification);
            } catch (Throwable $e) {
                Log::warning('ops.realtime.notify_failed', [
                    'event' => $event::class,
                    'type' => $notification->type,
                    'branch_id' => $notification->branchId,
                    'audience' => $notification->audience,
                    'error' => $e->getMessage(),
                ]);
            }
            $realtimeMs = $this->elapsedMs($realtimeStarted);
            $realtimeMsTotal += $realtimeMs;

            // Push: только publish на шину; delivery в queued listener (queue=push).
            $pushDispatchMs = 0.0;
            if (! $notification->silent) {
                $pushStarted = hrtime(true);
                $this->integrationEvents->publish(new StaffPushDeliveryRequested($notification));
                $pushDispatchMs = $this->elapsedMs($pushStarted);
                $pushDispatchMsTotal += $pushDispatchMs;
            }

            Log::info('ops.notify.timing', [
                'phase' => 'message',
                'event' => $event::class,
                'type' => $notification->type,
                'audience' => $notification->audience,
                'branch_id' => $notification->branchId,
                'order_id' => $notification->orderId,
                'silent' => $notification->silent,
                'realtime_ms' => round($realtimeMs, 2),
                'push_dispatch_ms' => round($pushDispatchMs, 2),
                'total_ms' => round($realtimeMs + $pushDispatchMs, 2),
            ]);
        }

        if ($mapped > 0) {
            Log::info('ops.notify.timing', [
                'phase' => 'handle',
                'event' => $event::class,
                'messages' => $mapped,
                'realtime_ms' => round($realtimeMsTotal, 2),
                'push_dispatch_ms' => round($pushDispatchMsTotal, 2),
                'total_ms' => round($this->elapsedMs($handleStarted), 2),
            ]);
        }
    }

    private function elapsedMs(int $startedHrtime): float
    {
        return (hrtime(true) - $startedHrtime) / 1_000_000;
    }
}
