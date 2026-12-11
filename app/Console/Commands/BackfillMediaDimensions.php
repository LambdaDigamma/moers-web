<?php

namespace App\Console\Commands;

use App\Listeners\StoreMediaDimensions;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Spatie\MediaLibrary\Conversions\Conversion;
use Spatie\MediaLibrary\Conversions\ConversionCollection;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\Conversions\ImageGenerators\ImageGeneratorFactory;
use Throwable;

/**
 * Gives pictures added before App\Listeners\StoreMediaDimensions existed what newer ones get on
 * upload: the stored size of the original, the phone conversion where their model registers
 * one, and the stored size of that conversion.
 */
class BackfillMediaDimensions extends Command
{
    private const string VECTOR_MIME_TYPE = 'image/svg+xml';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'media:backfill-dimensions {--chunk=100 : How many media are loaded at once}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Store the missing pixel sizes of pictures and generate their missing phone conversions.';

    /**
     * Execute the console command.
     */
    public function handle(StoreMediaDimensions $dimensions, FileManipulator $fileManipulator): int
    {
        $counts = ['updated' => 0, 'unchanged' => 0, 'failed' => 0];

        Media::query()
            ->where('mime_type', 'like', 'image/%')
            ->where('mime_type', '!=', self::VECTOR_MIME_TYPE)
            ->chunkById(max(1, (int) $this->option('chunk')), function (Collection $chunk) use (&$counts, $dimensions, $fileManipulator): void {
                foreach ($chunk as $media) {
                    try {
                        $problems = $this->backfill($media, $dimensions, $fileManipulator);
                    } catch (Throwable $exception) {
                        report($exception);
                        $problems = [$exception->getMessage()];
                    }

                    foreach ($problems ?? [] as $problem) {
                        $this->components->error("Media {$media->getKey()} ({$media->file_name}): {$problem}");
                    }

                    $counts[match (true) {
                        $problems === null => 'unchanged',
                        $problems === [] => 'updated',
                        default => 'failed',
                    }]++;
                }
            });

        $this->components->info("Pictures updated: {$counts['updated']}, already complete: {$counts['unchanged']}, failed: {$counts['failed']}.");

        return $counts['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<string>|null the problems met, or null when nothing had to be done
     */
    private function backfill(Media $media, StoreMediaDimensions $dimensions, FileManipulator $fileManipulator): ?array
    {
        $needsOriginalSize = ! $this->hasSize($media->custom_properties);
        $phoneConversions = $media->hasGeneratedConversion(Media::PHONE_CONVERSION)
            ? null
            : $this->phoneConversionsOf($media);
        $needsPhoneConversion = $phoneConversions !== null && $phoneConversions->isNotEmpty();
        $needsPhoneSize = $media->hasGeneratedConversion(Media::PHONE_CONVERSION)
            && ! $this->hasSize($media->getCustomProperty(Media::PHONE_CONVERSION));

        if (! $needsOriginalSize && ! $needsPhoneConversion && ! $needsPhoneSize) {
            return null;
        }

        $problems = [];

        if ($needsOriginalSize && ! $dimensions->storeSizeOfOriginal($media)) {
            $problems[] = 'the original could not be measured';
        }

        if ($needsPhoneConversion) {
            /*
             * Generated right here instead of on the queue, so the report of this run is final.
             * Completing the conversion makes the listener store its size.
             */
            $fileManipulator->performConversions($phoneConversions, $media->refresh());

            if (! $media->refresh()->hasGeneratedConversion(Media::PHONE_CONVERSION)) {
                $problems[] = 'the phone conversion could not be generated';
            }
        }

        $media->refresh();

        if ($media->hasGeneratedConversion(Media::PHONE_CONVERSION)
            && ! $this->hasSize($media->getCustomProperty(Media::PHONE_CONVERSION))
            && ! $dimensions->storeSizeOfPhoneConversion($media)) {
            $problems[] = 'the phone conversion could not be measured';
        }

        return $problems;
    }

    /**
     * The phone conversion the model of the media registers for its collection, if any; none for
     * a kind of picture the media library cannot convert.
     */
    private function phoneConversionsOf(Media $media): ConversionCollection
    {
        if (ImageGeneratorFactory::forMedia($media) === null) {
            return new ConversionCollection;
        }

        return ConversionCollection::createForMedia($media)->filter(
            fn (Conversion $conversion): bool => $conversion->getName() === Media::PHONE_CONVERSION
                && $conversion->shouldBePerformedOn($media->collection_name),
        );
    }

    private function hasSize(mixed $properties): bool
    {
        return is_array($properties) && isset($properties['width'], $properties['height']);
    }
}
