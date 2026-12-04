<?php

namespace App\Infrastructure\Staff\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $employee_id
 * @property string $role
 */
final class EmployeeRoleModel extends Model
{
    protected $table = 'STF_employee_roles';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'role',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id');
    }
}
