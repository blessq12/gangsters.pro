<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Notification\Command\SubscribePushUseCase;
use App\Application\Notification\Command\UnsubscribePushUseCase;
use App\Application\Notification\Query\GetVapidPublicKeyUseCase;
use App\Http\Controllers\Controller;
use App\Infrastructure\Staff\Model\EmployeeModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

final class PushSubscriptionController extends Controller
{
    public function __construct(
        private readonly GetVapidPublicKeyUseCase $getVapidPublicKey,
        private readonly SubscribePushUseCase $subscribePush,
        private readonly UnsubscribePushUseCase $unsubscribePush,
    ) {}

    public function vapidPublicKey(): JsonResponse
    {
        try {
            return response()->json([
                'public_key' => $this->getVapidPublicKey->execute(),
            ]);
        } catch (RuntimeException) {
            return response()->json(['message' => 'VAPID public key не настроен.'], 503);
        }
    }

    public function store(Request $request): JsonResponse
    {
        // Bearer → sanctum (не default web): иначе при auth_required=false подписка всегда 401.
        $user = $request->user('sanctum');
        if (! $user instanceof EmployeeModel) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048'],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'string', 'max:32'],
        ]);

        $ua = substr((string) $request->userAgent(), 0, 512) ?: null;

        try {
            $row = $this->subscribePush->execute(
                employeeId: (int) $user->id,
                endpoint: (string) $validated['endpoint'],
                p256dh: (string) $validated['keys']['p256dh'],
                auth: (string) $validated['keys']['auth'],
                contentEncoding: isset($validated['content_encoding'])
                    ? (string) $validated['content_encoding']
                    : 'aesgcm',
                userAgent: $ua,
            );
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }

        return response()->json([
            'id' => $row['id'],
            'endpoint' => $row['endpoint'],
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        if (! $user instanceof EmployeeModel) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048'],
        ]);

        $this->unsubscribePush->execute(
            (int) $user->id,
            (string) $validated['endpoint'],
        );

        return response()->json(['ok' => true]);
    }
}
