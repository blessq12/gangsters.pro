<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $category_id
 * @property string $entry_kind
 * @property int $entry_id
 * @property int $sort_order
 */
final class CategoryEntryModel extends Model
{
    public $timestamps = false;

    protected $table = 'CAT_category_entries';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'category_id',
        'entry_kind',
        'entry_id',
        'sort_order',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'category_id' => 'integer',
        'entry_id' => 'integer',
        'sort_order' => 'integer',
    ];
}
