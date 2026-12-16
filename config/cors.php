<?php

/*
| L'interface est servie par la même origine que l'API : aucune requête
| cross-origin n'est légitime. CORS reste donc désactivé (aucun chemin), ce qui
| fait échouer toute requête préalable venant d'un autre site.
*/

return [
    'paths' => [],
    'allowed_methods' => [],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => [],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
