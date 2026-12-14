<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tag_id
 * @property string $entry_kind
 * @property int $entry_id
 */
final class EntryTagAssignModel extends Model
{
    public $timestamps = false;

    protected $table = 'CAT_entry_tag_assigns';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tag_id',
        'entry_kind',
        'entry_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'tag_id' => 'integer',
        'entry_id' => 'integer',
    ];
}
