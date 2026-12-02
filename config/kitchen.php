<?php

/**
 * Cutover кухни to-be.
 *
 * tobe_mode:
 *   off      — только as-is KitchenTicket (default, безопасно для прода)
 *   parallel — ticket + to-be (риск double write-off)
 *   instead  — только to-be; ticket flow OFF; write-off = WorkUnitCooked
 *
 * Legacy: KITCHEN_TOBE_ENABLED=true → parallel, если KITCHEN_TOBE_MODE не задан.
 *
 * order_status_bridge: заготовка OD-ORDER-MAP. Default false.
 * INSTEAD + bridge false = production NO-GO (Order ready/packed не от гейтов).
 */
$legacyEnabled = filter_var(env('KITCHEN_TOBE_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
$modeEnv = env('KITCHEN_TOBE_MODE');
$mode = is_string($modeEnv) && trim($modeEnv) !== ''
    ? strtolower(trim($modeEnv))
    : ($legacyEnabled ? 'parallel' : 'off');

if (! in_array($mode, ['off', 'parallel', 'instead'], true)) {
    $mode = 'off';
}

return [
    'tobe_mode' => $mode,
    /** @deprecated используй tobe_mode; true ≈ parallel */
    'tobe_enabled' => $mode === 'parallel' || $mode === 'instead',
    'order_status_bridge' => filter_var(env('KITCHEN_ORDER_STATUS_BRIDGE', false), FILTER_VALIDATE_BOOLEAN),
];
