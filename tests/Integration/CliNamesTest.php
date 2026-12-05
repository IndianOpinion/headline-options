<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Tests\Integration;

use IndianOpinion\HeadlineOptions\WordPress\Cli;
use PHPUnit\Framework\TestCase;

/**
 * Section 5.7: the subcommand names WP-CLI registers match the documented ones.
 *
 * WP-CLI names a method subcommand after its `@subcommand` docblock tag and
 * falls back to the method name as written, with no underscore to hyphen
 * mapping. `@alias` adds a second name. This test applies the same rule to
 * the Cli class and compares it with the README's WP-CLI table.
 */
final class CliNamesTest extends TestCase
{
    public function testRegisteredNamesAreTheDocumentedOnes(): void
    {
        self::assertSame(
            ['generate', 'reset-usage', 'score', 'sets', 'status'],
            array_keys(self::registeredNames()),
        );
    }

    public function testEveryReadmeCommandIsRegistered(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
        preg_match_all('/^\| `wp headline-options ([a-z_-]+)/m', $readme, $m);
        self::assertNotEmpty($m[1]);
        $names = self::registeredNames();
        foreach ($m[1] as $documented) {
            self::assertArrayHasKey($documented, $names, 'README documents a subcommand WP-CLI does not register: ' . $documented);
        }
    }

    public function testOldUnderscoreSpellingStillWorksAsAnAlias(): void
    {
        self::assertSame(['reset_usage'], self::registeredNames()['reset-usage']);
    }

    /**
     * Subcommand name => aliases, the way WP-CLI's CommandFactory reads a class.
     *
     * @return array<string, list<string>>
     */
    private static function registeredNames(): array
    {
        $out = [];
        foreach ((new \ReflectionClass(Cli::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || str_starts_with($method->getName(), '__')) {
                continue;
            }
            $doc = self::docText((string) $method->getDocComment());
            $name = self::tag($doc, 'subcommand') ?? $method->getName();
            $alias = self::tag($doc, 'alias');
            $out[$name] = $alias === null ? [] : [$alias];
        }
        ksort($out);

        return $out;
    }

    private static function docText(string $comment): string
    {
        $comment = preg_replace('|^/\*\*[\r\n]+|', '', $comment) ?? '';
        $comment = preg_replace('|\n[\t ]*\*/$|', '', $comment) ?? '';

        return preg_replace('|^[\t ]*\* ?|m', '', $comment) ?? '';
    }

    private static function tag(string $doc, string $name): ?string
    {
        return preg_match('|^@' . $name . '\s+([a-z-_0-9]+)|m', $doc, $m) === 1 ? $m[1] : null;
    }
}
