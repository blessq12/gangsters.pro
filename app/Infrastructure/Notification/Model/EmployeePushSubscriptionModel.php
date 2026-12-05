<?php

namespace App\Infrastructure\Notification\Model;

use App\Infrastructure\Staff\Model\EmployeeModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property string $endpoint
 * @property string $p256dh
 * @property string $auth
 * @property string|null $content_encoding
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class EmployeePushSubscriptionModel extends Model
{
    protected $table = 'STF_employee_push_subscriptions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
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
        'employee_id' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id');
    }
}
