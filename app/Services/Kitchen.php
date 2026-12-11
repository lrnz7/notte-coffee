<?php

namespace App\Services;

use App\Models\CashFlow;
use App\Models\Ingredient;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Kitchen
{
    public function requireSlot(): void
    {
        if (Order::where('status', 'processing')->count() >= config('notte.max_kitchen_queue')) {
            throw ValidationException::withMessages(['status' => 'Antrean dapur penuh.']);
        }
    }

    public function consume(Order $order): void
    {
        foreach ($order->orderItems()->with('menu.recipes')->get() as $item) {
            foreach ($item->menu->recipes as $recipe) {
                $qty = round($recipe->quantity * $item->quantity, 2);
                $updated = Ingredient::whereKey($recipe->ingredient_id)->where('stock', '>=', $qty)->decrement('stock', $qty);
                if (! $updated) {
                    throw ValidationException::withMessages(['stock' => 'Stok bahan tidak cukup. Periksa pesanan sebelum melanjutkan.']);
                }
                DB::table('order_stock_movements')->insert(['order_id' => $order->id, 'ingredient_id' => $recipe->ingredient_id, 'quantity' => $qty]);
            }
        }
    }

    public function transition(Order $order, string $next): void
    {
        DB::transaction(function () use ($order, $next) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $current = $order->status;
            if ($current === $next) {
                return;
            }
            $allowed = [
                'pending' => ['processing', 'cancelled'], 'paid' => ['processing', 'cancelled'],
                'pending_payment' => ['cancelled'], 'waiting_verification' => ['processing', 'cancelled'],
                'processing' => ['completed', 'cancelled'], 'completed' => ['cancelled'], 'cancelled' => [],
            ];
            if (! in_array($next, $allowed[$current] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'Perubahan status tidak diizinkan.']);
            }
            if ($next === 'processing') {
                $this->requireSlot();
                $this->consume($order);
            }
            if ($next === 'cancelled' && in_array($current, ['completed', 'processing'])) {
                $moves = DB::table('order_stock_movements')->where('order_id', $order->id)->whereNull('reversed_at');
                if (! $order->transaction_key && ! $moves->exists()) {
                    throw ValidationException::withMessages(['status' => 'Mutasi stok historis perlu direkonsiliasi sebelum pembatalan.']);
                }
                foreach ($moves->get() as $move) {
                    Ingredient::whereKey($move->ingredient_id)->increment('stock', $move->quantity);
                }
                $moves->update(['reversed_at' => now()]);
            }
            $pos = $order->order_source === 'pos';
            if ($next === 'completed' && ! $pos) {
                $this->journal($order, 'inflow', 'Penjualan');
            }
            if ($next === 'cancelled' && ($current === 'completed' || ($pos && $current === 'processing'))) {
                $this->journal($order, 'outflow', 'Refund');
            }
            $order->update(['status' => $next]);
        }, 3);
    }

    public function journal(Order $order, string $type, string $category): void
    {
        $entry = new CashFlow(['type' => $type, 'category' => $category, 'amount' => $order->total_amount, 'description' => $order->invoice_number]);
        if ($type === 'inflow' && $order->sold_at) {
            $entry->created_at = $order->sold_at;
        }
        $entry->save();
    }
}
