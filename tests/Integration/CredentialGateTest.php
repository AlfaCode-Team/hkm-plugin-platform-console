<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\DTO\CreateTaskCommand;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Application\Services\ConsoleService;
use Plugins\PlatformConsole\Domain\Tasks\TaskType;
use Plugins\PlatformConsole\Tests\Support\ConsoleHarness;

/**
 * The two things the seat does not decide on its own: WHICH context the identity
 * came from, and WHAT the bearer credential was minted to do.
 *
 * The seat (`a_elimu_super_admins`) says who the person is. It does not say that
 * this request is the platform's, nor that this token may act. Both are checked
 * before the seat is read, and both are asserted here by the audit row they leave
 * and by the fact that nothing was written.
 */
final class CredentialGateTest extends TestCase
{
    private ConsoleHarness $h;

    protected function setUp(): void
    {
        $this->h = new ConsoleHarness();
        $this->h->seat(1, 'chef@example.test');
    }

    protected function tearDown(): void
    {
        $this->h->central->discard();
    }

    #[Test]
    public function a_central_operator_session_is_admitted(): void
    {
        // The positive control: the same seat, from the central context, with no
        // ability needed for a browser session.
        self::assertSame(1, $this->h->service->operatorFor(ConsoleHarness::identityFor(1))->id);
    }

    #[Test]
    public function a_tenant_bound_identity_is_refused_even_when_its_user_id_names_a_seat(): void
    {
        // A school's user whose id happens to be 1 is not the platform's seat 1.
        $school = new Identity('1', 'school-1', ['super_admin'], [], 'session');

        $refused = $this->refusalOf(fn () => $this->h->service->operatorFor($school));

        self::assertSame(403, $refused->status);
        self::assertSame('not_an_operator', $refused->errorCode);
        self::assertSame('tenant_bound', $this->lastDenial()['detail']);
    }

    #[Test]
    public function a_tenant_bound_identity_cannot_write_and_nothing_is_created(): void
    {
        $school = new Identity('1', 'school-1', ['super_admin'], [], 'session');

        $this->refusalOf(fn () => $this->h->service->createTask($school, $this->task()));

        self::assertSame(0, $this->h->count('a_elimu_sa_tasks'));
    }

    #[Test]
    public function a_personal_access_token_without_the_console_ability_is_refused_and_writes_nothing(): void
    {
        // The PAT shape: no roles, and its abilities in `permissions`. The seat is
        // right; the credential was not minted for the console.
        $token = new Identity('1', '', [], [], 'api_key');

        $refused = $this->refusalOf(fn () => $this->h->service->createTask($token, $this->task()));

        self::assertSame(403, $refused->status);
        self::assertSame('ability_missing', $refused->errorCode);
        self::assertSame(0, $this->h->count('a_elimu_sa_tasks'));
        self::assertSame('ability_missing', $this->lastDenial()['detail']);
    }

    #[Test]
    public function a_token_minted_to_read_still_cannot_write(): void
    {
        // A read ability is not the console ability. The gate is one ability, and
        // a token holding a different one is refused like a token holding none.
        $readOnly = new Identity('1', '', [], ['console:read'], 'api_key');

        $this->refusalOf(fn () => $this->h->service->createTask($readOnly, $this->task()));

        self::assertSame(0, $this->h->count('a_elimu_sa_tasks'));
    }

    #[Test]
    public function a_token_with_the_console_ability_acts_as_its_seat(): void
    {
        $token = new Identity('1', '', [], [ConsoleService::ABILITY], 'api_key');

        $this->h->service->createTask($token, $this->task());

        self::assertSame(1, $this->h->count('a_elimu_sa_tasks'));
    }

    #[Test]
    public function the_port_seeds_no_operator_so_no_account_is_created_on_each_load(): void
    {
        // The legacy inserts two named super-admin accounts on EVERY page load
        // (public/admin_dash/_bootstrap.php:155 onwards, called unconditionally at
        // public/admin_dash/_bootstrap.php:200).
        // A fresh central database must hold none: a seat exists only because a
        // person was put in the directory on purpose.
        $bare = new ConsoleHarness();

        try {
            self::assertSame(0, $bare->count('a_elimu_super_admins'));
        } finally {
            $bare->central->discard();
        }
    }

    private function task(): CreateTaskCommand
    {
        return new CreateTaskCommand('Intrus', 'desc', TaskType::Normal, null, []);
    }

    /** @return array<string, mixed> */
    private function lastDenial(): array
    {
        $rows = array_values(array_filter(
            $this->h->audits(),
            static fn (array $row): bool => $row['action'] === 'ACCESS_DENIED',
        ));

        self::assertNotSame([], $rows, 'a refusal should leave an ACCESS_DENIED row');

        return end($rows);
    }

    private function refusalOf(callable $call): ConsoleRefused
    {
        try {
            $call();
        } catch (ConsoleRefused $refused) {
            return $refused;
        }

        self::fail('The call was allowed. It should have been refused.');
    }
}
