<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\API\Exceptions\ConsoleRefused;
use Plugins\PlatformConsole\Tests\Support\ConsoleHarness;
use Plugins\PlatformConsole\Tests\Support\CountingHasher;
use Plugins\PlatformConsole\Tests\Support\FlakyPort;

/**
 * The seat's sign-in, against a real migrated database and a real bcrypt check.
 */
final class AuthenticationFlowTest extends TestCase
{
    private const PASSWORD = 'correct horse battery';

    private ConsoleHarness $h;

    protected function setUp(): void
    {
        $this->h = new ConsoleHarness();
        $this->h->seat(1, 'chef@example.test', self::PASSWORD);
    }

    protected function tearDown(): void
    {
        $this->h->central->discard();
    }

    #[Test]
    public function a_correct_password_admits_an_active_seat(): void
    {
        $view = $this->h->service->authenticate('chef@example.test', self::PASSWORD);

        self::assertSame(1, $view->id);
        self::assertSame('Opérateur', $view->name);
    }

    #[Test]
    public function the_e_mail_is_matched_without_regard_to_case_and_surrounding_space(): void
    {
        self::assertSame(1, $this->h->service->authenticate('  CHEF@Example.TEST ', self::PASSWORD)->id);
    }

    #[Test]
    public function a_wrong_password_is_refused_and_recorded_against_the_seat(): void
    {
        try {
            $this->h->service->authenticate('chef@example.test', 'not the password');
            self::fail('a wrong password must be refused');
        } catch (ConsoleRefused $e) {
            self::assertSame(401, $e->status);
        }

        $rows = array_values(array_filter($this->h->audits(), static fn (array $r): bool => $r['action'] === 'LOGIN_FAIL'));
        self::assertCount(1, $rows);
        self::assertSame('operator:1', $rows[0]['actor']);
        self::assertSame('wrong_password', $rows[0]['detail']);
    }

    #[Test]
    public function an_unknown_e_mail_gets_the_same_refusal_as_a_wrong_password(): void
    {
        $unknown = $this->refusalOf(fn () => $this->h->service->authenticate('nobody@example.test', self::PASSWORD));
        $wrong = $this->refusalOf(fn () => $this->h->service->authenticate('chef@example.test', 'wrong'));

        self::assertSame($wrong->errorCode, $unknown->errorCode);
        self::assertSame($wrong->getMessage(), $unknown->getMessage());
        self::assertSame($wrong->status, $unknown->status);
    }

    #[Test]
    public function an_unknown_e_mail_still_spends_a_hash_check(): void
    {
        $counting = new CountingHasher($this->h->hasher);
        $service = $this->h->serviceOver($this->h->central, $counting);

        $this->refusalOf(fn () => $service->authenticate('nobody@example.test', self::PASSWORD));

        self::assertSame(1, $counting->checks, 'an unknown account must do the same work as a wrong password');
    }

    #[Test]
    public function an_empty_password_is_refused_as_bad_credentials_and_never_as_a_match(): void
    {
        $e = $this->refusalOf(fn () => $this->h->service->authenticate('chef@example.test', ''));

        self::assertSame('bad_credentials', $e->errorCode);
        self::assertSame(1, (int) $this->h->central->queryOne("SELECT COUNT(*) AS n FROM a_elimu_sa_audit_log WHERE action = 'LOGIN_FAIL'")['n']);
    }

    #[Test]
    public function the_password_is_never_in_a_refusal_message(): void
    {
        $typed = 'MOT-DE-PASSE-TAPÉ-4411';

        foreach ([['chef@example.test', $typed], ['nobody@example.test', $typed]] as [$email, $password]) {
            $e = $this->refusalOf(fn () => $this->h->service->authenticate($email, $password));
            self::assertStringNotContainsString($typed, $e->getMessage());
            self::assertStringNotContainsString($typed, $e->errorCode);
        }
    }

    #[Test]
    public function an_unknown_e_mail_is_never_written_to_the_audit_log(): void
    {
        $typed = 'quelquun-inconnu@example.test';
        $this->refusalOf(fn () => $this->h->service->authenticate($typed, 'whatever'));

        foreach ($this->h->audits() as $row) {
            self::assertStringNotContainsString($typed, json_encode($row, JSON_THROW_ON_ERROR), 'a typed e-mail is a guess at a seat, not a fact to keep');
        }
    }

    #[Test]
    public function the_view_of_an_operator_has_no_e_mail_and_no_credential(): void
    {
        $view = $this->h->service->operatorFor(ConsoleHarness::identityFor(1))->toArray();

        self::assertSame(['id', 'name', 'role'], array_keys($view));
    }

