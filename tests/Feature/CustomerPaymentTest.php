<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->create(['role' => 'customer']);
        $this->order = $this->owner->orders()->create([
            'invoice_number' => 'INV-ONLINE-test', 'customer_name' => 'Dina',
            'payment_method' => 'qris', 'status' => 'pending_payment',
            'total_amount' => 10000, 'total_cogs' => 4000, 'gross_profit' => 6000,
        ]);
    }

    private function upload()
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aBb8AAAAASUVORK5CYII=');
        return $this->post(route('customer.order.uploadProof', $this->order->invoice_number), [
            'payment_proof' => UploadedFile::fake()->createWithContent('bukti.png', $png),
        ]);
    }

    public function test_guest_and_other_customer_cannot_access_order(): void
    {
        $other = User::factory()->create(['role' => 'customer']);
        foreach (['track', 'status', 'proof'] as $action) {
            $url = route('customer.order.'.$action, $this->order->invoice_number);
            $this->getJson($url)->assertUnauthorized();
        }
        $this->upload()->assertRedirect(route('login'));
        $this->actingAs($other, 'web');
        foreach (['track', 'status', 'proof'] as $action) {
            $this->get(route('customer.order.'.$action, $this->order->invoice_number))->assertNotFound();
        }
        $this->upload()->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_owner_uploads_once_and_staff_can_read_saved_proof(): void
    {
        $this->actingAs($this->owner, 'web');
        $this->get(route('customer.order.track', $this->order->invoice_number))
            ->assertOk()->assertDontSee('api.qrserver.com')->assertSee('10.000');
        $this->upload()->assertSessionHas('success');
        $this->order->refresh();
        $this->assertSame('waiting_verification', $this->order->status);
        $this->get(route('customer.order.proof', $this->order->invoice_number))->assertOk();
        $this->getJson(route('customer.order.status', $this->order->invoice_number))
            ->assertJsonPath('status', 'waiting_verification');
        foreach (['waiting_verification', 'processing', 'completed', 'cancelled'] as $status) {
            $this->order->update(['status' => $status]);
            $this->upload()->assertSessionHas('error');
            $this->assertSame($status, $this->order->fresh()->status);
        }
        $this->assertSame(['payment_proofs/'.$this->order->payment_proof], Storage::disk('local')->allFiles());
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'admin')
            ->get(route('orders.paymentProof', $this->order))->assertOk();
    }

    public function test_registration_failure_only_flashes_contact_fields(): void
    {
        $contact = ['name' => 'Dina', 'email' => $this->owner->email, 'phone' => '08123'];
        $this->post(route('customer.register.post'), $contact + [
            'password' => 'example-password', 'password_confirmation' => 'example-password',
        ])->assertSessionHasErrors('email')->assertSessionHas('_old_input', $contact);
    }

    public function test_finished_status_and_logout_clear_active_invoice(): void
    {
        $invoice = $this->order->invoice_number;
        $this->order->update(['status' => 'completed']);
        $this->actingAs($this->owner, 'web')->withSession(['active_invoice' => $invoice])
            ->getJson(route('customer.order.status', $invoice))->assertOk()->assertSessionMissing('active_invoice');
        $this->withSession(['active_invoice' => $invoice])->post(route('logout'))
            ->assertRedirect(route('home'))->assertSessionMissing('active_invoice');
    }

    public function test_failed_database_write_removes_upload(): void
    {
        DB::statement("CREATE TRIGGER reject_proof BEFORE UPDATE OF payment_proof ON orders BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->actingAs($this->owner, 'web');
        $this->upload()->assertSessionHas('error', 'Bukti pembayaran gagal disimpan. Silakan coba lagi.');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame('pending_payment', $this->order->fresh()->status);
    }
}
