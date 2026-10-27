<?php

// Conditions of OpenWeather's `weather[0].main`. The panel shows at most ten letters in 64 px, and its font has no
// accent: these stay short, in capitals, without diacritics.
return [
    'conditions' => [
        'THUNDERSTORM' => 'TORMENTA',
        'DRIZZLE' => 'LLOVIZNA',
        'RAIN' => 'LLUVIA',
        'SNOW' => 'NIEVE',
        'CLEAR' => 'DESPEJADO',
        'CLOUDS' => 'NUBLADO',
        'MIST' => 'BRUMA',
        'FOG' => 'NIEBLA',
        'HAZE' => 'CALIMA',
        'SMOKE' => 'HUMO',
        'DUST' => 'POLVO',
        'SAND' => 'ARENA',
        'ASH' => 'CENIZAS',
        'SQUALL' => 'RACHAS',
        'TORNADO' => 'TORNADO',
    ],
];
