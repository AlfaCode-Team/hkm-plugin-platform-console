<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Domain\Broadcast\BroadcastDraft;
use Plugins\PlatformConsole\Domain\Broadcast\DeliveryCounts;
use Plugins\PlatformConsole\Domain\Operators\OperatorStatus;
use Plugins\PlatformConsole\Domain\Shared\Operator;

final class DomainValueTest extends TestCase
{
    private function draft(string $title = 'Titre', string $body = 'Message', string $kind = 'all', int $parents = 3): BroadcastDraft
    {
        return BroadcastDraft::of($title, $body, $kind, 'Tous les parents', '[]', $parents);
    }

    #[Test]
    public function only_an_active_seat_is_admitted(): void
    {
        self::assertTrue(OperatorStatus::Active->admitsConsole());
        self::assertFalse(OperatorStatus::Inactive->admitsConsole());
        self::assertFalse(OperatorStatus::Suspended->admitsConsole());
    }

    #[Test]
    public function an_operator_is_admitted_only_while_active(): void
    {
        self::assertTrue((new Operator(1, 'A', 'CEO', 'a@x.test', OperatorStatus::Active))->admitted());
        self::assertFalse((new Operator(1, 'A', 'CEO', 'a@x.test', OperatorStatus::Suspended))->admitted());
    }

    #[Test]
    public function the_audit_actor_is_the_row_id_never_a_typed_value(): void
    {
        self::assertSame('operator:42', (new Operator(42, 'A', 'CEO', 'a@x.test', OperatorStatus::Active))->actor());
    }

    #[Test]
    public function a_draft_title_is_required_and_bounded(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Le titre est requis');
        $this->draft(title: '   ');
    }

    #[Test]
    public function a_title_of_exactly_the_maximum_is_accepted(): void
    {
        self::assertSame(120, mb_strlen($this->draft(title: str_repeat('é', 120))->title));
    }

    #[Test]
    public function a_title_one_over_the_maximum_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        $this->draft(title: str_repeat('a', 121));
    }

    #[Test]
    public function a_body_one_over_the_maximum_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Le message est requis');
        $this->draft(body: str_repeat('a', 1001));
    }

    #[Test]
    public function an_announcement_to_nobody_is_refused(): void
    {
        // public/admin_dash/ajax/notify_send.php:39 — refused, not recorded.
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Aucun parent');
        $this->draft(parents: 0);
    }

    #[Test]
    public function negative_delivery_counts_are_refused(): void
    {
        $this->expectException(\DomainException::class);
        DeliveryCounts::of(1, -1, 0);
    }

    #[Test]
    public function zero_delivery_counts_are_accepted(): void
    {
        self::assertSame(0, DeliveryCounts::of(0, 0, 0)->devices);
    }

    #[Test]
    public function every_refusal_carries_the_status_its_controller_answers(): void
    {
        self::assertSame(401, ConsoleRefused::unauthenticated()->status);
        self::assertSame(403, ConsoleRefused::notAnOperator()->status);
        self::assertSame(403, ConsoleRefused::inactive()->status);
        self::assertSame(401, ConsoleRefused::badCredentials()->status);
        self::assertSame(422, ConsoleRefused::invalid('x')->status);
        self::assertSame(404, ConsoleRefused::notFound('Tâche')->status);
        self::assertSame(409, ConsoleRefused::conflict('x')->status);
        self::assertSame(503, ConsoleRefused::unavailable()->status);
    }

    #[Test]
    public function the_kernel_reads_the_status_through_httpStatusAware(): void
    {
        $e = ConsoleRefused::conflict('x');

        self::assertInstanceOf(\AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\HttpStatusAware::class, $e);
        self::assertSame(409, $e->httpStatus());
    }

    #[Test]
    public function a_bad_credential_is_one_error_code_whatever_the_cause(): void
    {
        // The code does not distinguish an unknown e-mail from a wrong password.
        self::assertSame('bad_credentials', ConsoleRefused::badCredentials()->errorCode);
    }
}
