<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\PlatformConsole\Tests\Support\LegacyCitations;
use Plugins\PlatformConsole\Tests\Support\PhpSource;

/**
 * Every claim about the legacy is a line that was READ, and is ASSERTED here.
 *
 * Both directions:
 *   - every registry entry names a real line whose text contains the substring
 *     the claim rests on;
 *   - every `public/...` or `tools/...` citation found in this plugin's text is a
 *     registry key, so no citation exists that nobody checked.
 *
 * The legacy tree lives beside the workspace. Where it is absent these tests are
 * SKIPPED, and the skip is reported: a skipped citation check is not a passed one.
 */
final class LegacyClaimsTest extends TestCase
{
    private const LEGACY = '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem';
    private const PLUGIN = __DIR__ . '/../..';

    private function legacy(): string
    {
        if (! is_dir(self::LEGACY)) {
            self::markTestSkipped('the legacy tree is not present; no citation was checked');
        }

        return self::LEGACY;
    }

    #[Test]
    public function every_registered_citation_names_a_real_line_containing_its_text(): void
    {
        $root = $this->legacy();

        foreach (LegacyCitations::all() as $cite => $needle) {
            self::assertMatchesRegularExpression('~^(public|tools)/[\w/.-]+\.php:\d+(-\d+)?$~', $cite, 'a citation is a full path and a line, never bare');
            [$file, $range] = explode(':', $cite, 2);
            $file = $root . '/' . $file;
            self::assertFileExists($file, "{$cite}: the file does not exist");

            $lines = file($file);
            [$from, $to] = str_contains($range, '-')
                ? array_map('intval', explode('-', $range, 2))
                : [(int) $range, (int) $range];
            self::assertLessThanOrEqual(count($lines), $to, "{$cite}: the line is past the end of the file");

            $text = implode('', array_slice($lines, $from - 1, $to - $from + 1));
            self::assertStringContainsString($needle, $text, "{$cite}: the cited lines do not contain the claim's text");
        }
    }

    /** Every document of the plugin: the top-level Markdown, the module manifest and everything under docs/. @return list<string> */
    private function documents(): array
    {
        $files = [];
        foreach (['README.md', 'CLAUDE.md', 'CHANGELOG.md', 'module.json'] as $doc) {
            if (is_file(self::PLUGIN . '/' . $doc)) {
                $files[] = self::PLUGIN . '/' . $doc;
            }
        }
        foreach (glob(self::PLUGIN . '/docs/*.md') ?: [] as $doc) {
            $files[] = $doc;
        }
        self::assertNotEmpty(array_filter($files, static fn (string $f): bool => str_ends_with($f, 'PORT.md')), 'docs/PORT.md must be swept');

        return $files;
    }

    #[Test]
    public function every_legacy_citation_in_this_plugin_is_registered(): void
    {
        $registered = array_keys(LegacyCitations::all());
        $found = [];

        foreach (PhpSource::filesUnder(self::PLUGIN, ['API', 'Application', 'Domain', 'Infrastructure', 'Provider.php', 'database', 'tests', 'docs']) as $file) {
            $this->collect($file, $found);
        }
        foreach ($this->documents() as $doc) {
            $this->collect($doc, $found);
        }

        $found = array_values(array_unique($found));
        sort($found);
        self::assertNotEmpty($found, 'the sweep must find citations, or it is not sweeping');

        $unregistered = array_values(array_diff($found, $registered));
        self::assertSame([], $unregistered, 'citations in the plugin that no test has checked');
    }

    /** @param list<string> $found */
    private function collect(string $file, array &$found): void
    {
        if (basename($file) === 'LegacyCitations.php' || basename($file) === 'LegacyClaimsTest.php') {
            return;
        }
        preg_match_all('~\b((?:public|tools)/[\w/.-]+\.php:\d+(?:-\d+)?)~', (string) file_get_contents($file), $m);
        foreach ($m[1] as $cite) {
            $found[] = $cite;
        }
    }

    #[Test]
    public function no_value_of_a_legacy_secret_appears_anywhere_in_this_plugin(): void
    {
        $root = $this->legacy();

        // The seed passwords (`public/admin_dash/_bootstrap.php:161`, `public/admin_dash/_bootstrap.php:169`) and the wrap key that
        // seals the Firebase service account (`firebase_credentials.php:22`). The
        // values are read here, into memory only, and asserted absent. They are
        // never printed, and this plugin never contains them.
        $secrets = [];
        $bootstrap = (array) file($root . '/public/admin_dash/_bootstrap.php');
        foreach ([161, 169] as $line) {
            if (preg_match("/'password'\s*=>\s*'([^']{4,})'/", (string) ($bootstrap[$line - 1] ?? ''), $m)) {
                $secrets[] = $m[1];
            }
        }
        $firebase = (string) file_get_contents($root . '/public/api/services/firebase_credentials.php');
        if (preg_match('/[0-9a-fA-F]{64}/', $firebase, $m)) {
            $secrets[] = $m[0];
        }

        self::assertCount(3, $secrets, 'all three legacy secret values were located, so the absence check is not vacuous');

        foreach (PhpSource::filesUnder(self::PLUGIN, ['API', 'Application', 'Domain', 'Infrastructure', 'Provider.php', 'database', 'tests', 'docs']) as $file) {
            $text = (string) file_get_contents($file);
            foreach ($secrets as $secret) {
                self::assertStringNotContainsString($secret, $text, basename($file) . ' contains a legacy secret value');
            }
        }
        foreach ($this->documents() as $doc) {
            $text = (string) file_get_contents($doc);
            foreach ($secrets as $secret) {
                self::assertStringNotContainsString($secret, $text, basename($doc) . ' contains a legacy secret value');
            }
        }
    }
}
