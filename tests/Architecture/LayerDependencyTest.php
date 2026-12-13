<?php

namespace Tetranyble\Approval\Tests\Architecture;

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class LayerDependencyTest extends TestCase
{
    private const ROOT_NAMESPACE = 'Tetranyble\\Approval\\';

    private const FRAMEWORK_HELPERS = [
        'abort', 'abort_if', 'abort_unless', 'action', 'app', 'auth', 'back',
        'base_path', 'bcrypt', 'blank', 'broadcast', 'cache', 'collect', 'config',
        'config_path', 'cookie', 'csrf_field', 'csrf_token', 'data_get', 'data_set',
        'data_fill', 'data_forget', 'database_path', 'dd', 'decrypt', 'dispatch',
        'dispatch_sync', 'dump', 'encrypt', 'env', 'event', 'fake', 'filled',
        'info', 'logger', 'method_field', 'now', 'old', 'once', 'optional', 'policy',
        'public_path', 'redirect', 'report', 'report_if', 'report_unless',
        'request', 'rescue', 'resolve', 'resource_path', 'response', 'retry', 'route',
        'session', 'storage_path', 'str', 'tap', 'throw_if', 'throw_unless', 'today',
        'trans', 'trans_choice', 'url', 'validator', 'value', 'view', 'with', '__',
    ];

    public function test_domain_and_application_are_independent_of_outer_layers(): void
    {
        $root = dirname(__DIR__, 2).'/src';
        $violations = [];
        $count = 0;

        foreach (['Domain', 'Application'] as $layer) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$layer));

            foreach ($files as $file) {
                if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $source = file_get_contents($file->getPathname());
                self::assertIsString($source);
                $count++;

                foreach ($this->violations($source, $layer) as $violation) {
                    $violations[] = $file->getPathname().':'.$violation;
                }
            }
        }

        self::assertGreaterThan(0, $count, 'No inner-layer sources were inspected.');
        self::assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    public function test_dependency_checks_detect_aliases_group_imports_and_framework_helpers(): void
    {
        $source = <<<'PHP'
            <?php
            namespace Tetranyble\Approval\Domain\Example;
            use Tetranyble\Approval\{Infrastructure\Example as Adapter};
            use Tetranyble\Approval\Application\Example as Service;
            use Illuminate\Support\Facades\DB as Database;
            use function config as settings;
            final class Example
            {
                public function run(): void
                {
                    new Adapter();
                    new Service();
                    Database::transaction(fn () => null);
                    settings('app.name');
                    \app();
                }
            }
            PHP;

        $violations = implode(PHP_EOL, $this->violations($source, 'Domain'));

        self::assertStringContainsString('Infrastructure\\Example', $violations);
        self::assertStringContainsString('Application\\Example', $violations);
        self::assertStringContainsString('Illuminate\\Support\\Facades\\DB', $violations);
        self::assertStringContainsString('framework helper config()', $violations);
        self::assertStringContainsString('framework helper app()', $violations);
    }

    public function test_application_can_depend_on_domain_and_use_native_php(): void
    {
        $source = <<<'PHP'
            <?php
            namespace Tetranyble\Approval\Application\Example;
            use DateTimeImmutable;
            use Tetranyble\Approval\Domain\Request\ApprovalRequest;
            final class Example
            {
                public function run(ApprovalRequest $request, DateTimeImmutable $now): int
                {
                    return count([]);
                }
            }
            PHP;

        self::assertSame([], $this->violations($source, 'Application'));
    }

    /** @return list<string> */
    private function violations(string $source, string $layer): array
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $traverser = new NodeTraverser(new NameResolver);
        $nodes = $traverser->traverse($parser->parse($source) ?? []);
        $finder = new NodeFinder;
        $violations = [];
        $forbidden = ['Illuminate\\', 'Laravel\\', 'Symfony\\', 'Orchestra\\', 'PHPUnit\\', 'Mockery\\', 'Faker\\'];

        foreach (['Infrastructure', 'Database', 'Tests'] as $outerLayer) {
            $forbidden[] = self::ROOT_NAMESPACE.$outerLayer.'\\';
        }

        if ($layer === 'Domain') {
            $forbidden[] = self::ROOT_NAMESPACE.'Application\\';
        }

        $inspect = static function (string $name, int $line) use (&$violations, $forbidden): void {
            foreach ($forbidden as $prefix) {
                if (str_starts_with(strtolower($name), strtolower($prefix))) {
                    $violations[] = $line.' forbidden dependency '.$name;
                }
            }
        };

        $namespaces = $finder->findInstanceOf($nodes, Namespace_::class);
        if ($namespaces === []) {
            $violations[] = 'missing '.$layer.' namespace';
        }

        foreach ($namespaces as $namespace) {
            $name = $namespace->name?->toString() ?? '';
            $expected = self::ROOT_NAMESPACE.$layer;
            if ($name !== $expected && ! str_starts_with($name, $expected.'\\')) {
                $violations[] = $namespace->getStartLine().' namespace does not match '.$layer.' directory';
            }
        }

        foreach ($finder->findInstanceOf($nodes, Name::class) as $name) {
            $inspect($name->toString(), $name->getStartLine());
        }

        foreach ($finder->findInstanceOf($nodes, GroupUse::class) as $group) {
            foreach ($group->uses as $use) {
                $inspect($group->prefix->toString().'\\'.$use->name->toString(), $use->getStartLine());
            }
        }

        foreach ($finder->findInstanceOf($nodes, FuncCall::class) as $call) {
            if ($call->name instanceof Name && in_array(strtolower($call->name->toString()), self::FRAMEWORK_HELPERS, true)) {
                $violations[] = $call->getStartLine().' framework helper '.$call->name->toString().'()';
            }
        }

        return array_values(array_unique($violations));
    }
}
