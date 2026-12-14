<?php

namespace App\Infrastructure\Shared\ActivityLog\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $action
 * @property Carbon $occurred_at
 * @property string|null $actor_type
 * @property int|null $actor_id
 * @property string|null $source
 * @property string|null $correlation_id
 * @property array $payload
 * @property Carbon|null $created_at
 */
final class ActivityLogModel extends Model
{
    public $timestamps = false;

    protected $table = 'SHR_activity_log';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'subject_type',
        'subject_id',
        'action',
        'occurred_at',
        'actor_type',
        'actor_id',
        'source',
        'correlation_id',
        'payload',
        'created_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'subject_id' => 'integer',
        'actor_id' => 'integer',
        'payload' => 'array',
        'occurred_at' => 'datetime',
        'created_at' => 'datetime',
    ];
}
