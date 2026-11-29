<?php

// Conditions of OpenWeather's `weather[0].main`. The panel shows at most ten letters in 64 px, and its font has no
// accent: these stay short, in capitals, without diacritics.
return [
    'conditions' => [
        'THUNDERSTORM' => 'TEMPORALE',
        'DRIZZLE' => 'PIOVIGGINE',
        'RAIN' => 'PIOGGIA',
        'SNOW' => 'NEVE',
        'CLEAR' => 'SERENO',
        'CLOUDS' => 'NUVOLOSO',
        'MIST' => 'FOSCHIA',
        'FOG' => 'NEBBIA',
        'HAZE' => 'CALIGINE',
        'SMOKE' => 'FUMO',
        'DUST' => 'POLVERE',
        'SAND' => 'SABBIA',
        'ASH' => 'CENERE',
        'SQUALL' => 'RAFFICA',
        'TORNADO' => 'TORNADO',
    ],
];
