<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Варианты изображений витрины
    |--------------------------------------------------------------------------
    |
    | path в PRD_product_images остаётся оригиналом (Filament / focus / large).
    | thumb и medium пишутся в path_thumb / path_medium отдельными WebP-файлами.
    |
    */

    'image_variants' => [
        'thumb' => [
            'width' => 240,
            'suffix' => '_w240',
        ],
        'medium' => [
            'width' => 640,
            'suffix' => '_w640',
        ],
        'large' => [
            'width' => 1200,
        ],
        'format' => 'webp',
        'quality' => 65,
    ],

];
