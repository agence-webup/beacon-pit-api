<?php

// Conditions of OpenWeather's `weather[0].main`. The panel shows at most ten letters in 64 px, and its font has no
// accent: these stay short, in capitals, without diacritics.
return [
    'conditions' => [
        'THUNDERSTORM' => 'STORM',
        'DRIZZLE' => 'DRIZZLE',
        'RAIN' => 'RAIN',
        'SNOW' => 'SNOW',
        'CLEAR' => 'CLEAR',
        'CLOUDS' => 'CLOUDY',
        'MIST' => 'MIST',
        'FOG' => 'FOG',
        'HAZE' => 'HAZE',
        'SMOKE' => 'SMOKE',
        'DUST' => 'DUST',
        'SAND' => 'SAND',
        'ASH' => 'ASH',
        'SQUALL' => 'SQUALL',
        'TORNADO' => 'TORNADO',
    ],
];
