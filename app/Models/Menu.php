<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    use HasFactory;

    public function getFallbackUrlAttribute(): string
    {
        $slug = match ($this->category) {
            '1 Liter' => '1-liter',
            'Non-Coffee' => 'non-coffee',
            'Food' => 'food',
            'Dessert' => 'dessert',
            default => 'coffee',
        };

        return asset("images/menus/placeholders/{$slug}.jpg");
    }

    public function getImageUrlAttribute(): string
    {
        // Upload lama bisa menyimpan host Laragon. Hanya gunakan path lokal agar tetap valid saat host berubah.
        $path = parse_url($this->image ?? '', PHP_URL_PATH);
        if (is_string($path) && preg_match('~^/?(?:images|storage)/menus/[\w.-]+\.(?:jpe?g|png|webp)$~iD', $path)
            && is_file(public_path(ltrim($path, '/')))) {
            return asset(ltrim($path, '/'));
        }

        return $this->fallback_url;
    }

    protected $fillable = [
        'name',
        'category',
        'description',
        'selling_price',
        'image',
        'is_active',
    ];

    // Relasi ke tabel recipes
    public function recipes()
    {
        return $this->hasMany(Recipe::class);
    }

    // Pakai belongsToMany biar sinkron sama MenuController, HANYA panggil kolom 'quantity'
    public function materials()
    {
        return $this->belongsToMany(Ingredient::class, 'recipes', 'menu_id', 'ingredient_id')
                    ->withPivot('quantity');
    }

    // OTOMATIS HITUNG HPP BERDASARKAN BAHAN BAKU (MATERIAL)
    public function getCalculatedHppAttribute()
    {
        $totalHpp = 0;
        foreach ($this->recipes as $recipe) {
            if ($recipe->material) {
                $qty = $recipe->quantity ?? 0;
                $totalHpp += ($qty * $recipe->material->cost_per_unit);
            }
        }
        
        return $totalHpp > 0 ? $totalHpp : ($this->selling_price * 0.4);
    }
}
