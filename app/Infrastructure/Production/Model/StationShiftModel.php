<?php

namespace App\Infrastructure\Production\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $station_id
 * @property string $category
 * @property string $account_number
 * @property Carbon $claimed_at
 */
final class StationShiftModel extends Model
{
    protected $table = 'PRD_station_shifts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'station_id',
        'category',
        'account_number',
        'claimed_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'branch_id' => 'integer',
        'station_id' => 'integer',
        'claimed_at' => 'datetime',
    ];
}
