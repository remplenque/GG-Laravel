<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    // Go Gym: solo la API REST se pide desde otros orígenes (la app web en
    // React vive en otro dominio). La API usa tokens Bearer, no cookies, así
    // que permitir otros orígenes no expone la sesión de nadie: sin el token
    // no se puede hacer nada. CORS_ORIGENES restringe la lista si se quiere
    // (separada por comas, p. ej. "https://app.gogym.cl,http://localhost:5173").
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => explode(',', env('CORS_ORIGENES', '*')),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    // El navegador recuerda la respuesta del "preflight" un día.
    'max_age' => 86400,

    'supports_credentials' => false,

];
