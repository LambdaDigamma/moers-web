<?php

return [
    /*
     * The organisations that own content no other organisation owns, by slug. The festival
     * organisation owns the moers festival's events, places, news and livestream; the city
     * organisation owns city-wide content: press and school news, events without a known
     * organiser, radio, parking, waste and trackers. A migration creates both.
     */
    'festival_organisation' => 'moers-festival',

    'city_organisation' => 'mein-moers',
];
