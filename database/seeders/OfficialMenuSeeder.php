<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Menu;
use Illuminate\Support\Facades\Schema;

class OfficialMenuSeeder extends Seeder
{
    public function run()
    {
        if (!app()->environment(['local','testing']) || \App\Models\Order::exists()) {
            throw new \RuntimeException('Seeder katalog hanya dapat dijalankan pada lingkungan pengembangan tanpa transaksi.');
        }
        Schema::withoutForeignKeyConstraints(function () {
        \App\Models\Recipe::truncate();
        Menu::truncate();
        });

        $menus = [
            // ==========================================
            // COFFEE CUPS
            // ==========================================
            [
                'name' => 'NOTTE Signature Subuh',
                'category' => 'Coffee',
                'description' => 'Smooth Palm Sugar Latte. (Secret Prep: 22g Arabica Blend, 160ml Premium Milk, 25ml Organic Aren).',
                'selling_price' => 20000,
                'image' => '/images/menus/notte-signature-subuh.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Butterscotch Sea Salt',
                'category' => 'Coffee',
                'description' => 'Sweet, buttery, with a touch of sea salt. (Secret Prep: 22g Espresso, 120ml Milk Base, 20ml Butterscotch, 30ml Heavy Cream Foam).',
                'selling_price' => 23000,
                'image' => '/images/menus/butterscotch-sea-salt.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Caramel Macchiato',
                'category' => 'Coffee',
                'description' => 'Espresso meets sweet caramel. (Secret Prep: 22g Espresso, 150ml Milk Base, 15ml Vanilla, 15ml Thick Caramel).',
                'selling_price' => 23000,
                'image' => '/images/menus/caramel-macchiato.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Mont Blanc',
                'category' => 'Coffee',
                'description' => 'Bold & Refreshing Orange Coffee. (Secret Prep: 30ml Espresso, 40ml Valencia Orange, 20ml French Vanilla, Cream Foam).',
                'selling_price' => 23000,
                'image' => '/images/menus/mont-blanc.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Iced Roasted Cappuccino',
                'category' => 'Coffee',
                'description' => 'Roasted espresso and cold milk. (Secret Prep: 22g Espresso, 110ml Milk Base, 25ml Heavy Creamer).',
                'selling_price' => 20000,
                'image' => '/images/menus/iced-roasted-cappuccino.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Americano',
                'category' => 'Coffee',
                'description' => 'Pure, bold, and refreshing. (Secret Prep: 22g Espresso Yield 40ml, 120ml Filtered Water).',
                'selling_price' => 20000,
                'image' => '/images/menus/americano.jpg',
                'is_active' => true,
            ],

            // ==========================================
            // BOTTLED 1 LITER
            // ==========================================
            [
                'name' => 'NOTTE Subuh 1L',
                'category' => '1 Liter',
                'description' => 'Good Coffee, By The Liter. Smooth & sweet Palm Sugar Latte for sharing.',
                'selling_price' => 75000,
                'image' => '/images/menus/notte-subuh-1l.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Butterscotch Sea Salt 1L',
                'category' => '1 Liter',
                'description' => 'Sweet, buttery, creamy, with a touch of sea salt in a 1-liter bottle.',
                'selling_price' => 85000,
                'image' => '/images/menus/butterscotch-sea-salt-1l.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Caramel Macchiato 1L',
                'category' => '1 Liter',
                'description' => 'Espresso mantap berpadu harmonis dengan manisnya karamel 1000ml.',
                'selling_price' => 85000,
                'image' => '/images/menus/caramel-macchiato-1l.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Americano 1L',
                'category' => '1 Liter',
                'description' => 'Simple black coffee. Cold, bold, and ready in your fridge.',
                'selling_price' => 65000,
                'image' => '/images/menus/americano-1l.jpg',
                'is_active' => true,
            ],

            // ==========================================
            // NON-COFFEE
            // ==========================================
            [
                'name' => 'Thai Tea',
                'category' => 'Non-Coffee',
                'description' => 'Authentic Thai Tea blend with creamy condensed milk.',
                'selling_price' => 15000,
                'image' => '/images/menus/thai-tea.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Thai Green Tea',
                'category' => 'Non-Coffee',
                'description' => 'Premium Thai Green Tea, sweet and refreshing.',
                'selling_price' => 15000,
                'image' => '/images/menus/thai-green-tea.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Pure Cocoa',
                'category' => 'Non-Coffee',
                'description' => 'Rich and thick iced dark chocolate.',
                'selling_price' => 15000,
                'image' => '/images/menus/pure-cocoa.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Mineral Water',
                'category' => 'Non-Coffee',
                'description' => 'Air mineral tidak dingin yaa!!!', // Mengikuti preferensi lu yang gak suka air dingin
                'selling_price' => 5000,
                'image' => '/images/menus/mineral-water.jpg',
                'is_active' => true,
            ],

            // ==========================================
            // FOOD
            // ==========================================
            [
                'name' => 'Kentang Goreng',
                'category' => 'Food',
                'description' => 'Crispy straight-cut french fries with savory seasoning.',
                'selling_price' => 15000,
                'image' => '/images/menus/kentang-goreng.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Indomie Polos',
                'category' => 'Food',
                'description' => 'Comfort food andalan. Indomie goreng original.',
                'selling_price' => 8000,
                'image' => '/images/menus/indomie-polos.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Indomie Telur',
                'category' => 'Food',
                'description' => 'Indomie goreng dengan tambahan telur mata sapi.',
                'selling_price' => 12000,
                'image' => '/images/menus/indomie-telur.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Indomie Double Polos',
                'category' => 'Food',
                'description' => 'Porsi kuli. Dua bungkus Indomie goreng original.',
                'selling_price' => 15000,
                'image' => '/images/menus/indomie-double-polos.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Mie Nyemek',
                'category' => 'Food',
                'description' => 'Indomie rebus dengan kuah kental, telur, dan bumbu rahasia NOTTE.',
                'selling_price' => 15000,
                'image' => '/images/menus/mie-nyemek.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Nasi Telur',
                'category' => 'Food',
                'description' => 'Nasi hangat, telur ceplok, kecap, dan sambal bawang.',
                'selling_price' => 10000,
                'image' => '/images/menus/nasi-telur.jpg',
                'is_active' => true,
            ],

            // ==========================================
            // DESSERT
            // ==========================================
            [
                'name' => 'Salad Buah',
                'category' => 'Dessert',
                'description' => 'Fresh cuts of seasonal fruits with creamy cheese dressing.',
                'selling_price' => 15000,
                'image' => '/images/menus/salad-buah.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Tiramisu',
                'category' => 'Dessert',
                'description' => 'Classic Italian dessert with espresso-soaked ladyfingers.',
                'selling_price' => 15000,
                'image' => '/images/menus/tiramisu.jpg',
                'is_active' => true,
            ],
        ];

        foreach ($menus as $menu) {
            Menu::create($menu);
        }
    }
}
