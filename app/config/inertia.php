<?php

/**
 * Solo sobrescribimos lo de testing: el resto usa los valores por defecto del paquete.
 */
return [

    'testing' => [
        // En los tests, assertInertia() revisa que la página React exista.
        // El starter kit usa resources/js/pages (minúscula), no js/Pages.
        'ensure_pages_exist' => true,
        'page_paths' => [
            resource_path('js/pages'),
        ],
        'page_extensions' => ['js', 'jsx', 'ts', 'tsx'],
    ],

];
