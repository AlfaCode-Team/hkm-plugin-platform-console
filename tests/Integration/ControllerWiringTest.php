<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Domain\Tasks\TaskAction;
use Plugins\PlatformConsole\Infrastructure\Http\Controllers\AuditController;
use Plugins\PlatformConsole\Infrastructure\Http\Controllers\TaskController;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

/**
 * The controllers pass the REQUEST'S identity, and nothing else, to the contract. A
 * controller that substitutes a guest or a constant would refuse every real caller, or
 * (worse) hide that it does not read the caller at all.
 */
final class ControllerWiringTest extends TestCase
{
    private function request(string $uri, ?Identity $who): Request
    {
        $request = Request::createFromBase(SymfonyRequest::create($uri, 'GET'));

        return $who === null ? $request : $request->withIdentity($who);
    }

    #[Test]
    public function the_audit_controller_passes_the_callers_identity_and_the_requested_limit(): void
    {
        $contract = $this->createMock(PlatformConsoleContract::class);
        $contract->expects(self::once())
            ->method('auditTrail')
            ->with(
                self::callback(static fn (Identity $id): bool => $id->userId === '1'),
                5,
            )
            ->willReturn([]);

        $response = (new AuditController($contract))->index($this->request('/api/console/audit?limit=5', new Identity('1', '', ['super_admin'], [], 'session')));

        self::assertSame(200, $response->status());
    }

    #[Test]
    public function a_request_without_an_identity_reaches_the_contract_as_a_guest_not_as_a_seat(): void
    {
        $contract = $this->createMock(PlatformConsoleContract::class);
        $contract->expects(self::once())
            ->method('auditTrail')
            ->with(self::callback(static fn (Identity $id): bool => $id->isGuest()), 100)
            ->willThrowException(ConsoleRefused::unauthenticated());

        $this->expectException(ConsoleRefused::class);
        (new AuditController($contract))->index($this->request('/api/console/audit', null));
    }

    #[Test]
    public function the_task_controller_passes_the_identity_and_the_named_action(): void
    {
        $contract = $this->createMock(PlatformConsoleContract::class);
        $contract->expects(self::once())
            ->method('transitionTask')
            ->with(
                self::callback(static fn (Identity $id): bool => $id->userId === '4'),
                12,
                TaskAction::Start,
                '',
            )
            ->willThrowException(ConsoleRefused::notAnOperator());

        $this->expectException(ConsoleRefused::class);
        (new TaskController($contract))->transition(
            $this->request('/api/console/tasks/12/transitions/start', new Identity('4', '', ['super_admin'], [], 'session')),
            '12',
            'start',
        );
    }
}
