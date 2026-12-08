<?php

namespace App\Infrastructure\Order\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property string $body
 * @property int|null $author_employee_id
 * @property string $source
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class OrderNoteModel extends Model
{
    public $timestamps = false;

    protected $table = 'ORD_order_notes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'body',
        'author_employee_id',
        'source',
        'created_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'order_id' => 'integer',
        'author_employee_id' => 'integer',
        'created_at' => 'datetime',
    ];
}
