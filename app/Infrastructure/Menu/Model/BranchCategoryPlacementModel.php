<?php

namespace App\Infrastructure\Menu\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $category_id
 * @property int $sort_order
 * @property bool $is_included
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class BranchCategoryPlacementModel extends Model
{
    protected $table = 'CMP_branch_category_placements';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'category_id',
        'sort_order',
        'is_included',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'branch_id' => 'integer',
        'category_id' => 'integer',
        'sort_order' => 'integer',
        'is_included' => 'boolean',
    ];
}
