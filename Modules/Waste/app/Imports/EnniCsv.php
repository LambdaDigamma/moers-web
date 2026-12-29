<?php

namespace Modules\Waste\Imports;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Read the ENNI export as text. House number ranges must never become spreadsheet dates. */
final readonly class EnniCsv
{
    public function __construct(private ?string $directory = null) {}

    /**
     * @param  list<string>  $required
     * @return Generator<int, array<string, string>>
     */
    public function rows(string $file, array $required): Generator
    {
        $stream = $this->open($file);

        try {
            $header = fgetcsv($stream, escape: '');
            if (! $header || $header === [null]) {
                throw new RuntimeException("{$file}: empty CSV.");
            }

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            if (array_diff($required, $header) || count($header) !== count(array_unique($header))) {
                throw new RuntimeException("{$file}: missing or duplicate columns.");
            }

            $line = 1;
            while (($fields = fgetcsv($stream, escape: '')) !== false) {
                $line++;
                if ($fields === [null]) {
                    continue;
                }

                if (count($fields) !== count($header) || ! mb_check_encoding($fields, 'UTF-8')) {
                    throw new RuntimeException("{$file}: invalid CSV row {$line}.");
                }

                yield $line => array_combine($header, $fields);
            }

            if (! feof($stream)) {
                throw new RuntimeException("{$file}: incomplete download.");
            }
        } finally {
            fclose($stream);
        }
    }

    /** @return resource */
    private function open(string $file)
    {
        if ($this->directory !== null) {
            $path = rtrim($this->directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$file;

            if (! is_file($path) || ! is_readable($path) || ! ($stream = fopen($path, 'rb'))) {
                throw new RuntimeException("{$file}: cannot read local file.");
            }

            return $stream;
        }

        $base = rtrim((string) config('waste.enni_url'), '/');
        if (! str_starts_with($base, 'https://abfallkalender.enni.de/opendata/')) {
            throw new RuntimeException('Set ENNI_WASTE_URL to the ENNI Open Data directory or use --directory.');
        }

        try {
            $response = Http::accept('text/csv')
                ->withoutRedirecting()
                ->connectTimeout(10)
                ->timeout(90)
                ->get("{$base}/{$file}");
        } catch (ConnectionException) {
            throw new RuntimeException("{$file}: cannot connect to ENNI.");
        }

        if (! $response->ok()) {
            throw new RuntimeException("{$file}: ENNI returned HTTP {$response->status()}.");
        }

        return $response->resource();
    }
}
