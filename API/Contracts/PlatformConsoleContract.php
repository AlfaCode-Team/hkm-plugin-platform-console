<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\Contracts;

use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\PlatformConsole\API\DTO\AuditView;
use Plugins\PlatformConsole\API\DTO\BroadcastView;
use Plugins\PlatformConsole\API\DTO\CreateTaskCommand;
use Plugins\PlatformConsole\API\DTO\OperatorView;
use Plugins\PlatformConsole\API\DTO\TaskView;
use Plugins\PlatformConsole\Domain\Broadcast\BroadcastDraft;
use Plugins\PlatformConsole\Domain\Broadcast\DeliveryCounts;
use Plugins\PlatformConsole\Domain\Tasks\PhaseStatus;
use Plugins\PlatformConsole\Domain\Tasks\TaskAction;

/**
 * Published contract for `platform.console`.
 *
 * EVERY method takes the kernel's {@see Identity} and decides who the caller is
 * from `a_elimu_super_admins`, on that call. No method takes an author, a role
 * or an id the caller is trusted to have set, and a role in the identity's
 * claims is never sufficient on its own.
 *
 * `authenticate()` is the one method a guest may call: it is how an identity
 * comes to exist. It returns a view, not a session; the project issues the
 * session, as school-access D22 decides.
 *
 * Refusals are {@see \Plugins\PlatformConsole\API\Exceptions\ConsoleRefused}.
 */
interface PlatformConsoleContract
{
    /**
     * Check an e-mail and password against the operator seat. Writes an audit
     * row BEFORE returning, and refuses if that row cannot be written.
     *
     * @throws \Plugins\PlatformConsole\API\Exceptions\ConsoleRefused
     */
    public function authenticate(string $email, #[\SensitiveParameter] string $password, string $ip = ''): OperatorView;

    /**
     * The seat the identity names, re-read from the directory. A token that
     * says `super_admin` for a row that is inactive or absent is refused.
     *
     * @throws \Plugins\PlatformConsole\API\Exceptions\ConsoleRefused
     */
    public function operatorFor(Identity $identity): OperatorView;

    /** @return list<TaskView> */
    public function listTasks(Identity $identity): array;

    public function createTask(Identity $identity, CreateTaskCommand $task): TaskView;

    public function updateTask(Identity $identity, int $taskId, CreateTaskCommand $task): TaskView;

    public function transitionTask(Identity $identity, int $taskId, TaskAction $action, ?string $report = null): TaskView;

    /** `null` toggles the phase, as the legacy did (`public/admin_dash/ajax/update_task_phase.php:39`). */
    public function setPhaseStatus(Identity $identity, int $phaseId, ?PhaseStatus $status = null): TaskView;

    /**
     * Withdraw a task. The row, its phases and its completion report are KEPT;
     * the board stops showing it. The legacy destroyed them (`public/admin_dash/ajax/delete_task.php:34`).
     */
    public function withdrawTask(Identity $identity, int $taskId, string $reason): void;

    /**
     * Record an announcement BEFORE the project fans it out. Returns its id.
     * The fan-out itself is not this plugin's (school.notifications owns it).
     */
    public function openBroadcast(Identity $identity, BroadcastDraft $draft): int;

    /** Record what the fan-out reported. */
    public function settleBroadcast(Identity $identity, int $broadcastId, DeliveryCounts $counts): void;

    /** @return list<BroadcastView> newest first, at most 50 */
    public function broadcastHistory(Identity $identity): array;

    /** @return list<AuditView> newest first */
    public function auditTrail(Identity $identity, int $limit = 100): array;
}
