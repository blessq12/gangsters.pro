<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Branch menu / structure / entry-tags сняты: данные живут в /backoffice/catalog/*.
 */
final class MenuGoneController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'message' => 'Меню филиала снято. Используй /backoffice/catalog/*.',
        ], 410);
    }
}
