<?php

namespace Modules\Fuel\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Fuel\Models\FuelReading;
use RuntimeException;

class TankerkoenigClient
{
    public function __construct(private readonly MoersBoundary $boundary) {}

    /** @return array<string, array> Indexed by Tankerkönig ID. Prices are milli-euro per litre. */
    public function stations(): array
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout(8)
                ->withoutRedirecting()
                ->get('https://creativecommons.tankerkoenig.de/json/list.php', [
                    'lat' => 51.4516,
                    'lng' => 6.6261,
                    'rad' => 10,
                    'type' => 'all',
                    'sort' => 'dist',
                    'apikey' => config('services.tankerkoenig.key'),
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Tankerkönig ist nicht erreichbar.');
        }

        $data = $response->json();
        if (! $response->successful() || ($data['ok'] ?? null) !== true || ! is_array($data['stations'] ?? null)) {
            $message = is_string($data['message'] ?? null) ? $data['message'] : '';
            if (in_array($response->status(), [401, 403], true) ||
                preg_match('/gesperrt|deaktiviert|ungültig|invalid (?:api.?|)key|blocked|disabled/i', $message)) {
                throw new RuntimeException('Tankerkönig hat den Zugang abgelehnt.', 403);
            }

            throw new RuntimeException('Tankerkönig hat keine gültigen Preise geliefert.', $response->status());
        }

        $stations = [];
        foreach ($data['stations'] as $entry) {
            if (! is_array($entry) || ! Str::isUuid($entry['id'] ?? '') || ! is_numeric($entry['lat'] ?? null)
                || ! is_numeric($entry['lng'] ?? null) || ! is_bool($entry['isOpen'] ?? null)) {
                continue;
            }

            $entry = array_filter($entry, is_scalar(...));
            $id = strtolower($entry['id']);
            $stations[$id] = [
                'id' => $id,
                'name' => trim($entry['name'] ?? '') ?: (trim($entry['brand'] ?? '') ?: 'Tankstelle'),
                'brand' => trim($entry['brand'] ?? '') ?: null,
                'street' => trim($entry['street'] ?? ''),
                'house_number' => trim((string) ($entry['houseNumber'] ?? '')) ?: null,
                'post_code' => (string) ($entry['postCode'] ?? ''),
                'city' => trim($entry['place'] ?? 'Moers'),
                'latitude' => (float) $entry['lat'],
                'longitude' => (float) $entry['lng'],
                'is_open' => $entry['isOpen'],
            ];
            foreach (FuelReading::GRADES as $grade) {
                $stations[$id][$grade] = FuelReading::milliEuro($entry[$grade] ?? null);
            }
        }

        $stations = $this->boundary->withinCity($stations);
        if (empty($stations)) {
            throw new RuntimeException('Keine Tankstellen für Moers empfangen.');
        }

        return $stations;
    }
}
