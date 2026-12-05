<?php

namespace App\Infrastructure\Push\Model;

use App\Infrastructure\Notification\Model\EmployeePushSubscriptionModel as NewModel;

/**
 * @deprecated Используй App\Infrastructure\Notification\Model\EmployeePushSubscriptionModel
 */
class_alias(NewModel::class, EmployeePushSubscriptionModel::class);
