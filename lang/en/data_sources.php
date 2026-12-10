<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Data Source Notices
    |--------------------------------------------------------------------------
    |
    | The texts for App\Support\DataSource. A source without its own entry
    | under "sources" gets the texts from "default". Placeholders: :name,
    | and the :date and :time of the last delivery.
    |
    */

    'default' => [
        'outdated' => [
            'title' => 'No current data',
            'message' => 'The source “:name” has not delivered current data since :date at :time. Only its operator can fix this.',
        ],
    ],

    'sources' => [
        'moers-parkleitsystem' => [
            'outdated' => [
                'title' => 'No current parking data',
                'message' => 'The parking guidance system of the city of Moers has not delivered current occupancy since :date at :time. The data comes straight from the city, so only the city can fix this.',
            ],
        ],
    ],

];
