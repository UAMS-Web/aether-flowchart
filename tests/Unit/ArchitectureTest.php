<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\Flowchart\Tests\Fixtures\ArchViolation;

/**
 * The add-on's code ships no debugging or process-ending call.
 *
 * `arch()` is static and reads direct references only: a class name built in a
 * string or reached by dynamic dispatch is not seen, and a passing rule says
 * nothing about behavior. A rule to keep `src/` out of the host site's `App\`
 * namespace is not here: the matcher did not report a reference to a class in
 * that namespace in this package, so such a rule could not fail.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on ships no debugging or process-ending call')
    ->expect('UAMSWeb\Aether\Flowchart')
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'ray', 'die', 'exit', 'eval'])
    ->ignoring('UAMSWeb\Aether\Flowchart\Tests');

// Control for the call rule: the matcher sees a debugging call where one is made
arch('the call check sees a debugging call where one is made')
    ->expect(ArchViolation::class)
    ->toUse('var_dump');

/**
 * The framework code a PHP file reaches for: each name under `Illuminate\` or
 * `Statamic\`, and each function it calls that PHP itself does not define (a
 * Laravel or Statamic helper such as `config()` or `app()`).
 *
 * Read from the file's tokens, so a name built in a string or a call made by
 * dynamic dispatch is not seen.
 *
 * @param  string  $path  The file to read.
 * @return list<string> The names and functions found, in order.
 */
function frameworkReferences(string $path): array
{
    // Read the file's tokens, leaving out whitespace and comments
    $tokens = array_values(array_filter(
        PhpToken::tokenize((string) file_get_contents($path)),
        static fn (PhpToken $token): bool => ! $token->isIgnorable(),
    ));

    $found = [];
    foreach ($tokens as $index => $token) {
        // A class, interface or namespace name under a framework vendor
        if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && preg_match('/\A\\\\?(Illuminate|Statamic)\\\\/', $token->text) === 1) {
            $found[] = ltrim($token->text, '\\');

            continue;
        }

        // A call to a function PHP does not define: a bare name followed by `(`, not a method, a definition or `new`
        $previous = $tokens[$index - 1] ?? null;
        $next = $tokens[$index + 1] ?? null;
        if ($token->is(T_STRING) && $next?->text === '(' && ! $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST])) {
            $name = strtolower($token->text);
            if (! function_exists($name) || ! new ReflectionFunction($name)->isInternal()) {
                $found[] = $token->text.'()';
            }
        }
    }

    return $found;
}

// The model, the sanitizer, the checker, the renderer, the chart and its fingerprint run in a plain unit test, so they reach for no framework class or helper
it('keeps the model, the sanitizer, the checker, the renderer, the chart and its fingerprint free of Statamic and Laravel code', function (): void {
    // Read every file of the model, the sanitizer, the checker, the renderer, the chart and its fingerprint
    $files = [...glob(dirname(__DIR__, 2).'/src/Model/*.php') ?: [], dirname(__DIR__, 2).'/src/Sanitizer.php', dirname(__DIR__, 2).'/src/Checker.php', dirname(__DIR__, 2).'/src/Renderer.php', dirname(__DIR__, 2).'/src/ChartSvg.php', dirname(__DIR__, 2).'/src/Fingerprint.php'];
    $found = [];
    foreach ($files as $file) {
        foreach (frameworkReferences($file) as $reference) {
            $found[] = basename($file).': '.$reference;
        }
    }

    // Expect the ten files read, and no framework reference in any of them
    expect($files)->toHaveCount(10)
        ->and($found)->toBe([]);
});

// Control for the framework check: it sees a Laravel class, a Laravel helper and a Statamic facade where they are used
it('sees a Laravel class, a Laravel helper and a Statamic facade where they are used', function (): void {
    expect(frameworkReferences(__DIR__.'/../Fixtures/FrameworkCallViolation.php'))
        ->toBe([Str::class, Entry::class, 'config()']);
});
