<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Application\Services;

use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HashingPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract;
use Plugins\PlatformConsole\API\DTO\AuditView;
use Plugins\PlatformConsole\API\DTO\BroadcastView;
use Plugins\PlatformConsole\API\DTO\CreateTaskCommand;
use Plugins\PlatformConsole\API\DTO\OperatorView;
use Plugins\PlatformConsole\API\DTO\PhaseInput;
use Plugins\PlatformConsole\API\DTO\PhaseView;
use Plugins\PlatformConsole\API\DTO\TaskView;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Domain\Audit\AuditAction;
use Plugins\PlatformConsole\Domain\Broadcast\BroadcastDraft;
use Plugins\PlatformConsole\Domain\Broadcast\DeliveryCounts;
use Plugins\PlatformConsole\Domain\Shared\Operator;
use Plugins\PlatformConsole\Domain\Tasks\PhaseStatus;
use Plugins\PlatformConsole\Domain\Tasks\TaskAction;
use Plugins\PlatformConsole\Domain\Tasks\TaskRules;
use Plugins\PlatformConsole\Domain\Tasks\TransitionRefused;
use Plugins\PlatformConsole\Infrastructure\Persistence\AuditRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\BroadcastRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\OperatorRepository;
use Plugins\PlatformConsole\Infrastructure\Persistence\TaskRecord;
use Plugins\PlatformConsole\Infrastructure\Persistence\TaskRepository;

/**
 * The super-administrator console's decisions.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE ORDER EVERY ACTION FOLLOWS
 * ════════════════════════════════════════════════════════════════════════════
 *   1. SEAT      `seat()` re-reads the operator row for the identity. A guest is
 *                401; a tenant-bound identity and an identity with no admitted row
 *                are 403. A personal access token must also carry `console:administer`.
 *                The role claimed in the token is never consulted.
 *   2. VALIDATE  pure checks on the input. A malformed request writes nothing.
 *   3. AUDIT     `intent()` writes the audit row, committed, BEFORE the effect. If
 *                the row cannot be written the action does not happen (503).
 *   4. EFFECT    inside a transaction, every write that depends on current state
 *                is a compare-and-set on `revision`.
 *
 * A refused transition or a missing id is still an ACTION that was requested, so
 * step 3 has already recorded it. The audit row therefore means "requested and
 * validated", not "succeeded"; the task and broadcast rows say what happened.
 *
 * Where a refusal is itself the only outcome (a wrong password, a non-operator
 * caller), the audit row is written best-effort: the refusal stands whether or not
 * the row lands. That is the one place an audit failure is not an answer.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE CONNECTION
 * ════════════════════════════════════════════════════════════════════════════
 * Every repository, and the TransactionManager, holds the CENTRAL connection
 * (see {@see \Plugins\PlatformConsole\Application\Contracts\CentralConnectionSource}).
 * The kernel's default would build the manager from the core container's port;
 * the Provider binds it explicitly so the transaction and the writes share a
 * handle that is never the request's tenant database.
 */
final class ConsoleService implements PlatformConsoleContract
{
    /**
     * The ability a bearer credential must carry to act here. A personal access
     * token carries its abilities in `permissions` (Auth/Security/PersonalAccessTokenLayer.php),
     * and a token minted to read must not be able to write. A browser session has no
     * abilities list and is judged by its seat alone.
     */
    public const ABILITY = 'console:administer';

    /** The token type a personal access token arrives with. */
    private const CREDENTIAL = 'api_key';

    /** Hash of a random value, compared against when no seat matches, so an unknown e-mail costs the same as a wrong password. */
    private ?string $dummyHash = null;

    public function __construct(
        private readonly OperatorRepository $operators,
        private readonly TaskRepository $tasks,
        private readonly AuditRepository $audit,
        private readonly BroadcastRepository $broadcasts,
        private readonly TransactionManager $transaction,
        private readonly HashingPort $hasher,
        private readonly ClockPort $clock,
        private readonly DatabasePort $db,
    ) {}

