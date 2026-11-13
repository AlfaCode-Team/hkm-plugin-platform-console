<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Domain\Broadcast\BroadcastDraft;
use Plugins\PlatformConsole\Domain\Broadcast\DeliveryCounts;
use Plugins\PlatformConsole\Tests\Support\ConsoleHarness;
use Plugins\PlatformConsole\Tests\Support\FlakyPort;

/**
 * The broadcast log, and the audit trail the console writes into.
 */
final class BroadcastFlowTest extends TestCase
{
    private ConsoleHarness $h;

    private \AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity $chef;

    protected function setUp(): void
    {
        $this->h = new ConsoleHarness();
        $this->h->seat(1, 'chef@example.test', name: 'Hénoc Ilunga');
        $this->chef = ConsoleHarness::identityFor(1);
    }

    protected function tearDown(): void
    {
        $this->h->central->discard();
    }

    private function draft(string $title = 'Rentrée', int $parents = 120): BroadcastDraft
    {
        return BroadcastDraft::of($title, 'Le calendrier est publié.', 'all', 'Tous les parents', '{"selection":"all"}', $parents);
    }

    #[Test]
    public function an_announcement_is_recorded_with_its_sender_and_audience_before_anything_is_sent(): void
    {
        $id = $this->h->service->openBroadcast($this->chef, $this->draft());

        $row = $this->h->row('super_admin_broadcasts', $id);
        self::assertSame(1, (int) $row['sent_by_id']);
        self::assertSame('Hénoc Ilunga', $row['sent_by_name']);
        self::assertSame(120, (int) $row['parents']);
        self::assertSame(0, (int) $row['devices'], 'no counts until the fan-out reports them');
        self::assertContains('BROADCAST_OPENED', array_column($this->h->audits(), 'action'));
    }

    #[Test]
    public function the_delivery_counts_are_settled_after_the_fan_out(): void
    {
        $id = $this->h->service->openBroadcast($this->chef, $this->draft());

        $this->h->service->settleBroadcast($this->chef, $id, DeliveryCounts::of(310, 300, 10));

        $row = $this->h->row('super_admin_broadcasts', $id);
        self::assertSame(310, (int) $row['devices']);
        self::assertSame(300, (int) $row['pushed']);
        self::assertSame(10, (int) $row['failed']);
        self::assertContains('BROADCAST_SETTLED', array_column($this->h->audits(), 'action'));
    }

    #[Test]
    public function settling_an_unknown_announcement_is_404(): void
    {
        try {
            $this->h->service->settleBroadcast($this->chef, 999, DeliveryCounts::of(0, 0, 0));
            self::fail('an unknown announcement must be refused');
        } catch (ConsoleRefused $e) {
            self::assertSame(404, $e->status);
        }
    }

    #[Test]
    public function an_announcement_whose_record_cannot_be_written_is_not_opened(): void
    {
        $flaky = new FlakyPort($this->h->central, static fn (string $sql): bool => str_contains($sql, 'INSERT INTO a_elimu_sa_audit_log'));
        $service = $this->h->serviceOver($flaky);

        try {
            $service->openBroadcast($this->chef, $this->draft());
            self::fail('no audit row, no announcement');
        } catch (ConsoleRefused $e) {
            self::assertSame(503, $e->status);
        }

        self::assertSame(0, $this->h->count('super_admin_broadcasts'));
    }

    #[Test]
    public function the_history_is_newest_first_and_capped_at_fifty(): void
    {
        for ($i = 0; $i < 55; $i++) {
            $this->h->service->openBroadcast($this->chef, $this->draft("Annonce {$i}"));
        }

        $history = $this->h->service->broadcastHistory($this->chef);

        self::assertCount(50, $history);
        self::assertSame('Annonce 54', $history[0]->title);
    }

    #[Test]
    public function the_audit_trail_is_newest_first_and_its_limit_is_clamped(): void
    {
        $this->h->service->openBroadcast($this->chef, $this->draft());
        $this->h->service->openBroadcast($this->chef, $this->draft());

        self::assertSame(1, count($this->h->service->auditTrail($this->chef, 0)), 'a zero limit is clamped to one');
        self::assertCount(2, $this->h->service->auditTrail($this->chef, 500));
        $trail = $this->h->service->auditTrail($this->chef);
        self::assertSame('BROADCAST_OPENED', $trail[0]->action);
    }

    #[Test]
    public function a_draft_cannot_be_built_for_nobody(): void
    {
        $this->expectException(\DomainException::class);
        $this->draft(parents: 0);
    }
}
