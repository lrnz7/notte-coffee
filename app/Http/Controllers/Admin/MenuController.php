<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\Menu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MenuController extends Controller
{
    public function index()
    {
        // FIX: Load relasi recipes.ingredient supaya nama bahan langsung ketarik di view
        $menus = Menu::with(['recipes.material', 'recipes.ingredient'])->latest()->get();

        return view('admin.menus.index', compact('menus'));
    }

    public function create()
    {
        $materials = Ingredient::all();

        return view('admin.menus.create', compact('materials'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'selling_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048', // Max 2MB
            'materials' => 'required|array|min:1',
            'materials.*' => 'required|distinct|exists:ingredients,id',
            'amounts' => 'required|array|min:1',
            'amounts.*' => 'required|numeric|gt:0',
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('menus', 'public');
        }

        DB::transaction(function () use ($request, $imagePath) {
            $menu = Menu::create([
                'name' => $request->name,
                'category' => $request->category,
                'selling_price' => $request->selling_price,
                'description' => $request->description,
                'image' => $imagePath ? Storage::url($imagePath) : null,
                'is_active' => true,
            ]);

            $menu->materials()->sync($this->recipeRows($request));
        }, 3);

        return redirect()->route('menus.index')->with('success', 'Menu dan resep HPP berhasil ditambahkan!');
    }

    public function edit(Menu $menu)
    {
        $menu->load('materials');
        $materials = Ingredient::all();

        return view('admin.menus.edit', compact('menu', 'materials'));
    }

    public function update(Request $request, Menu $menu)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'selling_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'materials' => 'required|array|min:1',
            'materials.*' => 'required|distinct|exists:ingredients,id',
            'amounts' => 'required|array|min:1',
            'amounts.*' => 'required|numeric|gt:0',
        ]);

        $oldImage = $menu->image;
        $imageUrl = $oldImage;

        if ($request->hasFile('image')) {

            $newPath = $request->file('image')->store('menus', 'public');
            $imageUrl = Storage::url($newPath);
        }

        DB::transaction(function () use ($menu, $request, $imageUrl) {
            $menu->update([
                'name' => $request->name,
                'category' => $request->category,
                'selling_price' => $request->selling_price,
                'description' => $request->description,
                'image' => $imageUrl,
            ]);

            $menu->materials()->sync($this->recipeRows($request));
        }, 3);

        if ($oldImage && $oldImage !== $imageUrl && str_starts_with($oldImage, '/storage/')) {
            Storage::disk('public')->delete(substr($oldImage, 9));
        }

        return redirect()->route('menus.index')->with('success', 'Menu dan resep berhasil diperbarui!');
    }

    private function recipeRows(Request $request): array
    {
        if (array_keys($request->materials) !== array_keys($request->amounts)) {
            throw ValidationException::withMessages(['materials' => 'Setiap bahan memerlukan takaran.']);
        }
        $rows = [];
        foreach ($request->materials as $index => $id) {
            $rows[$id] = ['quantity' => $request->amounts[$index]];
        }

        return $rows;
    }

    public function destroy(Menu $menu)
    {
        if ($menu->image && str_contains($menu->image, '/storage/')) {
            $oldPath = str_replace('/storage/', '', $menu->image);
            Storage::disk('public')->delete($oldPath);
        }

        $menu->delete();

        return redirect()->route('menus.index')->with('success', 'Menu berhasil dihapus!');
    }
}
