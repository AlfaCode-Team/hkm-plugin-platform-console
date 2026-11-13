<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\DTO\CreateTaskCommand;
use Plugins\PlatformConsole\API\DTO\PhaseInput;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Domain\Broadcast\BroadcastDraft;
use Plugins\PlatformConsole\Domain\Broadcast\DeliveryCounts;
use Plugins\PlatformConsole\Domain\Tasks\PhaseStatus;
use Plugins\PlatformConsole\Domain\Tasks\TaskAction;
use Plugins\PlatformConsole\Domain\Tasks\TaskType;
use Plugins\PlatformConsole\Tests\Support\ConsoleHarness;

/**
 * THE PRIVILEGE SUITE. One test per method of the contract.
 *
 * Each test calls the method as a caller who is NOT a super administrator, and
 * asserts both halves of the rule:
 *   - the call is REFUSED with the right status, and
 *   - NOTHING changed: no task, phase, broadcast or seat row moved, and no
 *     action row (anything other than ACCESS_DENIED / LOGIN_*) was written.
 *
 * The callers are chosen to break a specific shortcut:
 *   - a guest (no identity at all);
 *   - a numeric id with no seat behind it;
 *   - a seat that is inactive, and one that is suspended;
 *   - a FORGED claim: a real-looking id with `super_admin` in its roles, naming
 *     no seat (the token says admin, the directory says nothing);
 *   - ids that a naive `(int)` cast or a LIKE would let through (`01`, `1 OR 1=1`).
 *
 * The fixture holds real rows at ids 1 (task), 1 (broadcast), so a refusal is
 * about the caller, not about a missing record.
 */
final class PrivilegeEscalationTest extends TestCase
{
    private ConsoleHarness $h;

    private int $taskId;
    private int $phaseId;
    private int $broadcastId;

    protected function setUp(): void
    {
        $this->h = new ConsoleHarness();
        $this->h->seat(1, 'chef@example.test');
        $this->h->seat(2, 'parti@example.test', status: 'inactive');
        $this->h->seat(3, 'suspendu@example.test', status: 'suspended');

        $chef = ConsoleHarness::identityFor(1);
        $task = $this->h->service->createTask($chef, new CreateTaskCommand('Tâche', 'Description', TaskType::Normal, null, [
            new PhaseInput(0, 'Phase', 'desc'),
        ]));
        $this->taskId = $task->id;
        $this->phaseId = $task->phases[0]->id;
        $this->broadcastId = $this->h->service->openBroadcast($chef, BroadcastDraft::of('Titre', 'Corps', 'all', 'Tous', '[]', 2));
    }

    protected function tearDown(): void
    {
        $this->h->central->discard();
    }

    /** @return array<string, Identity> */
    private function callers(): array
    {
        return [
            'guest' => Identity::guest(),
            'numeric id with no seat' => ConsoleHarness::identityFor(999),
            'inactive seat' => ConsoleHarness::identityFor(2),
            'suspended seat' => ConsoleHarness::identityFor(3),
            'forged super_admin claim, no seat' => ConsoleHarness::identityFor(777, ['super_admin', 'admin', 'teacher']),
            'leading-zero id that names the chef' => new Identity('01', '', ['super_admin'], [], 'session'),
            'SQL-shaped id' => new Identity('1 OR 1=1', '', ['super_admin'], [], 'session'),
            'non-numeric id' => new Identity('chef', '', ['super_admin'], [], 'session'),
        ];
    }

    /**
     * Run the call as every non-operator caller. Each one must be refused with
     * a 401 or 403, and the state must be byte-identical afterwards.
     *
     * @param callable(Identity):mixed $call
     */
    private function assertRefusedForEveryNonOperator(callable $call, string $method): void
    {
        $before = $this->snapshot();
        $auditBefore = count($this->h->audits());

        foreach ($this->callers() as $label => $who) {
            // A guest has no identity at all: 401. Every identified non-seat is 403.
            $expected = $label === 'guest' ? 401 : 403;
            try {
                $call($who);
                self::fail("{$method} accepted a caller who is not a super administrator: {$label}");
            } catch (ConsoleRefused $e) {
                self::assertSame($expected, $e->status, "{$method} refused {$label} with {$e->status}, expected {$expected}");
            }
        }

        self::assertSame($before['rows'], $this->snapshot()['rows'], "{$method} changed state for a non-operator");
        // Only the rows written DURING these calls: the fixture's own actions are
        // legitimate and already in the log.
        $written = array_slice($this->h->audits(), $auditBefore);
        self::assertSame(
            [],
            array_values(array_filter($written, static fn (array $r): bool => $r['action'] !== 'ACCESS_DENIED')),
            "{$method} wrote an ACTION row for a non-operator",
        );
    }

