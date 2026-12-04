<?php

namespace App\Infrastructure\Menu\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * Назначение глобального тега на entry (product|set) в рамках филиала.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $tag_id
 * @property string $entry_kind
 * @property int $entry_id
 */
final class BranchEntryTagAssignModel extends Model
{
    protected $table = 'CMP_branch_entry_tag_assigns';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'tag_id',
        'entry_kind',
        'entry_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'branch_id' => 'integer',
        'tag_id' => 'integer',
        'entry_id' => 'integer',
    ];
}