    #[Test]
    public function an_e_mail_with_an_underscore_matches_only_itself(): void
    {
        // In SQL LIKE the underscore in the TYPED pattern is a wildcard. The seat 'axb@'
        // must not be reached by typing 'a_b@'; if it were, that password would open it.
        // Only the look-alike is stored: an exact match for the typed form would hide the defect.
        $this->h->seat(8, 'axb@example.test', 'autre-mot-de-passe-xx');

        self::assertSame(8, $this->h->service->authenticate('axb@example.test', 'autre-mot-de-passe-xx')->id);
        $e = $this->refusalOf(fn () => $this->h->service->authenticate('a_b@example.test', 'autre-mot-de-passe-xx'));
        self::assertSame('bad_credentials', $e->errorCode, 'typing the underscore form must not reach the other seat');
    }

    #[Test]
    public function an_inactive_seat_with_the_right_password_is_refused_as_inactive_and_recorded(): void
    {
        $this->h->seat(2, 'parti@example.test', self::PASSWORD, status: 'inactive');

        $e = $this->refusalOf(fn () => $this->h->service->authenticate('parti@example.test', self::PASSWORD));

        self::assertSame('inactive', $e->errorCode);
        self::assertSame(403, $e->status);
        self::assertContains('LOGIN_INACTIVE', array_column($this->h->audits(), 'action'));
    }

    #[Test]
    public function an_inactive_seat_with_the_wrong_password_learns_nothing_about_its_state(): void
    {
        $this->h->seat(3, 'gele@example.test', self::PASSWORD, status: 'suspended');

        $e = $this->refusalOf(fn () => $this->h->service->authenticate('gele@example.test', 'wrong'));

        self::assertSame('bad_credentials', $e->errorCode, 'the state of the seat is revealed only after the password is right');
    }

    #[Test]
    public function a_success_is_audited_and_stamps_the_last_login(): void
    {
        $this->h->service->authenticate('chef@example.test', self::PASSWORD);

        self::assertContains('LOGIN_SUCCESS', array_column($this->h->audits(), 'action'));
        self::assertSame(
            $this->h->clock->timestamp(),
            $this->h->row('a_elimu_super_admins', 1)['last_login'],
            'the last-login stamp is written after the audit row, at the clock instant',
        );
    }

    #[Test]
    public function a_success_whose_audit_row_cannot_be_written_is_refused_and_nobody_is_signed_in(): void
    {
        $flaky = new FlakyPort($this->h->central, static fn (string $sql): bool => str_contains($sql, 'INSERT INTO a_elimu_sa_audit_log'));
        $service = $this->h->serviceOver($flaky);

        $e = $this->refusalOf(fn () => $service->authenticate('chef@example.test', self::PASSWORD));

        self::assertSame(503, $e->status);
        self::assertNull($this->h->row('a_elimu_super_admins', 1)['last_login'] ?? null, 'the seat was not stamped');
    }

    #[Test]
    public function a_refused_login_stays_refused_when_its_own_audit_row_fails(): void
    {
        $flaky = new FlakyPort($this->h->central, static fn (string $sql): bool => str_contains($sql, 'INSERT INTO a_elimu_sa_audit_log'));
        $service = $this->h->serviceOver($flaky);

        $e = $this->refusalOf(fn () => $service->authenticate('chef@example.test', 'wrong'));

        self::assertSame('bad_credentials', $e->errorCode, 'a lost audit row must not turn a refusal into a success or a 503');
        self::assertGreaterThan(0, $flaky->refused);
    }

    #[Test]
    public function the_password_is_never_written_to_the_audit_log(): void
    {
        $secret = 'SECRET-PASS-XYZ-7731';
        $this->h->seat(4, 'autre@example.test', $secret);

        $this->h->service->authenticate('autre@example.test', $secret);
        $this->refusalOf(fn () => $this->h->service->authenticate('autre@example.test', $secret . 'x'));

        foreach ($this->h->audits() as $row) {
            self::assertStringNotContainsString($secret, json_encode($row, JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    public function the_stored_credential_is_a_hash_never_the_password(): void
    {
        $row = $this->h->row('a_elimu_super_admins', 1);

        self::assertNotNull($row);
        self::assertStringNotContainsString(self::PASSWORD, (string) $row['password_hash']);
        self::assertMatchesRegularExpression('/^\$2y\$/', (string) $row['password_hash']);
    }

    private function refusalOf(callable $call): ConsoleRefused
    {
        try {
            $call();
        } catch (ConsoleRefused $e) {
            return $e;
        }

        self::fail('expected a ConsoleRefused, nothing was thrown');
    }
}