    // ── Authentication ───────────────────────────────────────────────────────

    public function authenticate(string $email, #[\SensitiveParameter] string $password, string $ip = ''): OperatorView
    {
        $now = $this->clock->timestamp();
        $email = mb_strtolower(trim($email));
        $ip = $ip === '' ? null : mb_substr($ip, 0, 45);

        $credential = ($email === '' || $password === '') ? null : $this->operators->credentialByEmail($email);

        if ($credential === null) {
            // Spend the same work a real check spends, so response time does not
            // reveal whether the e-mail belongs to a seat.
            $this->hasher->check($password, $this->dummy());
            $this->refusalAudit(null, AuditAction::LOGIN_FAIL, 'unknown_account', $ip, $now);
            throw ConsoleRefused::badCredentials();
        }

        $operator = $credential->operator;

        if (! $this->hasher->check($password, $credential->passwordHash)) {
            $this->refusalAudit($operator->id, AuditAction::LOGIN_FAIL, 'wrong_password', $ip, $now);
            throw ConsoleRefused::badCredentials();
        }

        if (! $operator->admitted()) {
            // Reached only with the right password, so it does not reveal the seat's state to a stranger.
            $this->refusalAudit($operator->id, AuditAction::LOGIN_INACTIVE, 'inactive', $ip, $now);
            throw ConsoleRefused::inactive();
        }

        // SUCCESS IS AUDITED BEFORE THE LAST-LOGIN WRITE AND BEFORE THE PROJECT
        // ISSUES A SESSION. If the row cannot be written, nobody is signed in.
        $this->writeOrRefuse($operator->id, $operator->actor(), AuditAction::LOGIN_SUCCESS, 'connexion', $ip, $now);
        $this->operators->touchLastLogin($operator->id, $now);

        return $this->operatorView($operator);
    }

    public function operatorFor(Identity $identity): OperatorView
    {
        return $this->operatorView($this->seat($identity));
    }

    // ── Task board ───────────────────────────────────────────────────────────

    public function listTasks(Identity $identity): array
    {
        $this->seat($identity);
        $now = $this->clock->timestamp();

        $ranked = [];
        foreach ($this->tasks->openRecords() as $record) {
            $rank = TaskRules::boardRank(
                $record->state->statusAt($now),
                $record->state->type,
                $record->state->deadlineAt,
                $record->createdAt,
            );
            $ranked[] = [$rank, $record];
        }

        usort($ranked, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_map(fn (array $pair): TaskView => $this->taskView($pair[1], $now), $ranked);
    }

    public function createTask(Identity $identity, CreateTaskCommand $task): TaskView
    {
        $operator = $this->seat($identity);
        $checked = $this->validated($task);
        $now = $this->clock->timestamp();

        $this->intent($operator, AuditAction::TASK_CREATE, 'type=' . $task->type->value . ' phases=' . count($checked['phases']), $now);

        $this->transaction->begin();
        try {
            $id = $this->tasks->insert($checked['title'], $checked['description'], $task->type, $checked['deadline'], $operator->id, $now);
            $this->tasks->syncPhases($id, $checked['phases'], $now);
            $this->transaction->commit();
        } catch (\Throwable $e) {
            $this->abandon();
            throw $e;
        }

        return $this->taskView($this->recordOrFail($id), $now);
    }

    public function updateTask(Identity $identity, int $taskId, CreateTaskCommand $task): TaskView
    {
        $operator = $this->seat($identity);
        $checked = $this->validated($task);
        $now = $this->clock->timestamp();

        $this->intent($operator, AuditAction::TASK_UPDATE, 'task_id=' . $taskId . ' type=' . $task->type->value, $now);

        $this->transaction->begin();
        try {
            $record = $this->recordOrFail($taskId);
            if ($record->withdrawn) {
                throw ConsoleRefused::conflict('Cette tâche a été retirée.');
            }
            if (! $this->tasks->updateCore($taskId, $record->revision, $checked['title'], $checked['description'], $task->type, $checked['deadline'], $now)) {
                throw ConsoleRefused::conflict('Cette tâche a été modifiée entre-temps. Rechargez la page.');
            }
            $this->tasks->syncPhases($taskId, $checked['phases'], $now);
            $this->transaction->commit();
        } catch (\Throwable $e) {
            $this->abandon();
            throw $e;
        }

        return $this->taskView($this->recordOrFail($taskId), $now);
    }

    public function transitionTask(Identity $identity, int $taskId, TaskAction $action, ?string $report = null): TaskView
    {
        $operator = $this->seat($identity);
        $now = $this->clock->timestamp();

        $this->intent($operator, AuditAction::taskTransition($action->value), 'task_id=' . $taskId, $now);

        $this->transaction->begin();
        try {
            $record = $this->recordOrFail($taskId);
            if ($record->withdrawn) {
                throw ConsoleRefused::conflict('Cette tâche a été retirée.');
            }
            try {
                $next = TaskRules::transition($record->state, $action, $report, $now);
            } catch (TransitionRefused $refused) {
                throw ConsoleRefused::invalid($refused->getMessage());
            }
            if (! $this->tasks->saveState($taskId, $record->revision, $next, $now)) {
                throw ConsoleRefused::conflict('Cette tâche a été modifiée entre-temps. Rechargez la page.');
            }
            $this->transaction->commit();
        } catch (\Throwable $e) {
            $this->abandon();
            throw $e;
        }

        return $this->taskView($this->recordOrFail($taskId), $now);
    }

    public function setPhaseStatus(Identity $identity, int $phaseId, ?PhaseStatus $status = null): TaskView
    {
        $operator = $this->seat($identity);
        $now = $this->clock->timestamp();

        $this->intent($operator, AuditAction::TASK_PHASE, 'phase_id=' . $phaseId, $now);

        $this->transaction->begin();
        try {
            $phase = $this->tasks->findPhase($phaseId) ?? throw ConsoleRefused::notFound('Phase');
            // No explicit status toggles, as the legacy did (`public/admin_dash/ajax/update_task_phase.php:39`).
            $next = $status ?? ($phase['status'] === PhaseStatus::Completed->value ? PhaseStatus::Pending : PhaseStatus::Completed);
            $this->tasks->setPhase($phaseId, $next, $now);
            $this->transaction->commit();
        } catch (\Throwable $e) {
            $this->abandon();
            throw $e;
        }

        return $this->taskView($this->recordOrFail($phase['task_id']), $now);
    }

    public function withdrawTask(Identity $identity, int $taskId, string $reason): void
    {
        $operator = $this->seat($identity);
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw ConsoleRefused::invalid('Indiquez le motif du retrait (entre 10 et 500 caractères).');
        }
        $now = $this->clock->timestamp();

        $this->intent($operator, AuditAction::TASK_WITHDRAW, 'task_id=' . $taskId, $now);

        $this->transaction->begin();
        try {
            $record = $this->recordOrFail($taskId);
            if ($record->withdrawn) {
                throw ConsoleRefused::conflict('Cette tâche est déjà retirée.');
            }
            if (! $this->tasks->withdraw($taskId, $record->revision, $operator->id, $reason, $now)) {
                throw ConsoleRefused::conflict('Cette tâche a été modifiée entre-temps. Rechargez la page.');
            }
            $this->transaction->commit();
        } catch (\Throwable $e) {
            $this->abandon();
            throw $e;
        }
    }

    // ── Broadcasts ───────────────────────────────────────────────────────────

    public function openBroadcast(Identity $identity, BroadcastDraft $draft): int
    {
        $operator = $this->seat($identity);
        $now = $this->clock->timestamp();

        $this->intent($operator, AuditAction::BROADCAST_OPEN, 'audience=' . $draft->audienceKind . ' parents=' . $draft->parents, $now);

        return $this->broadcasts->insert($draft, $operator->id, $operator->name, $now);
    }

    public function settleBroadcast(Identity $identity, int $broadcastId, DeliveryCounts $counts): void
    {
        $operator = $this->seat($identity);
        $now = $this->clock->timestamp();

        $this->intent(
            $operator,
            AuditAction::BROADCAST_SETTLE,
            'broadcast_id=' . $broadcastId . ' devices=' . $counts->devices . ' pushed=' . $counts->pushed . ' failed=' . $counts->failed,
            $now,
        );

        if (! $this->broadcasts->settle($broadcastId, $counts)) {
            throw ConsoleRefused::notFound('Annonce');
        }
    }

    public function broadcastHistory(Identity $identity): array
    {
        $this->seat($identity);

        return $this->broadcasts->history(50);
    }

    public function auditTrail(Identity $identity, int $limit = 100): array
    {
        $this->seat($identity);

        return $this->audit->recent(max(1, min($limit, 200)));
    }

    // ── The seat, the audit, the validation ──────────────────────────────────

    /**
     * The operator the identity names, read from the directory on THIS call.
     *
     * @throws ConsoleRefused 401 for a guest, 403 for no admitted seat
     */
    private function seat(Identity $identity): Operator
    {
        if ($identity->isGuest()) {
            throw ConsoleRefused::unauthenticated();
        }

        $now = $this->clock->timestamp();

        // THIS IS A CENTRAL CONSOLE, so the empty tenant is the only tenant it serves.
        // A non-empty tenant is a school's user, whose userId is a number in THAT school's
        // space and says nothing about a seat. Refused before any seat is read.
        //
        // The empty tenant is NOT read as "all tenants". Nothing here scopes by tenant;
        // the console is cross-tenant by design, and that authority belongs to the seat
        // alone. An identity that carries a tenant is simply not the platform.
        if ($identity->tenantId !== '') {
            $this->refusalAudit(null, AuditAction::ACCESS_DENIED, 'tenant_bound', null, $now, 'identity:' . mb_substr($identity->userId, 0, 64));
            throw ConsoleRefused::notAnOperator();
        }

        $seatId = self::seatId($identity->userId);
        $operator = $seatId === null ? null : $this->operators->findById($seatId);

        if ($operator === null) {
            $this->refusalAudit(null, AuditAction::ACCESS_DENIED, 'not_an_operator', null, $now, 'identity:' . mb_substr($identity->userId, 0, 64));
            throw ConsoleRefused::notAnOperator();
        }

        if (! $operator->admitted()) {
            $this->refusalAudit($operator->id, AuditAction::ACCESS_DENIED, 'inactive', null, $now);
            throw ConsoleRefused::inactive();
        }

        if ($identity->tokenType === self::CREDENTIAL && ! $identity->hasPermission(self::ABILITY)) {
            $this->refusalAudit($operator->id, AuditAction::ACCESS_DENIED, 'ability_missing', null, $now);
            throw ConsoleRefused::abilityMissing();
        }

        return $operator;
    }

    /** A seat id is a positive decimal integer. Anything else names no row. */
    private static function seatId(string $userId): ?int
    {
        return preg_match('/\A[1-9][0-9]{0,18}\z/', $userId) === 1 ? (int) $userId : null;
    }

    /**
     * Undo the open transaction, whatever state the kernel's manager is in.
     *
     * The kernel's `TransactionManager::commit()` decrements its depth BEFORE it
     * calls the driver's commit. If that driver commit throws, the depth is already
     * zero, so the manager's own `rollback()` returns without touching the driver,
     * and the PDO transaction stays open on the central connection. The driver is
     * therefore asked directly, as the defect's workaround. The kernel is not changed.
     */
    private function abandon(): void
    {
        $this->transaction->rollback();
        if ($this->db->inTransaction()) {
            $this->db->rollback();
        }
    }

    /** The pre-effect record. Throws: an action that cannot be recorded does not happen. */
    private function intent(Operator $operator, string $action, string $detail, int $now): void
    {
        $this->writeOrRefuse($operator->id, $operator->actor(), $action, $detail, null, $now);
    }

    private function writeOrRefuse(?int $operatorId, string $actor, string $action, string $detail, ?string $ip, int $now): void
    {
        try {
            $this->audit->record($operatorId, $actor, $action, $detail, $ip, $now);
        } catch (\Throwable) {
            throw ConsoleRefused::unavailable();
        }
    }

    /**
     * A refusal's own record. Best-effort BY DESIGN: the refusal is the outcome
     * whether or not the row lands, so a failed write must not turn a refusal
     * into a different answer.
     */
    private function refusalAudit(?int $operatorId, string $action, string $detail, ?string $ip, int $now, ?string $actor = null): void
    {
        try {
            $this->audit->record($operatorId, $actor ?? ($operatorId === null ? 'anonymous' : 'operator:' . $operatorId), $action, $detail, $ip, $now);
        } catch (\Throwable) {
            // Intentionally empty. See the docblock: the refusal stands.
        }
    }

    /**
     * @return array{title:string,description:string,deadline:?int,phases:list<PhaseInput>}
     */
    private function validated(CreateTaskCommand $task): array
    {
        $title = trim($task->title);
        $description = trim($task->description);

        if ($title === '' || mb_strlen($title) > TaskRules::TITLE_MAX) {
            throw ConsoleRefused::invalid('Un titre principal est requis (255 caractères max).');
        }
        if (mb_strlen($description) > TaskRules::DESCRIPTION_MAX) {
            throw ConsoleRefused::invalid('La description est trop longue.');
        }

        $deadline = $task->deadlineAt !== null && $task->deadlineAt > 0 ? $task->deadlineAt : null;
        if ($task->type->value === 'emergency' && $deadline === null) {
            throw ConsoleRefused::invalid("Une tâche d'urgence doit avoir une échéance.");
        }

        $phases = [];
        foreach ($task->phases as $phase) {
            $pt = trim($phase->title);
            $pd = trim($phase->description);
            if ($pt === '' && $pd === '') {
                continue;
            }
            if ($pt === '' || $pd === '') {
                throw ConsoleRefused::invalid('Chaque phase doit avoir un titre et une description.');
            }
            if (mb_strlen($pt) > TaskRules::TITLE_MAX || mb_strlen($pd) > TaskRules::DESCRIPTION_MAX) {
                throw ConsoleRefused::invalid('Une phase dépasse la longueur maximale.');
            }
            $phases[] = new PhaseInput($phase->id, $pt, $pd);
        }

        return ['title' => $title, 'description' => $description, 'deadline' => $deadline, 'phases' => $phases];
    }

    private function recordOrFail(int $id): TaskRecord
    {
        return $this->tasks->find($id) ?? throw ConsoleRefused::notFound('Tâche');
    }

    private function taskView(TaskRecord $record, int $now): TaskView
    {
        return new TaskView(
            id: $record->id,
            refCode: $record->refCode,
            title: $record->title,
            description: $record->description,
            type: $record->state->type->value,
            status: $record->state->statusAt($now)->value,
            deadlineAt: $record->state->deadlineAt,
            startedAt: $record->state->startedAt,
            pausedAt: $record->state->pausedAt,
            pausedSeconds: $record->state->pausedSeconds,
            completedAt: $record->state->completedAt,
            createdAt: $record->createdAt,
            report: $record->state->completionReport,
            author: $record->author,
            phases: array_map(
                static fn ($p): PhaseView => new PhaseView($p->id, $p->taskId, $p->title, $p->description, $p->status->value, $p->position, $p->completedAt),
                $record->phases,
            ),
        );
    }

    private function operatorView(Operator $operator): OperatorView
    {
        return new OperatorView($operator->id, $operator->name, $operator->role);
    }

    private function dummy(): string
    {
        return $this->dummyHash ??= $this->hasher->make(bin2hex(random_bytes(16)));
    }
}
