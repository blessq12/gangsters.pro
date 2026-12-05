<?php

namespace App\Infrastructure\Production\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ticket_id
 * @property int $product_id
 * @property string|null $size_code
 * @property string|null $size_label
 * @property string $name
 * @property int $quantity
 * @property bool $is_hot
 * @property bool $pack_only
 * @property int|null $set_id
 * @property string|null $set_name
 * @property string|null $set_ref
 * @property int $position
 * @property string $status
 * @property int|null $in_progress_by
 * @property Carbon|null $in_progress_at
 * @property int|null $done_by
 * @property Carbon|null $done_at
 * @property int|null $packed_by
 * @property Carbon|null $packed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class KitchenTicketLineModel extends Model
{
    public $timestamps = false;

    protected $table = 'PRD_ticket_lines';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ticket_id',
        'product_id',
        'size_code',
        'size_label',
        'name',
        'quantity',
        'is_hot',
        'pack_only',
        'set_id',
        'set_name',
        'set_ref',
        'position',
        'status',
        'in_progress_by',
        'in_progress_at',
        'done_by',
        'done_at',
        'packed_by',
        'packed_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'ticket_id' => 'integer',
        'product_id' => 'integer',
        'quantity' => 'integer',
        'is_hot' => 'boolean',
        'pack_only' => 'boolean',
        'set_id' => 'integer',
        'position' => 'integer',
        'in_progress_by' => 'integer',
        'done_by' => 'integer',
        'packed_by' => 'integer',
        'in_progress_at' => 'datetime',
        'done_at' => 'datetime',
        'packed_at' => 'datetime',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicketModel::class, 'ticket_id');
    }
}
