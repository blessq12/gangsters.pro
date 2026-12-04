<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Staff\Command\ChangeMyPasswordUseCase;
use App\Application\Staff\Command\LoginEmployeeUseCase;
use App\Application\Staff\Command\LoginPinUseCase;
use App\Application\Staff\Command\LogoutEmployeeUseCase;
use App\Application\Staff\Command\RequestEmployeePasswordResetUseCase;
use App\Application\Staff\Command\SetEmployeePinUseCase;
use App\Application\Staff\Command\UpdateMyProfileUseCase;
use App\Application\Staff\DTO\ChangeMyPasswordDto;
use App\Application\Staff\DTO\LoginEmployeeDto;
use App\Application\Staff\DTO\LoginPinDto;
use App\Application\Staff\DTO\SetEmployeePinDto;
use App\Application\Staff\DTO\UpdateMyProfileDto;
use App\Application\Staff\Query\GetCurrentEmployeeUseCase;
use App\Http\Controllers\Controller;
use App\Infrastructure\Staff\Model\EmployeeModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

final class AuthController extends Controller
{
    public function login(Request $request, LoginEmployeeUseCase $useCase): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        try {
            $result = $useCase->execute(new LoginEmployeeDto(
                email: $validated['email'],
                password: $validated['password'],
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function loginPin(Request $request, LoginPinUseCase $useCase): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'min:1'],
            'pin' => ['required', 'string', 'max:6'],
        ]);

        $employeeId = (int) $validated['employee_id'];
        $rateKey = sprintf('backoffice-login-pin:%s:%d', $request->ip() ?? 'unknown', $employeeId);
        if (RateLimiter::tooManyAttempts($rateKey, 20)) {
            return response()->json(['message' => 'Слишком много попыток. Попробуй позже.'], 429);
        }
        RateLimiter::hit($rateKey, 60);

        try {
            $result = $useCase->execute(new LoginPinDto(
                employeeId: $employeeId,
                pin: (string) $validated['pin'],
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        RateLimiter::clear($rateKey);

        return response()->json($result);
    }

    public function setPin(Request $request, SetEmployeePinUseCase $useCase): JsonResponse
    {
        $user = $request->user('sanctum');
        if (! $user instanceof EmployeeModel) {
            return response()->json(['message' => 'Требуется вход.'], 401);
        }

        $validated = $request->validate([
            'pin' => ['required', 'string', 'max:6'],
            'pin_confirmation' => ['required', 'string', 'max:6'],
        ]);

        try {
            $result = $useCase->execute(new SetEmployeePinDto(
                employeeId: (int) $user->id,
                pin: (string) $validated['pin'],
                pinConfirmation: (string) $validated['pin_confirmation'],
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function updateProfile(Request $request, UpdateMyProfileUseCase $useCase): JsonResponse
    {
        $user = $request->user('sanctum');
        if (! $user instanceof EmployeeModel) {
            return response()->json(['message' => 'Требуется вход.'], 401);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $result = $useCase->execute(new UpdateMyProfileDto(
                employeeId: (int) $user->id,
                name: $validated['name'],
                phone: $validated['phone'] ?? null,
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function changePassword(Request $request, ChangeMyPasswordUseCase $useCase): JsonResponse
    {
        $user = $request->user('sanctum');
        if (! $user instanceof EmployeeModel) {
            return response()->json(['message' => 'Требуется вход.'], 401);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string'],
            'new_password_confirmation' => ['required', 'string'],
        ]);

        try {
            $result = $useCase->execute(new ChangeMyPasswordDto(
                employeeId: (int) $user->id,
                currentPassword: $validated['current_password'],
                newPassword: $validated['new_password'],
                newPasswordConfirmation: $validated['new_password_confirmation'],
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function logout(Request $request, LogoutEmployeeUseCase $useCase): JsonResponse
    {
        $user = $request->user('sanctum');

        return response()->json(
            $useCase->execute($user instanceof EmployeeModel ? $user : null),
        );
    }

    public function me(Request $request, GetCurrentEmployeeUseCase $useCase): JsonResponse
    {
        $user = $request->user('sanctum');
        $userId = $user instanceof EmployeeModel ? (int) $user->id : null;

        return response()->json($useCase->execute($userId));
    }

    public function forgotPassword(
        Request $request,
        RequestEmployeePasswordResetUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $result = $useCase->execute($validated['email']);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result);
    }
}
