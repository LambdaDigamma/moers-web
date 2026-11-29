<?php

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

$moduleDependencies = [
    'Events' => ['Locations', 'Management', 'News'],
    'Locations' => ['Events'],
    'Management' => ['Events', 'Locations'],
    'News' => [],
    'Parking' => [],
    'Waste' => [],
    'Multimedia' => [],
];

foreach ($moduleDependencies as $module => $dependencies) {
    $forbiddenModules = array_diff(array_keys($moduleDependencies), [$module], $dependencies);

    arch("{$module} keeps its documented module boundaries")
        ->expect("Modules\\{$module}")
        ->not->toUse(array_map(fn (string $name): string => "Modules\\{$name}", $forbiddenModules));
}

it('reads configuration instead of environment variables in runtime code', function (): void {
    $parser = (new ParserFactory)->createForNewestSupportedVersion();
    $finder = new NodeFinder;
    $violations = [];
    $files = Finder::create()->files()->name('*.php')->notName('*Test.php')
        ->in([app_path(), ...glob(base_path('Modules/*/app'), GLOB_ONLYDIR)]);

    foreach ($files as $file) {
        $nodes = (new NodeTraverser(new NameResolver))->traverse($parser->parse($file->getContents()));

        foreach ($finder->findInstanceOf($nodes, FuncCall::class) as $call) {
            if ($call->name instanceof Name && strtolower($call->name->toString()) === 'env') {
                $violations[] = $file->getRealPath().':'.$call->getStartLine();
            }
        }
    }

    expect($violations)->toBe([]);
});
