<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Infrastructure\Push\Model\EmployeePushSubscriptionModel;
use App\Infrastructure\Staff\Model\EmployeeModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PushSubscriptionController extends Controller
{
    public function vapidPublicKey(): JsonResponse
    {
        $key = (string) config('webpush.vapid.public_key', '');
        if ($key === '') {
            return response()->json(['message' => 'VAPID public key не настроен.'], 503);
        }

        return response()->json(['public_key' => $key]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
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

        $endpoint = (string) $validated['endpoint'];
        $ua = substr((string) $request->userAgent(), 0, 512) ?: null;

        $row = EmployeePushSubscriptionModel::query()->updateOrCreate(
            ['endpoint' => $endpoint],
            [
                'employee_id' => (int) $user->id,
                'p256dh' => (string) $validated['keys']['p256dh'],
                'auth' => (string) $validated['keys']['auth'],
                'content_encoding' => isset($validated['content_encoding'])
                    ? (string) $validated['content_encoding']
                    : 'aesgcm',
                'user_agent' => $ua,
            ],
        );

        return response()->json([
            'id' => $row->id,
            'endpoint' => $row->endpoint,
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof EmployeeModel) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048'],
        ]);

        EmployeePushSubscriptionModel::query()
            ->where('employee_id', (int) $user->id)
            ->where('endpoint', (string) $validated['endpoint'])
            ->delete();

        return response()->json(['ok' => true]);
    }
}
