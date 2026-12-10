<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Hinweise zu Datenquellen
    |--------------------------------------------------------------------------
    |
    | Die Texte für App\Support\DataSource. Eine Quelle ohne eigenen Eintrag
    | unter "sources" bekommt die Texte aus "default". Platzhalter: :name,
    | :date und :time der letzten Lieferung.
    |
    */

    'default' => [
        'outdated' => [
            'title' => 'Keine aktuellen Daten',
            'message' => 'Die Quelle „:name“ liefert seit dem :date um :time Uhr keine aktuellen Daten. Nur ihr Betreiber kann den Fehler beheben.',
        ],
    ],

    'sources' => [
        'moers-parkleitsystem' => [
            'outdated' => [
                'title' => 'Keine aktuellen Parkdaten',
                'message' => 'Das Parkleitsystem der Stadt Moers liefert seit dem :date um :time Uhr keine aktuellen Belegungsdaten. Die Daten kommen direkt von der Stadt, deshalb kann nur sie den Fehler beheben.',
            ],
        ],
    ],

];