    /** @return array{rows: array<string, mixed>} */
    private function snapshot(): array
    {
        return [
            'rows' => [
                'tasks' => $this->h->central->query('SELECT * FROM a_elimu_sa_tasks ORDER BY id'),
                'phases' => $this->h->central->query('SELECT * FROM a_elimu_sa_task_phases ORDER BY id'),
                'broadcasts' => $this->h->central->query('SELECT * FROM super_admin_broadcasts ORDER BY id'),
                'seats' => $this->h->central->query('SELECT id, status, last_login FROM a_elimu_super_admins ORDER BY id'),
            ],
        ];
    }

    #[Test]
    public function operatorFor_refuses_every_non_operator_and_names_no_one(): void
    {
        $this->assertRefusedForEveryNonOperator(fn (Identity $w) => $this->h->service->operatorFor($w), 'operatorFor');
    }

    #[Test]
    public function listTasks_refuses_every_non_operator(): void
    {
        $this->assertRefusedForEveryNonOperator(fn (Identity $w) => $this->h->service->listTasks($w), 'listTasks');
    }

    #[Test]
    public function createTask_refuses_every_non_operator_and_creates_nothing(): void
    {
        $this->assertRefusedForEveryNonOperator(
            fn (Identity $w) => $this->h->service->createTask($w, new CreateTaskCommand('Intrus', 'desc', TaskType::Normal, null, [])),
            'createTask',
        );
    }

    #[Test]
    public function updateTask_refuses_every_non_operator_and_edits_nothing(): void
    {
        $this->assertRefusedForEveryNonOperator(
            fn (Identity $w) => $this->h->service->updateTask($w, $this->taskId, new CreateTaskCommand('Intrus', 'desc', TaskType::Normal, null, [])),
            'updateTask',
        );
    }

    #[Test]
    public function transitionTask_refuses_every_non_operator_and_moves_nothing(): void
    {
        $this->assertRefusedForEveryNonOperator(fn (Identity $w) => $this->h->service->transitionTask($w, $this->taskId, TaskAction::Start), 'transitionTask');
    }

    #[Test]
    public function setPhaseStatus_refuses_every_non_operator_and_completes_nothing(): void
    {
        $this->assertRefusedForEveryNonOperator(fn (Identity $w) => $this->h->service->setPhaseStatus($w, $this->phaseId, PhaseStatus::Completed), 'setPhaseStatus');
    }

    #[Test]
    public function withdrawTask_refuses_every_non_operator_and_withdraws_nothing(): void
    {
        $this->assertRefusedForEveryNonOperator(fn (Identity $w) => $this->h->service->withdrawTask($w, $this->taskId, 'Raison de l\'intrus'), 'withdrawTask');
    }

    #[Test]
    public function openBroadcast_refuses_every_non_operator_and_sends_nothing(): void
    {
        $this->assertRefusedForEveryNonOperator(
            fn (Identity $w) => $this->h->service->openBroadcast($w, BroadcastDraft::of('Intrus', 'Corps', 'all', 'Tous', '[]', 5)),
            'openBroadcast',
        );
    }

    #[Test]
    public function settleBroadcast_refuses_every_non_operator_and_sets_no_counts(): void
    {
        $this->assertRefusedForEveryNonOperator(fn (Identity $w) => $this->h->service->settleBroadcast($w, $this->broadcastId, DeliveryCounts::of(9, 9, 0)), 'settleBroadcast');
    }

    #[Test]
    public function broadcastHistory_refuses_every_non_operator(): void
    {
        $this->assertRefusedForEveryNonOperator(fn (Identity $w) => $this->h->service->broadcastHistory($w), 'broadcastHistory');
    }

    #[Test]
    public function auditTrail_refuses_every_non_operator_and_shows_them_nothing(): void
    {
        $this->assertRefusedForEveryNonOperator(fn (Identity $w) => $this->h->service->auditTrail($w), 'auditTrail');
    }

    #[Test]
    public function a_refused_non_operator_leaves_a_denial_record(): void
    {
        try {
            $this->h->service->listTasks(ConsoleHarness::identityFor(999));
        } catch (ConsoleRefused) {
        }

        self::assertContains('ACCESS_DENIED', array_column($this->h->audits(), 'action'));
    }

    #[Test]
    public function a_seat_deactivated_mid_session_loses_access_on_its_next_call(): void
    {
        $chef = ConsoleHarness::identityFor(1);
        $this->h->service->listTasks($chef);

        $this->h->central->execute("UPDATE a_elimu_super_admins SET status = 'inactive' WHERE id = 1");

        $e = null;
        try {
            $this->h->service->listTasks($chef);
        } catch (ConsoleRefused $e) {
        }
        self::assertNotNull($e);
        self::assertSame('inactive', $e->errorCode, 'the seat is read on every call, not trusted from when the session began');
    }

    #[Test]
    public function the_seat_is_the_authority_not_the_claim_for_a_real_seat_with_no_claim(): void
    {
        // The reverse case: a real, active seat whose token claims nothing still gets in.
        $view = $this->h->service->operatorFor(new Identity('1', '', [], [], 'session'));

        self::assertSame(1, $view->id);
    }
}
