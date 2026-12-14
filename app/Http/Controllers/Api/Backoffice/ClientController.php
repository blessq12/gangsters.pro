<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Client\Command\AddClientAddressUseCase;
use App\Application\Client\Command\DeleteClientAddressUseCase;
use App\Application\Client\Command\EnsureClientByPhoneUseCase;
use App\Application\Client\Command\SetClientPasswordUseCase;
use App\Application\Client\Command\SetDefaultClientAddressUseCase;
use App\Application\Client\Command\UpdateClientAddressUseCase;
use App\Application\Client\Command\UpdateClientProfileUseCase;
use App\Application\Client\DTO\AddClientAddressDto;
use App\Application\Client\DTO\SetClientPasswordDto;
use App\Application\Client\DTO\UpdateClientAddressDto;
use App\Application\Client\DTO\UpdateClientProfileDto;
use App\Application\Client\Query\GetAdminClientUseCase;
use App\Application\Client\Query\ListAdminClientsUseCase;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class ClientController extends Controller
{
    public function ensure(Request $request, EnsureClientByPhoneUseCase $useCase): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
        ]);

        try {
            return response()->json($useCase->execute(
                name: (string) $validated['name'],
                phone: (string) $validated['phone'],
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function index(Request $request, ListAdminClientsUseCase $useCase): JsonResponse
    {
        $validated = $request->validate([
            'offset' => ['sometimes', 'integer', 'min:0'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'activity' => ['sometimes', 'nullable', 'string', 'in:active,inactive'],
        ]);

        $q = $validated['q'] ?? null;
        $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $activity = $validated['activity'] ?? null;

        return response()->json($useCase->execute(
            offset: (int) ($validated['offset'] ?? 0),
            limit: (int) ($validated['limit'] ?? 20),
            q: is_string($q) ? $q : null,
            branchId: $branchId !== null && $branchId > 0 ? $branchId : null,
            activity: is_string($activity) ? $activity : null,
        ));
    }

    public function show(int $id, GetAdminClientUseCase $useCase): JsonResponse
    {
        try {
            return response()->json($useCase->execute($id));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        }
    }

    public function updateProfile(
        Request $request,
        int $id,
        UpdateClientProfileUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'string', 'max:255'],
            'birth_date' => ['sometimes', 'nullable', 'string', 'max:32'],
            'consent_marketing' => ['sometimes', 'nullable', 'boolean'],
        ]);

        try {
            $result = $useCase->execute($id, new UpdateClientProfileDto(
                name: array_key_exists('name', $validated) ? $validated['name'] : null,
                phone: array_key_exists('phone', $validated) ? $validated['phone'] : null,
                email: array_key_exists('email', $validated) ? $validated['email'] : null,
                birthDate: array_key_exists('birth_date', $validated) ? $validated['birth_date'] : null,
                consentMarketing: array_key_exists('consent_marketing', $validated)
                    ? ($validated['consent_marketing'] !== null ? (bool) $validated['consent_marketing'] : null)
                    : null,
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['client' => $result]);
    }

    public function setPassword(
        Request $request,
        int $id,
        SetClientPasswordUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:6', 'max:255', 'confirmed'],
        ]);

        try {
            $useCase->execute($id, new SetClientPasswordDto(
                password: (string) $validated['password'],
            ));
        } catch (InvalidArgumentException $exception) {
            $status = $exception->getMessage() === 'Клиент не найден.' ? 404 : 422;

            return response()->json(['message' => $exception->getMessage()], $status);
        }

        return response()->json(['ok' => true]);
    }

    public function addAddress(
        Request $request,
        int $id,
        AddClientAddressUseCase $useCase,
    ): JsonResponse {
        $validated = $this->validateAddress($request);

        try {
            $result = $useCase->execute($id, new AddClientAddressDto(
                type: $validated['type'] ?? null,
                title: $validated['title'] ?? null,
                street: $validated['street'],
                house: $validated['house'],
                entrance: $validated['entrance'] ?? null,
                floor: $validated['floor'] ?? null,
                apartment: $validated['apartment'] ?? null,
                comment: $validated['comment'] ?? null,
                makeDefault: (bool) ($validated['make_default'] ?? false),
                lat: isset($validated['lat']) ? (float) $validated['lat'] : null,
                lng: isset($validated['lng']) ? (float) $validated['lng'] : null,
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['address' => $result], 201);
    }

    public function updateAddress(
        Request $request,
        int $id,
        string $addressId,
        UpdateClientAddressUseCase $useCase,
    ): JsonResponse {
        $validated = $this->validateAddress($request, requireStreetHouse: true);

        try {
            $result = $useCase->execute($id, new UpdateClientAddressDto(
                addressId: $addressId,
                type: $validated['type'] ?? null,
                title: $validated['title'] ?? null,
                street: $validated['street'],
                house: $validated['house'],
                entrance: $validated['entrance'] ?? null,
                floor: $validated['floor'] ?? null,
                apartment: $validated['apartment'] ?? null,
                comment: $validated['comment'] ?? null,
                makeDefault: array_key_exists('make_default', $validated)
                    ? (bool) $validated['make_default']
                    : null,
                lat: isset($validated['lat']) ? (float) $validated['lat'] : null,
                lng: isset($validated['lng']) ? (float) $validated['lng'] : null,
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['address' => $result]);
    }

    public function deleteAddress(
        int $id,
        string $addressId,
        DeleteClientAddressUseCase $useCase,
    ): JsonResponse {
        try {
            $result = $useCase->execute($id, $addressId);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['client' => $result]);
    }

    public function setDefaultAddress(
        int $id,
        string $addressId,
        SetDefaultClientAddressUseCase $useCase,
    ): JsonResponse {
        try {
            $result = $useCase->execute($id, $addressId);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['client' => $result]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAddress(Request $request, bool $requireStreetHouse = true): array
    {
        return $request->validate([
            'type' => ['nullable', 'string', 'max:64'],
            'title' => ['nullable', 'string', 'max:255'],
            'street' => [$requireStreetHouse ? 'required' : 'nullable', 'string', 'max:255'],
            'house' => [$requireStreetHouse ? 'required' : 'nullable', 'string', 'max:64'],
            'entrance' => ['nullable', 'string', 'max:64'],
            'floor' => ['nullable', 'string', 'max:64'],
            'apartment' => ['nullable', 'string', 'max:64'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'lat' => ['nullable', 'numeric'],
            'lng' => ['nullable', 'numeric'],
            'make_default' => ['sometimes', 'boolean'],
        ]);
    }
}
