<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Maximum Kitchen Queue Limit
    |--------------------------------------------------------------------------
    | Batas maksimal pesanan dalam status 'processing' di dapur secara bersamaan.
    */
    'outlet_latitude' => -6.31971,
    'outlet_longitude' => 106.92484,
    'max_kitchen_queue' => (int) env('MAX_KITCHEN_QUEUE', 5),
];
