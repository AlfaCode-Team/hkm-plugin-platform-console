<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Support;

/**
 * Source with comments and docblocks removed, so a sweep finds CODE, not prose.
 *
 * A guardrail that greps a file for `->delete(` would also match a docblock that
 * says "never ->delete(" and pass or fail for the wrong reason. Every sweep in
 * this suite reads through here.
 */
final class PhpSource
{
    public static function codeOf(string $file): string
    {
        $out = '';
        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $out .= "\n";

                    continue;
                }
                $out .= $token[1];

                continue;
            }
            $out .= $token;
        }

        return $out;
    }

    /** @return list<string> every PHP file under the given directories, relative to the plugin root */
    public static function filesUnder(string $root, array $dirs): array
    {
        $files = [];
        foreach ($dirs as $dir) {
            if (is_file($root . '/' . $dir)) {
                $files[] = $root . '/' . $dir;

                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir));
            foreach ($it as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);

        return $files;
    }
}
