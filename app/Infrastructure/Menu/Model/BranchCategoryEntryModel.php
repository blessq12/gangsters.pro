<?php

namespace App\Infrastructure\Menu\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * Витринная раскладка entry (product|set) в глобальной категории на филиале.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $category_id
 * @property string $entry_kind
 * @property int $entry_id
 * @property int $sort_order
 */
final class BranchCategoryEntryModel extends Model
{
    protected $table = 'CMP_branch_category_entries';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'category_id',
        'entry_kind',
        'entry_id',
        'sort_order',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'branch_id' => 'integer',
        'category_id' => 'integer',
        'entry_id' => 'integer',
        'sort_order' => 'integer',
    ];
}
