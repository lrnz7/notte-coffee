<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Storage;

class PaymentProof
{
    public static function response(Order $order)
    {
        abort_unless($order->payment_proof, 404);
        $disk = Storage::disk('local');
        $path = 'payment_proofs/'.basename($order->payment_proof);
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
