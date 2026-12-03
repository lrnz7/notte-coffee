<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'invoice_number', 'customer_name', 'customer_phone', 
        'shipping_address', 'order_type', 'payment_method', 'status', 
        'total_amount', 'total_cogs', 'discount_amount', 'gross_profit',
        'total_hpp', 'order_source', 'payment_proof', 'checkout_key'
    ];

    public function paymentProofResponse()
    {
        $filename = $this->payment_proof;
        abort_unless($filename && basename($filename) === $filename, 404);

        $disk = Storage::disk('local');
        $path = 'payment_proofs/'.$filename;
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}