<?php

namespace App\Infrastructure\Client\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $client_id
 * @property string $endpoint
 * @property string $p256dh
 * @property string $auth
 * @property string|null $content_encoding
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class ClientPushSubscriptionModel extends Model
{
    protected $table = 'CLI_client_push_subscriptions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'client_id',
        'endpoint',
        'p256dh',
        'auth',
        'content_encoding',
        'user_agent',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'client_id' => 'integer',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(ClientModel::class, 'client_id');
    }
}
