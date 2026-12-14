<?php

namespace App\Infrastructure\Catalog\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $status
 * @property bool $is_on_vitrine
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class SetModel extends Model
{
    protected $table = 'CAT_sets';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'status',
        'is_on_vitrine',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'is_on_vitrine' => 'boolean',
    ];

    /**
     * @return HasMany<SetLineModel, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SetLineModel::class, 'set_id')->orderBy('id');
    }
}
