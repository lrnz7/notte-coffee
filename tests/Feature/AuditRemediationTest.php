<?php

namespace Tests\Feature;

use App\Models\CashFlow;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'customer'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function menu(): Menu
    {
        return Menu::create(['name' => 'Latte', 'category' => 'Coffee', 'selling_price' => 20000, 'is_active' => true]);
    }

    private function checkout(Menu $menu): array
    {
        return ['checkout_key' => (string) Str::uuid(), 'customer_name' => 'Ayu', 'customer_phone' => '081234',
            'order_type' => 'pickup', 'cart' => [['menu_id' => $menu->id, 'quantity' => 2]]];
    }

    private function pos(User $cashier, Menu $menu): array
    {
        $shift = $this->actingAs($cashier, 'admin')->getJson('/admin/pos/shift-summary')->assertOk()->json('data.shift_id');

        return ['client_id' => (string) Str::uuid(), 'shift_id' => $shift, 'timestamp' => now()->toIso8601String(),
            'customer_name' => 'Meja 1', 'payment_method' => 'cash', 'order_channel' => 'gofood',
            'items' => [['menu_id' => $menu->id, 'price' => 20000, 'quantity' => 1, 'ice_level' => 'Less Ice', 'sugar_level' => 'No Sugar']]];
    }

    public function test_checkout_radius_quantities_discount_and_retry(): void
    {
        $this->actingAs($this->user(), 'web');
        $data = $this->checkout($this->menu());
        $delivery = array_merge($data, ['order_type' => 'delivery', 'shipping_address' => 'kedai', 'latitude' => 0, 'longitude' => 0]);
        $this->postJson('/checkout', $delivery)->assertJsonValidationErrors('shipping_address');
        $this->postJson('/checkout', array_replace_recursive($data, ['cart' => [['quantity' => 0]]]))->assertJsonValidationErrors('cart.0.quantity');
        $delivery['latitude'] = config('notte.latitude');
        $delivery['longitude'] = config('notte.longitude');
        $this->post('/checkout', $delivery)->assertRedirect();
        $this->post('/checkout', $delivery)->assertRedirect();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('orders', ['total_amount' => 20000, 'discount_amount' => 20000]);
        $data['checkout_key'] = (string) Str::uuid();
        $this->post('/checkout', $data)->assertRedirect();
        $this->assertDatabaseHas('orders', ['total_amount' => 40000, 'discount_amount' => 0]);
    }

    public function test_status_returns_latest_order_and_only_active_receipts_poll(): void
    {
        $this->actingAs($this->user(), 'web')->post('/checkout', $this->checkout($this->menu()));
        $order = Order::firstOrFail();
        $url = route('customer.order.track', $order->invoice_number);
        $this->get(route('customer.menu'))->assertOk()->assertSee('watchOrder(');
        $this->get($url.'?from_history=1')->assertOk()->assertDontSee('watchOrder(');

        foreach (['pending_payment', 'waiting_verification', 'processing', 'completed', 'cancelled'] as $status) {
            // Simulasikan penulisan terpisah dari kasir di antara dua permintaan pelanggan.
            $this->travel(3)->seconds();
            Order::whereKey($order->id)->update(['status' => $status]);
            $this->getJson($url.'/status')->assertOk()->assertExactJson([
                'status' => $status,
                'order_type' => 'pickup',
                'updated_at' => $order->refresh()->updated_at->toISOString(),
            ]);
            $page = $this->get($url)->assertOk();
            if (in_array($status, ['completed', 'cancelled'])) {
                $page->assertDontSee('watchOrder(');
            } else {
                $page->assertSee('setInterval(poll, 3000)');
            }
        }
    }

    public function test_seeded_menu_photos_and_category_fallbacks_are_local_jpegs(): void
    {
        $this->seed(\Database\Seeders\OfficialMenuSeeder::class);
        $menus = Menu::all();
        $this->assertCount(22, $menus);
        $this->assertCount(22, $menus->pluck('image')->unique());
        $this->assertCount(5, $menus->pluck('fallback_url')->unique());
        foreach ($menus as $menu) {
            $this->assertSame('/images/menus/'.Str::slug($menu->name).'.jpg', $menu->image);
            $this->assertSame(asset($menu->image), $menu->image_url);
            $fallback = 'images/menus/placeholders/'.Str::slug($menu->category).'.jpg';
            $this->assertSame(asset($fallback), $menu->fallback_url);
            foreach ([$menu->image, $fallback] as $path) {
                $this->assertFileExists(public_path($path));
                $this->assertSame(IMAGETYPE_JPEG, getimagesize(public_path($path))[2]);
            }
            $menu->image = '/images/menus/missing.jpg';
            $this->assertSame($menu->fallback_url, $menu->image_url);
        }
    }

    public function test_invoice_owner_private_proof_and_history(): void
    {
        Storage::fake('local');
        $owner = $this->user();
        $this->actingAs($owner, 'web')->post('/checkout', $this->checkout($this->menu()));
        $order = Order::firstOrFail();
        $url = '/order/'.$order->invoice_number;
        $this->withSession(['active_invoice' => 'other'])->get($url.'?from_history=1')->assertOk()->assertSessionHas('active_invoice', 'other')->assertDontSee('function poll()');
        $file = fn () => UploadedFile::fake()->createWithContent('proof.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/aS8AAAAASUVORK5CYII='));
        $this->post($url.'/upload-proof', ['payment_proof' => $file()])->assertSessionHasNoErrors();
        $this->get($url.'/proof')->assertOk();
        $this->post($url.'/upload-proof', ['payment_proof' => $file()])->assertSessionHasErrors('payment_proof');
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->actingAs($this->user(), 'web');
        foreach (['', '/status', '/proof'] as $suffix) {
            $this->get($url.$suffix)->assertNotFound();
        }
        $this->post($url.'/upload-proof', ['payment_proof' => $file()])->assertNotFound();
        $this->actingAs($this->user('admin'), 'admin')->get('/admin/orders/'.$order->id.'/payment-proof')->assertOk();
    }

    public function test_legacy_guest_requires_login_and_correct_token(): void
    {
        $owner = $this->user();
        $this->actingAs($owner, 'web')->post('/checkout', $this->checkout($this->menu()));
        $order = Order::firstOrFail();
        $token = Str::random(64);
        DB::table('orders')->where('id', $order->id)->update(['user_id' => null, 'guest_token' => $token]);
        $url = '/order/'.$order->invoice_number;
        $this->get($url)->assertNotFound();
        $this->get($url.'?token='.$token)->assertRedirect($url);
        $this->getJson($url.'/status')->assertOk();
        auth('web')->logout();
        $this->getJson($url.'/status')->assertUnauthorized();
    }

    public function test_pos_retry_snapshot_conflicts_and_exact_stock_reversal(): void
    {
        $menu = $this->menu();
        $bean = Ingredient::create(['name' => 'Kopi', 'unit' => 'g', 'stock' => 30, 'cost_per_unit' => 100]);
        $recipe = Recipe::create(['menu_id' => $menu->id, 'ingredient_id' => $bean->id, 'quantity' => 12]);
        $data = $this->pos($this->user('cashier'), $menu);
        $this->postJson('/admin/pos/sync-offline', ['orders' => [$data]])->assertJsonPath('success', true);
        $this->postJson('/admin/pos/sync-offline', ['orders' => [$data]])->assertJsonPath('success', true);
        $this->postJson('/admin/pos', $data)->assertOk();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('cash_flows', 1);
        $this->assertDatabaseHas('order_items', ['ice_level' => 'Less Ice', 'sugar_level' => 'No Sugar']);
        $this->assertEquals(18, $bean->refresh()->stock);
        $recipe->update(['quantity' => 99]);
        $data['client_id'] = (string) Str::uuid();
        $this->postJson('/admin/pos/sync-offline', ['orders' => [$data]])->assertJsonPath('success', false);
        $menu->update(['selling_price' => 30000]);
        $this->postJson('/admin/pos/sync-offline', ['orders' => [$data]])->assertJsonPath('success', false);
        $this->patch('/admin/orders/'.Order::first()->id.'/status', ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertEquals(30, $bean->refresh()->stock);
    }

    public function test_kds_limit_and_online_journal_once(): void
    {
        $user = $this->user();
        $menu = $this->menu();
        $this->actingAs($user, 'web')->post('/checkout', $this->checkout($menu));
        $online = Order::first();
        $online->update(['status' => 'waiting_verification']);
        $data = $this->pos($this->user('cashier'), $menu);
        for ($i = 0; $i < 5; $i++) {
            $data['client_id'] = (string) Str::uuid();
            $this->postJson('/admin/pos', $data)->assertOk();
        }
        $url = '/admin/orders/'.$online->id.'/status';
        $this->patchJson($url, ['status' => 'processing'])->assertUnprocessable();
        $this->postJson('/admin/pos/mark-completed/'.Order::where('status', 'processing')->first()->id)->assertOk();
        $this->patch($url, ['status' => 'processing'])->assertSessionHasNoErrors();
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/admin/pos/mark-completed/'.$online->id)->assertOk();
        }
        $this->assertSame(1, CashFlow::where('description', $online->invoice_number)->count());
    }

    public function test_shift_and_customer_ltv_isolation(): void
    {
        $menu = $this->menu();
        $a = $this->user('cashier');
        $b = $this->user('cashier');
        $sale = $this->pos($a, $menu);
        $this->postJson('/admin/pos', $sale)->assertOk();
        $this->actingAs($b, 'admin')->getJson('/admin/pos/shift-summary')->assertJsonPath('data.total_orders', 0);
        $this->actingAs($a, 'admin')->postJson('/admin/pos/close-shift', ['shift_id' => $sale['shift_id'], 'opening_cash' => 0, 'physical_cash_count' => 20000])->assertJsonPath('data.cash_difference', 0);
        $customer = $this->user();
        $this->actingAs($customer, 'web')->post('/checkout', $this->checkout($menu));
        $this->post('/checkout', $this->checkout($menu));
        $customer->orders()->first()->update(['status' => 'completed']);
        $this->actingAs($this->user('admin'), 'admin')->get('/admin/customers')->assertOk()
            ->assertViewHas('customers', fn ($rows) => $rows->firstWhere('id', $customer->id)->total_spent == 20000);
        $this->get('/admin/customers/'.$customer->id)->assertOk();
        $this->get('/admin/customers/'.$a->id)->assertNotFound();
    }

    public function test_failed_journal_rolls_back_sale_and_stock(): void
    {
        $menu = $this->menu();
        $bean = Ingredient::create(['name' => 'Bean', 'unit' => 'g', 'stock' => 10, 'cost_per_unit' => 100]);
        Recipe::create(['menu_id' => $menu->id, 'ingredient_id' => $bean->id, 'quantity' => 2]);
        $sale = $this->pos($this->user('cashier'), $menu);
        CashFlow::creating(function () {
            throw new \RuntimeException('Simulated journal failure');
        });
        $this->postJson('/admin/pos', $sale)->assertServerError();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_stock_movements', 0);
        $this->assertEquals(10, $bean->fresh()->stock);
    }

    public function test_stale_restock_is_rejected_and_wac_preserves_consumption(): void
    {
        $owner = $this->user('admin');
        $bean = Ingredient::create(['name' => 'Bean', 'unit' => 'g', 'stock' => 10, 'cost_per_unit' => 100]);
        $form = ['name' => 'Bean', 'unit' => 'g', 'stock' => 20, 'cost_per_unit' => 200, 'min_stock_alert' => 1, 'previous_stock' => 10, 'previous_cost' => 100];
        $this->actingAs($owner, 'admin')->put('/admin/materials/'.$bean->id, $form)->assertSessionHasNoErrors();
        $this->assertEquals(150, $bean->fresh()->cost_per_unit);
        $bean->decrement('stock', 2);
        $this->putJson('/admin/materials/'.$bean->id, $form)->assertJsonValidationErrors('stock');
        $this->assertEquals(18, $bean->fresh()->stock);
    }

    public function test_invalid_checkout_restores_cart_and_inactive_menu_is_rejected(): void
    {
        $menu = $this->menu();
        $data = $this->checkout($menu);
        $this->actingAs($this->user(), 'web')->from('/menu')->post('/checkout', array_merge($data, ['customer_phone' => '']))
            ->assertRedirect('/menu')->assertSessionHasErrors('customer_phone')->assertSessionHasInput('cart.0.menu_id', $menu->id);
        $this->get('/menu')->assertOk();
        $menu->update(['is_active' => false]);
        $this->postJson('/checkout', $data)->assertJsonValidationErrors('cart.0.menu_id');
        $this->assertDatabaseCount('orders',0);
    }
}
