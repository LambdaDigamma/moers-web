<?php

namespace Modules\Content\Tests\Support;

use Illuminate\Support\Str;
use Modules\Content\Assets\AssetContainers;
use Modules\Content\Blueprints\Blueprint;
use Modules\Content\Blueprints\BlueprintCompiler;
use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Collections\Collections;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldtypeRegistry;
use Modules\Content\Fields\ResourceCatalogs;
use Modules\Content\Globals\GlobalSets;
use Modules\Content\Sites\Sites;
use Modules\Management\Models\Organisation;
use Symfony\Component\Yaml\Yaml;

/**
 * Blueprints written on the fly and the fixture definitions in tests/Fixtures.
 */
final class ContentFixtures
{
    /**
     * Compiles a blueprint (and the fieldsets it uses) given as arrays, written as YAML.
     *
     * @param  array<string, mixed>  $blueprint
     * @param  array<string, array<string, mixed>>  $fieldsets
     */
    public static function compile(array $blueprint, array $fieldsets = []): Blueprint
    {
        $root = sys_get_temp_dir().'/content-blueprint-'.Str::random(16);

        foreach ($fieldsets as $handle => $definition) {
            $path = $root.'/fieldsets/'.str_replace('.', '/', $handle).'.yaml';
            @mkdir(dirname($path), 0777, true);
            file_put_contents($path, Yaml::dump($definition, 12, 2));
        }

        @mkdir($root, 0777, true);
        file_put_contents($root.'/blueprint.yaml', Yaml::dump($blueprint, 12, 2));

        return (new BlueprintCompiler(app(FieldtypeRegistry::class), $root.'/fieldsets'))->compile($root.'/blueprint.yaml', 'test');
    }

    /**
     * A blueprint with one tab and one section holding the fields.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, array<string, mixed>>  $fieldsets
     */
    public static function fields(array $fields, array $fieldsets = []): Blueprint
    {
        return self::compile(['title' => 'Test', 'tabs' => ['main' => ['sections' => [['fields' => $fields]]]]], $fieldsets);
    }

    public static function context(Organisation $organisation, string $site = 'de'): FieldContext
    {
        return new FieldContext($organisation, app(Sites::class)->get($site), app(ResourceCatalogs::class));
    }

    /**
     * Points the engine at tests/Fixtures: sites de and en, the collections `articles` (no
     * revisions, shared fields) and `features` (revisions, a link, images), the global sets
     * `labels` and `branding` (a logo) and the asset container `pages`.
     */
    public static function useFixtureDefinitions(): void
    {
        $root = dirname(__DIR__).'/Fixtures';

        config([
            'content.paths.sites' => $root.'/sites.yaml',
            'content.paths.blueprints' => $root.'/blueprints',
            'content.paths.fieldsets' => $root.'/fieldsets',
            'content.paths.content' => $root.'/content',
        ]);

        foreach ([Sites::class, BlueprintCompiler::class, BlueprintRegistry::class, Collections::class, GlobalSets::class, ResourceCatalogs::class, AssetContainers::class] as $service) {
            app()->forgetInstance($service);
        }
    }
}
