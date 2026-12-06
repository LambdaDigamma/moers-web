<?php

namespace Modules\Content\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Content\Assets\AssetContainers;
use Modules\Content\Assets\Presets;
use Modules\Content\Blueprints\BlueprintCompiler;
use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Collections\Collections;
use Modules\Content\Fields\FieldtypeRegistry;
use Modules\Content\Fields\ResourceCatalogs;
use Modules\Content\Fields\SetValidators;
use Modules\Content\Fields\Types\AssetsFieldtype;
use Modules\Content\Fields\Types\BardFieldtype;
use Modules\Content\Fields\Types\EntriesFieldtype;
use Modules\Content\Fields\Types\IntegerFieldtype;
use Modules\Content\Fields\Types\LinkFieldtype;
use Modules\Content\Fields\Types\ReplicatorFieldtype;
use Modules\Content\Fields\Types\SelectFieldtype;
use Modules\Content\Fields\Types\SlugFieldtype;
use Modules\Content\Fields\Types\TextareaFieldtype;
use Modules\Content\Fields\Types\TextFieldtype;
use Modules\Content\Fields\Types\ToggleFieldtype;
use Modules\Content\Globals\GlobalSets;
use Modules\Content\Models\Entry;
use Modules\Content\Policies\PagePolicy;
use Modules\Content\Sites\Sites;
use Nwidart\Modules\Traits\PathNamespace;

class ContentServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Content';

    public function boot(): void
    {
        Gate::policy(Entry::class, PagePolicy::class);
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        $this->app->singleton(Sites::class, fn (): Sites => new Sites(config('content.paths.sites')));

        $this->app->singleton(SetValidators::class);

        $this->app->singleton(FieldtypeRegistry::class, fn (Application $app): FieldtypeRegistry => new FieldtypeRegistry([
            'text' => new TextFieldtype,
            'textarea' => new TextareaFieldtype,
            'slug' => new SlugFieldtype,
            'toggle' => new ToggleFieldtype,
            'integer' => new IntegerFieldtype,
            'select' => new SelectFieldtype,
            'link' => new LinkFieldtype,
            'bard' => new BardFieldtype,
            'entries' => new EntriesFieldtype,
            'replicator' => new ReplicatorFieldtype($app->make(SetValidators::class)),
            'assets' => new AssetsFieldtype,
        ]));

        $this->app->singleton(BlueprintCompiler::class, fn (Application $app): BlueprintCompiler => new BlueprintCompiler(
            $app->make(FieldtypeRegistry::class),
            config('content.paths.fieldsets'),
        ));

        $this->app->singleton(BlueprintRegistry::class, fn (Application $app): BlueprintRegistry => new BlueprintRegistry(
            $app->make(BlueprintCompiler::class),
            config('content.paths.blueprints'),
        ));

        $this->app->singleton(Collections::class, fn (Application $app): Collections => new Collections(
            config('content.paths.content'),
            $app->make(Sites::class),
            $app->make(BlueprintRegistry::class),
        ));

        $this->app->singleton(GlobalSets::class, fn (Application $app): GlobalSets => new GlobalSets(
            config('content.paths.content'),
            $app->make(Sites::class),
            $app->make(BlueprintRegistry::class),
        ));

        $this->app->singleton(ResourceCatalogs::class);

        $this->app->singleton(Presets::class, fn (): Presets => new Presets(config('content.presets', [])));

        $this->app->singleton(AssetContainers::class, fn (Application $app): AssetContainers => new AssetContainers(
            config('content.paths.content'),
            $app->make(Presets::class),
            $app->make(BlueprintRegistry::class),
            config('media-library.disk_name'),
        ));
    }

    /**
     * Get the services provided by the provider.
     *
     * @return list<string>
     */
    public function provides(): array
    {
        return [];
    }
}
