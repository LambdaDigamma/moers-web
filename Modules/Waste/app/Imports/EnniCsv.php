<?php

namespace Modules\Waste\Imports;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Read the ENNI export as text. House number ranges must never become spreadsheet dates. */
final readonly class EnniCsv
{
    private string $baseUrl;

    public function __construct(private ?string $directory = null)
    {
        $url = config('waste.enni_url');
        $path = config('waste.enni_url_file');
        if ($directory === null && filled($path)) {
            if (! is_file($path) || ! is_readable($path)) {
                throw new RuntimeException('Cannot read ENNI_WASTE_URL_FILE.');
            }

            $url = trim(file_get_contents($path));
        }

        $this->baseUrl = rtrim((string) $url, '/');
    }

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

        if (! str_starts_with($this->baseUrl, 'https://abfallkalender.enni.de/opendata/')) {
            throw new RuntimeException('Set ENNI_WASTE_URL or ENNI_WASTE_URL_FILE to use the ENNI Open Data directory, or use --directory.');
        }

        try {
            $response = Http::accept('text/csv')
                ->withoutRedirecting()
                ->connectTimeout(10)
                ->timeout(90)
                ->get("{$this->baseUrl}/{$file}");
        } catch (ConnectionException) {
            throw new RuntimeException("{$file}: cannot connect to ENNI.");
        }

        if (! $response->ok()) {
            throw new RuntimeException("{$file}: ENNI returned HTTP {$response->status()}.");
        }

        return $response->resource();
    }
}
