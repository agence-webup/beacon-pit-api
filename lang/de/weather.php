<?php

// Conditions of OpenWeather's `weather[0].main`. The panel shows at most ten letters in 64 px, and its font has no
// accent: these stay short, in capitals, without diacritics.
return [
    'conditions' => [
        'THUNDERSTORM' => 'GEWITTER',
        'DRIZZLE' => 'NIESELN',
        'RAIN' => 'REGEN',
        'SNOW' => 'SCHNEE',
        'CLEAR' => 'KLAR',
        'CLOUDS' => 'BEWOELKT',
        'MIST' => 'DUNST',
        'FOG' => 'NEBEL',
        'HAZE' => 'DIESIG',
        'SMOKE' => 'RAUCH',
        'DUST' => 'STAUB',
        'SAND' => 'SAND',
        'ASH' => 'ASCHE',
        'SQUALL' => 'BOEN',
        'TORNADO' => 'TORNADO',
    ],
];
