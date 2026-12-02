<?php

namespace Modules\News\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Post;
use XMLParser;

class ImportAdolfinumNews extends Command
{
    protected $signature = 'news:load-adolfinum';

    protected $description = 'Loads and updates Adolfinum news';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $xml = XMLParser::load('https://adolfinum.de/share/aktuelles.xml');

        $data = $xml->parse([
            'page' => ['uses' => 'channel.atom:link[::rel="next"]'],
            'items' => ['uses' => 'channel.item[title,link,description,guid,pubDate,enclosure::url,enclosure::type]'],
        ]);

        $items = collect($data['items'])->recursive();

        $city = Organisation::city();

        $items->each(function ($item, $key) use ($city) {
            Post::query()
                ->withNotPublished()
                ->updateOrCreate([
                    'guid' => $item->get('guid'),
                ], [
                    'title' => $item->get('title'),
                    'external_href' => $item->get('link'),
                    'published_at' => Carbon::parse($item->get('pubDate')),
                    'organisation_id' => $city->id,
                ]);
        });

        return 0;
    }
}
