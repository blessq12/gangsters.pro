<?php

namespace App\Application\Client\Support;

/**
 * Канон клиентских подписей статуса (зеркало formatOrderStatusRu на фронте).
 */
final class ClientOrderStatusLabelRu
{
    /** @var array<string, string> */
    private const LABELS = [
        'new' => 'Новый',
        'preorder' => 'Предзаказ',
        'confirmed_preorder' => 'Подтверждённый предзаказ',
        'confirmed' => 'Подтверждён',
        'preparing' => 'В производстве',
        'ready' => 'Готов',
        'packed' => 'Собран',
        'assigned_to_route' => 'Назначен на доставку',
        'in_transit' => 'В пути',
        'delivered' => 'Доставлен',
        'written_off' => 'Списан',
        'cancelled' => 'Отменён',
    ];

    public static function format(?string $status): string
    {
        if ($status === null || $status === '') {
            return 'Статус обновлён';
        }

        return self::LABELS[$status] ?? 'Статус обновлён';
    }
}
