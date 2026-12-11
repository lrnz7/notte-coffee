<?php

return [
    'channel_labels' => ['pos'=>'Kasir','web'=>'Toko online','online'=>'Toko online','online_web'=>'Toko online','gofood'=>'GoFood','grabfood'=>'GrabFood','shopeefood'=>'ShopeeFood','tfest_2026'=>'TFEST 2026'],
    'latitude' => -6.31971,
    'longitude' => 106.92484,
    /*
    |--------------------------------------------------------------------------
    | Maximum Kitchen Queue Limit
    |--------------------------------------------------------------------------
    | Batas maksimal pesanan dalam status 'processing' di dapur secara bersamaan.
    */
    'max_kitchen_queue' => (int) env('MAX_KITCHEN_QUEUE', 5),
];
