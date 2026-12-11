<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaterialController extends Controller
{
    public function index()
    {
        $materials = Ingredient::latest()->get();

        return view('admin.materials.index', compact('materials'));
    }

    public function create()
    {
        return view('admin.materials.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:50',
            'cost_per_unit' => 'required|numeric|min:0',
            'stock' => 'required|numeric|min:0',
            'min_stock_alert' => 'required|numeric|min:0',
        ]);

        Ingredient::create($request->all());

        return redirect()->route('materials.index')->with('success', 'Bahan baku berhasil ditambahkan!');
    }

    public function edit(Ingredient $material)
    {
        return view('admin.materials.edit', compact('material'));
    }

    public function update(Request $request, Ingredient $material)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:50',
            'cost_per_unit' => 'required|numeric|min:0',
            'stock' => 'required|numeric|min:0',
            'previous_stock' => 'required|numeric', 'previous_cost' => 'required|numeric',
            'min_stock_alert' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($material, $request) {
            $material = Ingredient::lockForUpdate()->findOrFail($material->id);
            $oldStock = (float) $material->stock;
            $oldUnitPrice = (float) $material->cost_per_unit;

            if ($oldStock !== (float) $request->previous_stock || $oldUnitPrice !== (float) $request->previous_cost) {
                throw ValidationException::withMessages(['stock' => 'Stok atau harga berubah. Muat ulang sebelum menyimpan.']);
            }
            $inputStock = (float) $request->stock;
            $inputPrice = (float) $request->cost_per_unit;

            // Determine added stock quantity
            $addedQty = $inputStock - $oldStock;

            if ($oldStock <= 0 && $inputStock > 0) {
                // First time stock initialisation
                $newUnitPrice = $inputPrice;
            } elseif ($addedQty > 0 && ($oldStock + $addedQty) > 0) {
                // Moving Average Cost Formula: ((Old Qty * Old Price) + (Added Qty * Added Price)) / Total Qty
                $totalQty = $oldStock + $addedQty;
                $newUnitPrice = (($oldStock * $oldUnitPrice) + ($addedQty * $inputPrice)) / $totalQty;
            } else {
                // Stock reduction, adjustment, or info edit -> PRESERVE existing unit price!
                $newUnitPrice = $oldUnitPrice > 0 ? $oldUnitPrice : $inputPrice;
            }

            $material->update([
                'name' => $request->name,
                'unit' => $request->unit,
                'cost_per_unit' => $newUnitPrice,
                'stock' => $inputStock,
                'min_stock_alert' => $request->min_stock_alert,
            ]);

        }, 3);

        return redirect()->route('materials.index')->with('success', 'Bahan baku berhasil diperbarui dengan Moving Average Cost!');
    }

    public function destroy(Ingredient $material)
    {
        if ($material->recipes()->exists() || DB::table('order_stock_movements')->where('ingredient_id', $material->id)->exists()) {
            return back()->withErrors(['stock' => 'Bahan masih dipakai dalam resep atau riwayat transaksi.']);
        }
        $material->delete();

        return redirect()->route('materials.index')->with('success', 'Bahan baku berhasil dihapus!');
    }
}
