<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $set_id
 * @property string $path
 * @property string $disk
 * @property int $sort_order
 * @property array|null $focus
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class SetImageModel extends Model
{
    protected $table = 'CAT_set_images';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'set_id',
        'path',
        'disk',
        'sort_order',
        'focus',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'set_id' => 'integer',
        'sort_order' => 'integer',
        'focus' => 'array',
    ];

    public function set(): BelongsTo
    {
        return $this->belongsTo(SetModel::class, 'set_id');
    }
}
