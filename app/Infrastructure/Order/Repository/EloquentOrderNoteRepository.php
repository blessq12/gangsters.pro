<?php

namespace App\Infrastructure\Order\Repository;

use App\Domain\Core\Order\Port\OrderEmployeeNamesPort;
use App\Domain\Core\Order\Repository\OrderNoteRepository;
use App\Infrastructure\Order\Model\OrderNoteModel;
use DateTimeImmutable;
use Illuminate\Support\Collection;

final class EloquentOrderNoteRepository implements OrderNoteRepository
{
    public function __construct(
        private readonly OrderEmployeeNamesPort $employees,
    ) {}

    public function listByOrderId(int $orderId): array
    {
        /** @var Collection<int, OrderNoteModel> $rows */
        $rows = OrderNoteModel::query()
            ->where('order_id', $orderId)
            ->orderByDesc('id')
            ->get();

        $authors = $this->employees->findAuthorsByIds(
            $rows->pluck('author_employee_id')->all(),
        );

        return $rows
            ->map(fn (OrderNoteModel $row): array => $this->present($row, $authors))
            ->all();
    }

    public function countByOrderId(int $orderId): int
    {
        if ($orderId < 1) {
            return 0;
        }

        return (int) OrderNoteModel::query()
            ->where('order_id', $orderId)
            ->count();
    }

    public function countsByOrderIds(array $orderIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $orderIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            return [];
        }

        $counts = [];
        foreach ($ids as $id) {
            $counts[$id] = 0;
        }

        $rows = OrderNoteModel::query()
            ->selectRaw('order_id, COUNT(*) as aggregate')
            ->whereIn('order_id', $ids)
            ->groupBy('order_id')
            ->get();

        foreach ($rows as $row) {
            $counts[(int) $row->order_id] = (int) $row->aggregate;
        }

        return $counts;
    }

    public function add(int $orderId, string $body, ?int $authorEmployeeId, string $source = 'staff'): array
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            throw new \InvalidArgumentException('Текст пометки обязателен.');
        }

        $normalizedSource = $source === 'client' ? 'client' : 'staff';

        $row = OrderNoteModel::query()->create([
            'order_id' => $orderId,
            'body' => $trimmed,
            'author_employee_id' => $authorEmployeeId !== null && $authorEmployeeId > 0
                ? $authorEmployeeId
                : null,
            'source' => $normalizedSource,
            'created_at' => new DateTimeImmutable,
        ]);

        $authors = $this->employees->findAuthorsByIds([$row->author_employee_id]);

        return $this->present($row, $authors);
    }

    /**
     * @param  array<int, array{name: string, role: string|null}>  $authors
     * @return array{
     *     id: int,
     *     body: string,
     *     author_employee_id: int|null,
     *     author_name: string|null,
     *     author_role: string|null,
     *     source: string,
     *     created_at: string
     * }
     */
    private function present(OrderNoteModel $row, array $authors): array
    {
        $createdAt = $row->created_at;
        $iso = $createdAt instanceof \DateTimeInterface
            ? $createdAt->format(DATE_ATOM)
            : (new DateTimeImmutable)->format(DATE_ATOM);

        $authorId = $row->author_employee_id !== null
            ? (int) $row->author_employee_id
            : null;
        $author = $authorId !== null ? ($authors[$authorId] ?? null) : null;
        $authorName = is_array($author) ? trim((string) ($author['name'] ?? '')) : '';
        $authorRole = is_array($author) ? ($author['role'] ?? null) : null;
        $source = (string) ($row->source ?? 'staff');
        if ($source !== 'client') {
            $source = 'staff';
        }

        return [
            'id' => (int) $row->id,
            'body' => (string) $row->body,
            'author_employee_id' => $authorId,
            'author_name' => $authorName !== '' ? $authorName : null,
            'author_role' => is_string($authorRole) && $authorRole !== '' ? $authorRole : null,
            'source' => $source,
            'created_at' => $iso,
        ];
    }
}
