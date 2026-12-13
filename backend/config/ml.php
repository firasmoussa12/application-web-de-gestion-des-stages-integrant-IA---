<?php

use App\Core\Env;

// Microservice Python de Deep Learning (mlservice/, TensorFlow / Keras).
// Il ne reçoit que les 3 critères numériques de compatibilité : aucun CV, aucun nom.
return [
    'url' => Env::get('ML_SERVICE_URL', 'http://127.0.0.1:5000'),
    'token' => Env::get('ML_SERVICE_TOKEN', ''),
    'timeout' => Env::int('ML_SERVICE_TIMEOUT', 15),
];
