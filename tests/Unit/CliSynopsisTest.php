<?php

declare(strict_types=1);

namespace IndianOpinion\SrcsetTruth\Tests\Unit;

use IndianOpinion\SrcsetTruth\Cli\Command;
use PHPUnit\Framework\TestCase;

/**
 * WP-CLI reads each command's synopsis from the "## OPTIONS" section of its
 * doc-comment. A part it cannot parse (a bare `--yes`, #22) makes it warn on
 * every run and refuse the flag, and a command with no synopsis at all
 * accepts any flag silently (#23).
 */
final class CliSynopsisTest extends TestCase
{
    /** Part forms WP-CLI's SynopsisParser accepts. */
    private const VALID_PARTS = [
        '/^<[a-z][a-z0-9-]*>(\.\.\.)?$/',                    // positional
        '/^\[<[a-z][a-z0-9-]*>(\.\.\.)?\]$/',                // optional positional
        '/^--[a-z][a-z0-9-]*=<[a-z][a-z0-9-]*>$/',           // assoc
        '/^\[--[a-z][a-z0-9-]*=<[a-z][a-z0-9-]*>\]$/',       // optional assoc
        '/^\[--[a-z][a-z0-9-]*\[=<[a-z][a-z0-9-]*>\]\]$/',   // optional value
        '/^\[--[a-z][a-z0-9-]*\]$/',                         // flag
        '/^\[?--<field>=<value>\]?$/',                       // generic
    ];

    /** WP-CLI global arguments: a command never receives these. */
    private const GLOBALS = [
        'path', 'url', 'ssh', 'http', 'user', 'skip-plugins', 'skip-themes', 'skip-packages',
        'require', 'exec', 'context', 'color', 'no-color', 'debug', 'prompt', 'quiet',
    ];

    /** @return array<string, list<string>> command method => synopsis parts */
    private static function synopses(): array
    {
        $out = [];
        foreach ((new \ReflectionClass(Command::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor() || $method->isStatic() || str_starts_with($method->getName(), '__')) {
                continue;
            }
            $doc = (string) $method->getDocComment();
            $parts = [];
            if (preg_match('/## OPTIONS\s*\n(.*?)(?=\n\s*\*\s*(?:## |@)|\*\/)/s', $doc, $m) === 1) {
                foreach (explode("\n", $m[1]) as $line) {
                    $line = trim((string) preg_replace('/^\s*\*\s?/', '', $line));
                    if (preg_match('/^(\[|<|--[a-z<])/', $line) === 1) {
                        $parts[] = $line;
                    }
                }
            }
            $out[$method->getName()] = $parts;
        }

        return $out;
    }

    public function testEverySynopsisPartIsOneWpCliCanParse(): void
    {
        $bad = [];
        foreach (self::synopses() as $command => $parts) {
            foreach ($parts as $part) {
                $ok = false;
                foreach (self::VALID_PARTS as $pattern) {
                    $ok = $ok || preg_match($pattern, $part) === 1;
                }
                if (!$ok) {
                    $bad[] = $command . ': ' . $part;
                }
            }
        }
        self::assertSame([], $bad, 'invalid synopsis parts');
        self::assertContains('[--yes]', self::synopses()['removeSiblings']);
    }

    public function testNoCommandDeclaresAWpCliGlobalArgument(): void
    {
        $clashes = [];
        foreach (self::synopses() as $command => $parts) {
            foreach ($parts as $part) {
                if (preg_match('/--([a-z][a-z0-9-]*)/', $part, $m) === 1 && in_array($m[1], self::GLOBALS, true)) {
                    $clashes[] = $command . ': ' . $part;
                }
            }
        }
        self::assertSame([], $clashes);
    }

    public function testACommandWithoutASynopsisRefusesUnknownArguments(): void
    {
        $open = array_keys(array_filter(self::synopses(), static fn (array $parts): bool => $parts === []));
        self::assertSame(['status'], $open, 'commands WP-CLI cannot validate; each must refuse arguments itself');

        \WP_CLI::reset();
        try {
            (new Command())->status([], ['bogus' => '1']);
            self::fail('status accepted an unknown flag');
        } catch (\WP_CLI_Halt $e) {
            self::assertSame(1, $e->getCode());
            self::assertStringContainsString('unknown --bogus parameter', $e->getMessage());
        }
        try {
            (new Command())->status(['extra'], []);
            self::fail('status accepted a positional argument');
        } catch (\WP_CLI_Halt $e) {
            self::assertStringContainsString('too many positional arguments: extra', $e->getMessage());
        }
    }
}
