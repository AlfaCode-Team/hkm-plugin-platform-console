<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Audit;

/**
 * The names written to `a_elimu_sa_audit_log.action`.
 *
 * A row with one of these names means the action was REQUESTED and passed
 * validation. It is written BEFORE the effect, so it cannot prove the effect
 * happened: that is what the task and broadcast rows themselves are for.
 * The legacy names are kept where a legacy row had one (`TASK_CREATED`,
 * `LOGIN_SUCCESS`, `LOGIN_FAIL`, `LOGIN_INACTIVE`, `LOGIN_CSRF_FAIL`).
 */
final class AuditAction
{
    public const LOGIN_SUCCESS = 'LOGIN_SUCCESS';
    public const LOGIN_FAIL = 'LOGIN_FAIL';
    public const LOGIN_INACTIVE = 'LOGIN_INACTIVE';

    /** A caller that is identified but is not an admitted seat. Written best-effort. */
    public const ACCESS_DENIED = 'ACCESS_DENIED';

    public const TASK_CREATE = 'TASK_CREATED';
    public const TASK_UPDATE = 'TASK_UPDATED';
    public const TASK_WITHDRAW = 'TASK_WITHDRAWN';
    public const TASK_PHASE = 'TASK_PHASE';

    /** `TASK_` + the action in upper case, as the legacy wrote them (`public/admin_dash/ajax/update_task_status.php:164`). */
    public static function taskTransition(string $action): string
    {
        return 'TASK_' . strtoupper($action);
    }

    public const BROADCAST_OPEN = 'BROADCAST_OPENED';
    public const BROADCAST_SETTLE = 'BROADCAST_SETTLED';
}
