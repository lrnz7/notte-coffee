<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    use HasFactory;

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
        return $this->belongsToMany(Material::class, 'recipes', 'menu_id', 'ingredient_id')
                    ->withPivot('quantity');
    }

    public function getCalculatedHppAttribute()
    {
        // Menu tanpa resep tetap memakai estimasi lama; resep dengan biaya nol tetap bernilai nol.
        if ($this->recipes->isEmpty()) {
            return $this->selling_price * 0.4;
        }

        return $this->recipes->sum(fn (Recipe $recipe) => $recipe->quantity * $recipe->ingredient->cost_per_unit);
    }
}
