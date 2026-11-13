<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\Tests\Support\PhpSource;

/**
 * STRUCTURAL RULES, checked over comment-stripped source ({@see PhpSource::codeOf()}),
 * so a docblock that says "never ->delete(" does not satisfy or trip a sweep.
 */
final class GuardrailsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** @return array<string, string> file => code, comments removed */
    private function code(array $dirs): array
    {
        $out = [];
        foreach (PhpSource::filesUnder(self::ROOT, $dirs) as $file) {
            $out[substr($file, strlen(self::ROOT) + 1)] = PhpSource::codeOf($file);
        }

        return $out;
    }

    private function body(string $code, string $method): string
    {
        $start = strpos($code, 'function ' . $method . '(');
        self::assertNotFalse($start, "method {$method} not found");
        $open = strpos($code, '{', $start);
        $depth = 0;
        for ($i = $open, $n = strlen($code); $i < $n; $i++) {
            if ($code[$i] === '{') {
                $depth++;
            } elseif ($code[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($code, $open + 1, $i - $open - 1);
                }
            }
        }

        self::fail("method {$method} is not closed");
    }

    #[Test]
    public function no_superglobal_is_read_anywhere_in_the_module(): void
    {
        foreach ($this->code(['API', 'Application', 'Domain', 'Infrastructure', 'Provider.php']) as $file => $code) {
            self::assertDoesNotMatchRegularExpression('/\$_(SESSION|POST|GET|COOKIE|REQUEST|SERVER|FILES)\b|\$GLOBALS\b/', $code, $file);
        }
    }

    #[Test]
    public function no_environment_variable_is_read(): void
    {
        foreach ($this->code(['API', 'Application', 'Domain', 'Infrastructure', 'Provider.php']) as $file => $code) {
            self::assertDoesNotMatchRegularExpression('/\b(getenv|putenv|env)\s*\(/', $code, $file);
        }
    }

    #[Test]
    public function the_domain_imports_nothing_outside_itself(): void
    {
        foreach ($this->code(['Domain']) as $file => $code) {
            preg_match_all('/^use\s+([^;]+);/m', $code, $m);
            foreach ($m[1] as $import) {
                self::assertStringStartsWith('Plugins\\PlatformConsole\\Domain\\', trim($import), "{$file} imports {$import}");
            }
            self::assertDoesNotMatchRegularExpression('/\\\\AlfacodeTeam\\\\/', $code, "{$file} names a kernel class");
        }
    }

    #[Test]
    public function the_application_reaches_the_kernel_only_through_its_published_ports(): void
    {
        $allowed = [
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Database\\TransactionManager',
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Ports\\ClockPort',
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Ports\\HashingPort',
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Ports\\SystemClock',
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Ports\\DatabasePort',
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Security\\Identity',
            'AlfacodeTeam\\PhpServicePlatform\\Kernel\\Exceptions\\HttpStatusAware',
        ];
        foreach ($this->code(['Application', 'API']) as $file => $code) {
            preg_match_all('/^use\s+(AlfacodeTeam\\\\[^;\s]+);/m', $code, $m);
            foreach ($m[1] as $import) {
                self::assertContains($import, $allowed, "{$file} imports the kernel class {$import}");
            }
        }
    }

    #[Test]
    public function the_repositories_hold_a_database_port_and_nothing_else_from_the_kernel(): void
    {
        foreach ($this->code(['Infrastructure/Persistence']) as $file => $code) {
            self::assertDoesNotMatchRegularExpression('/\bIdentity\b|\bRequest\b|\bResponse\b|HashingPort|ClockPort/', $code, $file);
        }
    }

    #[Test]
    public function every_controller_method_is_at_most_three_statements(): void
    {
        foreach ($this->code(['Infrastructure/Http/Controllers']) as $file => $code) {
            preg_match_all('/function\s+(\w+)\s*\(/', $code, $m);
            foreach ($m[1] as $method) {
                $statements = substr_count($this->body($code, $method), ';');
                self::assertLessThanOrEqual(3, $statements, "{$file}::{$method} has {$statements} statements");
            }
        }
    }

    #[Test]
    public function every_contract_method_except_the_sign_in_passes_through_the_seat(): void
    {
        $service = PhpSource::codeOf(self::ROOT . '/Application/Services/ConsoleService.php');

        foreach (['listTasks', 'createTask', 'updateTask', 'transitionTask', 'setPhaseStatus', 'withdrawTask', 'openBroadcast', 'settleBroadcast', 'broadcastHistory', 'auditTrail', 'operatorFor'] as $method) {
            self::assertStringContainsString('$this->seat(', $this->body($service, $method), "{$method} does not check the seat");
        }
    }

    #[Test]
    public function every_mutating_method_writes_its_audit_row_before_its_first_write(): void
    {
        $service = PhpSource::codeOf(self::ROOT . '/Application/Services/ConsoleService.php');
        $writes = '/->(begin|insert|saveState|updateCore|withdraw|setPhase|settle|syncPhases|touchLastLogin)\(/';

        foreach (['authenticate', 'createTask', 'updateTask', 'transitionTask', 'setPhaseStatus', 'withdrawTask', 'openBroadcast', 'settleBroadcast'] as $method) {
            $body = $this->body($service, $method);
            $recorded = preg_match('/(\$this->intent\(|\$this->writeOrRefuse\()/', $body, $r, PREG_OFFSET_CAPTURE) === 1 ? $r[0][1] : -1;
            self::assertGreaterThanOrEqual(0, $recorded, "{$method} records nothing before it acts");
            self::assertSame(1, preg_match($writes, $body, $w, PREG_OFFSET_CAPTURE) === 1 ? 1 : 0, "{$method} writes");
            self::assertLessThan($w[0][1], $recorded, "{$method} writes before its audit row");
        }
    }

    #[Test]
    public function the_only_swallowed_throwable_is_the_refusal_audit(): void
    {
        $service = PhpSource::codeOf(self::ROOT . '/Application/Services/ConsoleService.php');

        // An EMPTY catch (comments stripped) is a swallowed error. Exactly one is
        // permitted, and it must be the refusal audit: the refusal stands whether the
        // row lands or not. Every other audit failure is converted or rethrown.
        preg_match_all('/catch\s*\(\s*\\\\?Throwable\s*\)\s*\{\s*\}/', $service, $m, PREG_OFFSET_CAPTURE);
        self::assertCount(1, $m[0], 'exactly one empty catch is permitted');

        $owner = strrpos(substr($service, 0, $m[0][0][1]), 'function ');
        self::assertSame('function refusalAudit(', substr($service, $owner, strlen('function refusalAudit(')));
    }

    #[Test]
    public function the_audit_write_that_must_hold_is_converted_to_a_refusal_not_swallowed(): void
    {
        $service = PhpSource::codeOf(self::ROOT . '/Application/Services/ConsoleService.php');

        self::assertStringContainsString('throw ConsoleRefused::unavailable();', $this->body($service, 'writeOrRefuse'));
    }

    #[Test]
    public function every_password_parameter_is_marked_sensitive(): void
    {
        foreach ($this->code(['API', 'Application', 'Infrastructure', 'Domain']) as $file => $code) {
            preg_match_all('/([^\s,(]*)\s*\$password\b/', $code, $m);
            foreach ($m[0] as $declaration) {
                if (str_contains($code, 'function authenticate(') && str_contains($declaration, 'string')) {
                    self::assertStringContainsString('#[\SensitiveParameter]', $code, "{$file} declares a password without #[\\SensitiveParameter]");
                }
            }
        }
        self::assertStringContainsString('#[\SensitiveParameter] string $password', $this->code(['API'])['API/Contracts/PlatformConsoleContract.php']);
    }

    #[Test]
    public function no_credential_is_compared_with_a_loose_or_non_constant_operator(): void
    {
        foreach ($this->code(['API', 'Application', 'Domain', 'Infrastructure']) as $file => $code) {
            self::assertDoesNotMatchRegularExpression('/\$\w*(password|hash|token|secret|key)\w*\s*(==|!=)[^=]/i', $code, "{$file} compares a secret loosely");
        }
    }

    #[Test]
    public function no_audit_detail_is_built_from_a_password_or_a_hash(): void
    {
        $service = PhpSource::codeOf(self::ROOT . '/Application/Services/ConsoleService.php');
        $auth = $this->body($service, 'authenticate');

        self::assertDoesNotMatchRegularExpression('/refusalAudit\([^;]*\$(password|credential->passwordHash)/', $auth);
        self::assertDoesNotMatchRegularExpression('/intent\([^;]*password/i', $service);
    }

    #[Test]
    public function the_only_delete_in_the_module_is_the_phase_sync(): void
    {
        $repo = PhpSource::codeOf(self::ROOT . '/Infrastructure/Persistence/TaskRepository.php');
        preg_match_all('/DELETE\s+FROM/i', $repo, $m, PREG_OFFSET_CAPTURE);
        self::assertCount(2, $m[0]);

        $sync = strpos($repo, 'function syncPhases(');
        foreach ($m[0] as $hit) {
            self::assertGreaterThan($sync, $hit[1], 'a DELETE outside syncPhases destroys a record');
        }
        foreach ($this->code(['Infrastructure', 'Application']) as $file => $code) {
            if (! str_ends_with($file, 'TaskRepository.php')) {
                self::assertDoesNotMatchRegularExpression('/\bDELETE\s+FROM\b|\bTRUNCATE\b|\bDROP\s+TABLE\b/i', $code, $file);
            }
        }
    }

    #[Test]
    public function no_secret_shaped_literal_is_in_the_module(): void
    {
        foreach ($this->code(['API', 'Application', 'Domain', 'Infrastructure', 'Provider.php', 'database']) as $file => $code) {
            self::assertDoesNotMatchRegularExpression('/[0-9a-fA-F]{48,}/', $code, "{$file} holds a key-shaped literal");
        }
    }

    #[Test]
    public function the_migrations_use_the_portable_schema_builder_and_no_raw_ddl(): void
    {
        foreach ($this->code(['database/migrations']) as $file => $code) {
            self::assertStringContainsString('SchemaBuilderInterface', $code, $file);
            self::assertDoesNotMatchRegularExpression('/\bCREATE\s+TABLE\b|ENGINE\s*=|AUTO_INCREMENT/i', $code, "{$file} writes DDL by hand");
        }
    }

    #[Test]
    public function no_route_hands_a_request_body_straight_to_the_database(): void
    {
        foreach ($this->code(['Infrastructure/Http']) as $file => $code) {
            // `$request->query()` reads a URL parameter and is not a database call;
            // only the database port and its methods are named here.
            self::assertDoesNotMatchRegularExpression('/->db\b|DatabasePort|\bPDO\b|->(queryOne|execute)\(/', $code, $file);
        }
    }

    #[Test]
    public function the_contract_is_the_only_published_surface(): void
    {
        $contract = PhpSource::codeOf(self::ROOT . '/API/Contracts/PlatformConsoleContract.php');

        self::assertDoesNotMatchRegularExpression('/\bRepository\b|\bDatabasePort\b/', $contract, 'the contract names an internal class');
    }

    #[Test]
    public function no_claude_attribution_appears_in_any_file(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            // The sweep's own pattern names the forbidden strings, so this file is not scanned.
            if (! $file->isFile() || str_contains($file->getPathname(), '/.git/') || str_contains($file->getPathname(), '/vendor/') || str_ends_with($file->getPathname(), 'GuardrailsTest.php')) {
                continue;
            }
            $text = (string) file_get_contents($file->getPathname());
            self::assertDoesNotMatchRegularExpression('/Co-Authored-By|Generated with \[?Claude|🤖/u', $text, $file->getPathname());
        }
    }

    #[Test]
    public function the_gitignore_is_the_scaffold_copy(): void
    {
        self::assertSame(
            file_get_contents('/Users/user/Documents/HKMCODE/PLUGINS/PHP/hkm-plugin-school-archives/.gitignore'),
            file_get_contents(self::ROOT . '/.gitignore'),
            'the .gitignore is copied verbatim from the scaffold',
        );
    }
}
