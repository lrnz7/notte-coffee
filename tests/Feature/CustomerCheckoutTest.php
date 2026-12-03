<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Menu $menu;
    private User $customer;
    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($this->customer, 'web');
        $this->menu = Menu::create(['name' => 'Espresso', 'category' => 'Coffee', 'selling_price' => 20000]);
        $this->payload = [
            'checkout_key' => (string) Str::uuid(), 'customer_name' => 'Dina',
            'customer_phone' => '08123', 'order_type' => 'pickup',
            'cart' => [['menu_id' => $this->menu->id, 'quantity' => 2, 'note' => 'Tanpa gula']],
        ];
    }

    public function test_delivery_requires_coordinates_and_accepts_the_three_km_boundary(): void
    {
        $delivery = array_merge($this->payload, ['order_type' => 'delivery', 'shipping_address' => 'Alamat pelanggan']);
        $this->post('/checkout', $delivery)->assertSessionHasErrors(['latitude', 'longitude']);
        $this->post('/checkout', $delivery + ['latitude' => -91, 'longitude' => 181])
            ->assertSessionHasErrors(['latitude', 'longitude']);
        $latitude = config('notte.outlet_latitude');
        $longitude = config('notte.outlet_longitude');
        $this->post('/checkout', $delivery + ['latitude' => $latitude + rad2deg(3.001 / 6371), 'longitude' => $longitude])
            ->assertSessionHasErrors('latitude');
        $this->assertFalse($this->customer->fresh()->has_claimed_welcome_discount);
        $this->assertDatabaseCount('orders', 0);
        $this->post('/checkout', $delivery + ['latitude' => $latitude + rad2deg(3 / 6371), 'longitude' => $longitude])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_pickup_snapshots_recipe_cost_and_retries_do_not_consume_another_discount(): void
    {
        $ingredient = Ingredient::create(['name' => 'Kopi', 'unit' => 'g', 'cost_per_unit' => 100]);
        $this->menu->recipes()->create(['ingredient_id' => $ingredient->id, 'quantity' => 15]);
        $this->post('/checkout', $this->payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertStringStartsWith('NOTTE-', $order->invoice_number);
        $this->assertEquals(1500, $order->orderItems()->sole()->cogs_at_purchase);
        $this->assertEquals(3000, $order->total_hpp);
        $this->assertEquals(20000, $order->discount_amount);
        $this->assertEquals(20000, $order->total_amount);
        $this->assertTrue($this->customer->fresh()->has_claimed_welcome_discount);
        $this->post('/checkout', $this->payload)->assertRedirect(route('customer.order.track', $order->invoice_number));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);

        // The guard still carries the original user instance; eligibility must come from the conditional DB write.
        $this->payload['checkout_key'] = (string) Str::uuid();
        $this->post('/checkout', $this->payload)->assertSessionHasNoErrors();
        $second = Order::whereKeyNot($order->id)->sole();
        $this->assertNotSame($order->invoice_number, $second->invoice_number);
        $this->assertEquals(0, $second->discount_amount);
        $this->assertEquals(40000, $second->total_amount);
    }

    public function test_invalid_cart_retains_input_and_releases_promo(): void
    {
        foreach ([0, -1, 1.5] as $quantity) {
            $this->payload['cart'][0]['quantity'] = $quantity;
            $this->from('/menu')->post('/checkout', $this->payload)
                ->assertSessionHasErrors('cart.0.quantity')->assertSessionHasInput('cart', $this->payload['cart']);
        }
        $this->get('/menu')->assertOk()->assertSee('Tanpa gula');
        $this->menu->update(['is_active' => false]);
        $this->payload['cart'][0]['quantity'] = 1;
        $this->post('/checkout', $this->payload)->assertSessionHasErrors('cart.0.menu_id');
        $this->assertDatabaseCount('orders', 0);
        $this->assertFalse($this->customer->fresh()->has_claimed_welcome_discount);
    }
}
