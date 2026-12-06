<?php

namespace Modules\Content\Assets;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Exceptions\AssetInUse;
use Modules\Content\Exceptions\AssetStorageUnavailable;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\ResourceCatalogs;
use Modules\Content\Jobs\WarmAssetPresets;
use Modules\Content\Models\Asset;
use Modules\Content\Sites\Sites;
use Modules\Management\Models\Organisation;
use RuntimeException;
use Throwable;

/**
 * The assets of an organisation. Files lie at `organisations/{organisation}/{container}/{path}`
 * on the container's disk, presets at `…/{container}/.presets/{preset}/{path}`.
 *
 * - Uploads take JPEG, PNG, WebP and GIF images. The basename is made from the file name
 *   (lowercase, hyphens); a taken one gets a number (`stage-1.jpg`).
 * - The container's presets are made by a queued job, so uploads stay fast. Until a preset
 *   exists, delivery uses the original.
 * - Replacing keeps the path and gives the asset a new `version`, which every URL carries.
 * - When the disk does not take the file, an upload leaves no row and a replacement changes
 *   nothing; both throw AssetStorageUnavailable.
 * - Deleting is refused while content of the organisation refers to the asset.
 */
final readonly class AssetRepository
{
    /**
     * @var array<string, string>
     */
    public const array MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public const string DELIVERY_PRESET = 'phone';

    public const string FOCUS = '/^(100|[1-9]?[0-9])-(100|[1-9]?[0-9])-(10|[1-9](\.[0-9]{1,2})?)$/D';

    public const string PATH = '/^(?:[a-z0-9][a-z0-9_-]*\/)*[a-z0-9][a-z0-9._-]*\.[a-z0-9]+$/D';

    public function __construct(
        private AssetContainers $containers,
        private Presets $presets,
        private BlueprintRegistry $blueprints,
        private FieldPipeline $pipeline,
        private ResourceCatalogs $catalogs,
        private Sites $sites,
        private AssetReferences $references,
    ) {}

    /**
     * @param  array<string, mixed>  $data  alt, credits and focus
     *
     * @throws ValidationException
     * @throws AssetStorageUnavailable
     */
    public function upload(Organisation $organisation, string $container, UploadedFile $file, array $data = []): Asset
    {
        $definition = $this->containers->get($container);
        $extension = $this->assertImage($file);
        $data = $this->validatedData($organisation, $definition, $data);
        $filename = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 100, '') ?: 'image';
        $source = $this->source($definition, $file->getRealPath(), $extension);

        try {
            $asset = DB::transaction(function () use ($organisation, $definition, $filename, $extension, $source, $file, $data): Asset {
                $asset = $this->createRow($organisation, $definition, $filename, $extension, $this->meta($source, $file->getMimeType(), $data));

                try {
                    $this->store($definition, $this->storagePath($asset), $source);
                } catch (AssetStorageUnavailable $exception) {
                    $this->discardPartialFile($definition, $this->storagePath($asset));

                    throw $exception;
                }

                return $asset;
            });
        } finally {
            $this->forget($source, $file->getRealPath());
        }

        WarmAssetPresets::dispatch($asset->id, $asset->version);

        return $asset;
    }

    /**
     * Puts a new file at the asset's path. The file must be of the same type.
     *
     * @throws ValidationException
     * @throws AssetStorageUnavailable
     */
    public function replace(Asset $asset, UploadedFile $file): Asset
    {
        $definition = $this->containers->get($asset->container);
        $extension = $this->assertImage($file);

        if ($extension !== $asset->extension) {
            throw ValidationException::withMessages(['file' => ['Ersetze das Bild durch eines vom selben Dateityp ('.strtoupper($asset->extension).').']]);
        }

        $source = $this->source($definition, $file->getRealPath(), $extension);

        try {
            $this->store($definition, $this->storagePath($asset), $source);
            $this->deletePresets($asset);
            $asset->forceFill([
                'meta' => $this->meta($source, $file->getMimeType(), $asset->data()),
                'version' => (string) Str::uuid(),
            ])->save();
        } finally {
            $this->forget($source, $file->getRealPath());
        }

        WarmAssetPresets::dispatch($asset->id, $asset->version);

        return $asset;
    }

    /**
     * Sets the container's fields (alt, credits) and the focus point (`x-y-zoom`). Only the data
     * changes, so presets a job made meanwhile stay.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public function updateData(Asset $asset, array $values): Asset
    {
        $data = $this->validatedData($asset->organisation, $this->containers->get($asset->container), $values);

        return DB::transaction(function () use ($asset, $data): Asset {
            $current = Asset::query()->whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            $current->forceFill(['meta' => [...$current->meta, 'data' => $data]])->save();

            return $asset->setRawAttributes($current->getAttributes(), true);
        });
    }

    /**
     * Deletes the asset unless content refers to it. The check and the delete happen under a
     * lock on the asset row; saving content takes a shared lock on the assets it refers to (see
     * lockedPaths), so content cannot start to refer to an asset while it is being deleted.
     *
     * @throws AssetInUse
     */
    public function delete(Asset $asset): void
    {
        $deleted = DB::transaction(function () use ($asset): bool {
            $locked = Asset::query()->whereKey($asset->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                return false;
            }

            if ($this->references->isReferenced($locked)) {
                throw AssetInUse::for($locked);
            }

            return (bool) $locked->delete();
        });

        if ($deleted) {
            $this->disk($asset)->delete($this->storagePath($asset));
            $this->deletePresets($asset);
        }
    }

    /**
     * Makes the container's presets of the asset, unless it was replaced in the meantime.
     */
    public function warm(int $id, string $version): void
    {
        $asset = Asset::query()->whereKey($id)->where('version', $version)->first();

        if ($asset === null) {
            return;
        }

        $definition = $this->containers->get($asset->container);
        $original = $this->temporaryFile($asset->extension);
        $sizes = [];

        try {
            $stream = $this->disk($asset)->readStream($this->storagePath($asset));

            if ($stream === null) {
                return;
            }

            file_put_contents($original, $stream);

            foreach ($definition->warmPresets as $preset) {
                $target = $this->temporaryFile($asset->extension);

                try {
                    $sizes[$preset] = $this->presets->apply($preset, $original, $target);
                    $this->store($definition, $this->presetPath($asset, $preset), $target);
                } finally {
                    @unlink($target);
                }
            }
        } finally {
            @unlink($original);
        }

        DB::transaction(function () use ($asset, $version, $sizes): void {
            $current = Asset::query()->whereKey($asset->id)->where('version', $version)->lockForUpdate()->first();

            if ($current !== null) {
                $current->forceFill(['meta' => [...$current->meta, 'presets' => $sizes]])->save();
            }
        });
    }

    public function find(Organisation $organisation, string $container, string $path): ?Asset
    {
        return Asset::query()->ownedBy($organisation)->where('container', $container)->where('path', $path)->first();
    }

    /**
     * The assets among the paths, by path.
     *
     * @param  list<string>  $paths
     * @return array<string, Asset>
     */
    public function findMany(Organisation $organisation, string $container, array $paths): array
    {
        if ($paths === []) {
            return [];
        }

        return Asset::query()
            ->ownedBy($organisation)
            ->where('container', $container)
            ->whereIn('path', $paths)
            ->get()
            ->keyBy('path')
            ->all();
    }

    /**
     * The paths among the given ones that are assets of the container, locked against deletion
     * until the surrounding transaction ends. Content saves check their assets with it.
     *
     * @param  list<string>  $paths
     * @return list<string>
     */
    public function lockedPaths(Organisation $organisation, string $container, array $paths): array
    {
        if ($paths === []) {
            return [];
        }

        return Asset::query()
            ->ownedBy($organisation)
            ->where('container', $container)
            ->whereIn('path', $paths)
            ->sharedLock()
            ->pluck('path')
            ->all();
    }

    /**
     * The container's assets for the picker, newest first, optionally matching a search in the
     * file name or alt text.
     *
     * @return LengthAwarePaginator<int, Asset>
     */
    public function paginate(Organisation $organisation, string $container, ?string $search = null, int $perPage = 30): LengthAwarePaginator
    {
        $this->containers->get($container);
        $pattern = $search === null || trim($search) === '' ? null : '%'.addcslashes(trim($search), '%_\\').'%';

        return Asset::query()
            ->ownedBy($organisation)
            ->where('container', $container)
            ->when($pattern !== null, fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                ->where('basename', 'ilike', $pattern)
                ->orWhere('meta->data->alt', 'ilike', $pattern)))
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * The URL of the original, or of a preset once it exists. It carries the asset's version.
     */
    public function url(Asset $asset, ?string $preset = null): string
    {
        $path = $preset !== null && $asset->presetSize($preset) !== null ? $this->presetPath($asset, $preset) : $this->storagePath($asset);

        return $this->disk($asset)->url($path).'?v='.$asset->version;
    }

    /**
     * What the apps get for an image: the phone preset (or the original until it exists), its
     * real size and the editor data.
     *
     * @return array{url: string, width: int|null, height: int|null, alt: string|null, credits: string|null}
     */
    public function delivery(Asset $asset): array
    {
        $size = $asset->presetSize(self::DELIVERY_PRESET) ?? ['width' => $asset->meta['width'] ?? null, 'height' => $asset->meta['height'] ?? null];

        return [
            'url' => $this->url($asset, self::DELIVERY_PRESET),
            'width' => $size['width'],
            'height' => $size['height'],
            'alt' => $asset->data()['alt'] ?? null,
            'credits' => $asset->data()['credits'] ?? null,
        ];
    }

    public function storagePath(Asset $asset): string
    {
        return "organisations/{$asset->organisation_id}/{$asset->container}/{$asset->path}";
    }

    public function presetPath(Asset $asset, string $preset): string
    {
        return "organisations/{$asset->organisation_id}/{$asset->container}/.presets/{$preset}/{$asset->path}";
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validatedData(Organisation $organisation, AssetContainer $container, array $values): array
    {
        $focus = $values['focus'] ?? null;
        unset($values['focus']);
        $errors = [];

        if ($focus !== null && (! is_string($focus) || preg_match(self::FOCUS, $focus) !== 1)) {
            $errors['focus'][] = 'Der Fokuspunkt hat das Format x-y-zoom, etwa 50-50-1.';
        }

        $context = new FieldContext($organisation, $this->sites->default(), $this->catalogs);

        try {
            $data = $this->pipeline->process($values, $this->blueprints->get($container->blueprintKey())->fields, $context);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(array_merge_recursive($errors, $exception->errors()));
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $focus === null ? $data : [...$data, 'focus' => $focus];
    }

    /**
     * @throws ValidationException
     */
    private function assertImage(UploadedFile $file): string
    {
        $extension = self::MIME_TYPES[$file->getMimeType()] ?? null;

        if (! $file->isValid() || $extension === null || @getimagesize($file->getRealPath()) === false) {
            throw ValidationException::withMessages(['file' => ['Erlaubt sind JPEG, PNG, WebP und GIF.']]);
        }

        if ($file->getSize() > config('content.max_upload_kilobytes') * 1024) {
            throw ValidationException::withMessages(['file' => ['Das Bild ist zu groß.']]);
        }

        return $extension;
    }

    /**
     * The local file to store: the upload, or the container's source preset of it.
     */
    private function source(AssetContainer $container, string $upload, string $extension): string
    {
        if ($container->sourcePreset === null) {
            return $upload;
        }

        $target = $this->temporaryFile($extension);
        $this->presets->apply($container->sourcePreset, $upload, $target);

        return $target;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function meta(string $file, ?string $mimeType, array $data): array
    {
        $dimensions = $this->presets->dimensions($file);

        return [
            'size' => filesize($file),
            'last_modified' => now()->getTimestamp(),
            'width' => $dimensions['width'],
            'height' => $dimensions['height'],
            'mime_type' => $mimeType,
            'data' => $data,
            'presets' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function createRow(Organisation $organisation, AssetContainer $container, string $filename, string $extension, array $meta): Asset
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $name = $this->freeFilename($organisation, $container, $filename, $extension);

            try {
                return DB::transaction(fn (): Asset => Asset::query()->create([
                    'organisation_id' => $organisation->getKey(),
                    'container' => $container->handle,
                    'folder' => '',
                    'basename' => $name.'.'.$extension,
                    'filename' => $name,
                    'extension' => $extension,
                    'path' => $name.'.'.$extension,
                    'meta' => $meta,
                    'version' => (string) Str::uuid(),
                ]));
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new RuntimeException('Could not find a free file name for the asset.');
    }

    private function freeFilename(Organisation $organisation, AssetContainer $container, string $filename, string $extension): string
    {
        $taken = Asset::query()
            ->ownedBy($organisation)
            ->where('container', $container->handle)
            ->where('folder', '')
            ->where(fn (Builder $query): Builder => $query->where('basename', $filename.'.'.$extension)->orWhere('basename', 'like', addcslashes($filename, '%_\\').'-%.'.$extension))
            ->pluck('basename')
            ->all();

        $name = $filename;

        for ($number = 1; in_array($name.'.'.$extension, $taken, true); $number++) {
            $name = $filename.'-'.$number;
        }

        return $name;
    }

    /**
     * @throws AssetStorageUnavailable
     */
    private function store(AssetContainer $container, string $path, string $file): void
    {
        $stream = fopen($file, 'r');
        $failure = null;

        try {
            $written = Storage::disk($container->disk)->put($path, $stream);
        } catch (Throwable $exception) {
            $written = false;
            $failure = $exception;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($written === false) {
            throw AssetStorageUnavailable::writing($path, $container->disk, $failure);
        }
    }

    /**
     * Removes what a failed write may have left at a new asset's path. The row still holds the
     * name here, so no other upload can have taken the path meanwhile.
     */
    private function discardPartialFile(AssetContainer $container, string $path): void
    {
        try {
            Storage::disk($container->disk)->delete($path);
        } catch (Throwable) {
        }
    }

    private function deletePresets(Asset $asset): void
    {
        foreach ($this->containers->get($asset->container)->warmPresets as $preset) {
            $this->disk($asset)->delete($this->presetPath($asset, $preset));
        }
    }

    private function disk(Asset $asset): Filesystem
    {
        return Storage::disk($this->containers->get($asset->container)->disk);
    }

    private function temporaryFile(string $extension): string
    {
        return sys_get_temp_dir().'/content-asset-'.Str::random(24).'.'.$extension;
    }

    private function forget(string $source, string|false $upload): void
    {
        if ($source !== $upload) {
            @unlink($source);
        }
    }
}
