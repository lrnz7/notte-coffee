<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // A previous release read recipes against two ledgers. Ambiguous rows
        // require a human mapping before any schema or balance is changed.
        foreach (['materials', 'ingredients'] as $table) {
            // Select only the identity columns so ONLY_FULL_GROUP_BY accepts both checks.
            if (DB::table($table)
                ->select('name', 'unit')
                ->groupBy('name', 'unit')
                ->havingRaw('COUNT(*) > 1')
                ->exists()) {
                throw new RuntimeException('Identitas bahan ganda pada '.$table.'. Rekonsiliasi sebelum migrasi.');
            }
        }
        $orphans = DB::table('recipes as r')->leftJoin('ingredients as i', 'i.id', '=', 'r.ingredient_id')
            ->whereNull('i.id')->distinct()->pluck('r.ingredient_id');
        $orphanRows = [];
        foreach ($orphans as $id) {
            $orphanRows[$id] = DB::table('recipes')->where('ingredient_id', $id)->pluck('id');
            if (! DB::table('materials')->where('id', $id)->exists()) {
                throw new RuntimeException('Bahan resep lama tidak ditemukan. Rekonsiliasi sebelum migrasi.');
            }
        }
        $ambiguous = DB::table('recipes as r')->join('ingredients as i', 'i.id', '=', 'r.ingredient_id')
            ->join('materials as m', 'm.id', '=', 'r.ingredient_id')
            ->where(fn ($q) => $q->whereColumn('i.name', '<>', 'm.name')->orWhereColumn('i.unit', '<>', 'm.unit'))->exists();
        if ($ambiguous) {
            throw new RuntimeException('Identitas bahan berbeda antara resep dan ledger lama. Rekonsiliasi sebelum migrasi.');
        }

        Schema::create('cashier_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->string('transaction_key')->nullable()->unique();
            $t->string('guest_token')->nullable()->unique();
            $t->string('order_channel')->nullable()->index();
            $t->foreignId('shift_id')->nullable()->constrained('cashier_shifts');
            $t->timestamp('sold_at')->nullable();
            $t->timestamp('synced_at')->nullable();
        });
        DB::table('orders')->whereNull('user_id')
            ->where(fn ($q) => $q->whereIn('order_source', ['online', 'online_web', 'web'])->orWhere('invoice_number', 'like', 'INV-ONLINE-%'))
            ->chunkById(100, function ($orders) {
                foreach ($orders as $order) {
                    DB::table('orders')->where('id', $order->id)->update(['guest_token' => Str::random(64)]);
                }
            });
        Schema::table('order_items', function (Blueprint $t) {
            $t->string('ice_level')->nullable();
            $t->string('sugar_level')->nullable();
        });
        Schema::table('ingredients', fn (Blueprint $t) => $t->decimal('min_stock_alert', 12, 2)->default(0));
        // Match the legacy stock ledger by identity, never by coincidental row ID.
        foreach (DB::table('materials')->orderBy('id')->cursor() as $material) {
            $matches = DB::table('ingredients')->where('name', $material->name)->where('unit', $material->unit);
            if ((clone $matches)->count() > 1) {
                throw new RuntimeException('Identitas bahan ganda. Rekonsiliasi bahan sebelum migrasi.');
            }
            DB::table('ingredients')->updateOrInsert(['name' => $material->name, 'unit' => $material->unit], [
                'stock' => $material->stock_quantity, 'cost_per_unit' => $material->unit_price, 'min_stock_alert' => $material->min_stock_alert,
            ]);
        }
        foreach ($orphans as $id) {
            $legacy = DB::table('materials')->find($id);
            $ingredientId = DB::table('ingredients')->where('name', $legacy->name)->where('unit', $legacy->unit)->value('id');
            DB::table('recipes')->whereIn('id', $orphanRows[$id])->update(['ingredient_id' => $ingredientId]);
        }
        Schema::create('order_stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->foreignId('ingredient_id')->constrained();
            $t->decimal('quantity', 14, 2);
            $t->timestamp('reversed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_stock_movements');
        Schema::table('ingredients', fn (Blueprint $t) => $t->dropColumn('min_stock_alert'));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn(['ice_level', 'sugar_level']));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropUnique(['transaction_key']);
            $t->dropUnique(['guest_token']);
            $t->dropIndex(['order_channel']);
            $t->dropConstrainedForeignId('shift_id');
            $t->dropColumn(['transaction_key', 'guest_token', 'order_channel', 'sold_at', 'synced_at']);
        });
        Schema::dropIfExists('cashier_shifts');
    }
};
