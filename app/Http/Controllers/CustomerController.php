<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\Order;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class CustomerController extends Controller
{
    public function index()
    {
        $menus = Menu::where('is_active', true)->get();
        return view('landing', compact('menus'));
    }

    public function menu()
    {
        $menus = Menu::where('is_active', true)->get();
        return view('customer.menu', compact('menus'));
    }

    public function checkout(Request $request)
    {
        $user = $request->user('web');
        abort_unless($user->role === 'customer', 403);
        $data = $request->validate([
            'checkout_key' => 'required|uuid',
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:20',
            'order_type' => 'required|in:delivery,pickup',
            'shipping_address' => 'exclude_unless:order_type,delivery|required|string',
            'latitude' => 'exclude_unless:order_type,delivery|required|numeric|between:-90,90',
            'longitude' => 'exclude_unless:order_type,delivery|required|numeric|between:-180,180',
            'cart' => 'required|array|min:1',
            'cart.*.menu_id' => 'required|integer',
            'cart.*.quantity' => 'required|integer|min:1',
            'cart.*.note' => 'nullable|string|max:255',
        ]);

        try {
            $order = DB::transaction(function () use ($data, $user) {
                // A first conditional write serializes SQLite checkouts before reading the attempt.
                $claimed = User::whereKey($user->id)->where('has_claimed_welcome_discount', false)
                    ->update(['has_claimed_welcome_discount' => true]);
                $existing = $user->orders()->where('checkout_key', $data['checkout_key'])->lockForUpdate()->first();
                if ($existing) {
                    return $existing;
                }
                if ($data['order_type'] === 'delivery' && $this->deliveryDistance($data['latitude'], $data['longitude']) > 3.0) {
                    throw ValidationException::withMessages(['latitude' => 'Lokasi pengiriman melebihi radius 3 km.']);
                }
                if (Order::where('status', 'processing')->count() >= config('notte.max_kitchen_queue')) {
                    throw ValidationException::withMessages(['cart' => 'Antrean dapur penuh. Silakan coba lagi nanti.']);
                }
                $menus = Menu::with('recipes.ingredient')->where('is_active', true)
                    ->whereIntegerInRaw('id', array_column($data['cart'], 'menu_id'))->lockForUpdate()->get()->keyBy('id');
                $subtotal = $hpp = 0;
                $items = [];
                foreach ($data['cart'] as $index => $line) {
                    $menu = $menus->get($line['menu_id']);
                    if (!$menu) {
                        throw ValidationException::withMessages(["cart.$index.menu_id" => 'Menu sudah tidak tersedia.']);
                    }
                    $unitCost = round($menu->calculated_hpp, 2);
                    $subtotal += $line['quantity'] * $menu->selling_price;
                    $hpp += $line['quantity'] * $unitCost;
                    $items[] = [
                        'menu_id' => $menu->id, 'quantity' => $line['quantity'],
                        'price_at_purchase' => $menu->selling_price, 'cogs_at_purchase' => $unitCost,
                        'note' => $line['note'] ?? '-',
                    ];
                }
                $discount = $claimed === 1 ? round($subtotal / 2, 2) : 0;
                $order = $user->orders()->create([
                    'checkout_key' => $data['checkout_key'], 'invoice_number' => 'NOTTE-'.Str::ulid(),
                    'customer_name' => $data['customer_name'], 'customer_phone' => $data['customer_phone'],
                    'shipping_address' => $data['shipping_address'] ?? '-', 'order_type' => $data['order_type'],
                    'payment_method' => 'qris', 'order_source' => 'online', 'status' => 'pending_payment',
                    'total_amount' => $subtotal - $discount, 'discount_amount' => $discount,
                    'total_cogs' => $hpp, 'total_hpp' => $hpp, 'gross_profit' => $subtotal - $discount - $hpp,
                ]);
                $order->orderItems()->createMany($items);
                return $order;
            }, 5);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput($data)->withErrors(['cart' => 'Pesanan gagal disimpan. Silakan coba lagi.']);
        }

        session(['active_invoice' => $order->invoice_number]);
        return redirect()->route('customer.order.track', $order->invoice_number);
    }

    private function deliveryDistance(float $latitude, float $longitude): float
    {
        $origin = deg2rad(config('notte.outlet_latitude'));
        $destination = deg2rad($latitude);
        $deltaLongitude = deg2rad($longitude - config('notte.outlet_longitude'));
        $a = sin(($destination - $origin) / 2) ** 2
            + cos($origin) * cos($destination) * sin($deltaLongitude / 2) ** 2;

        return round(2 * 6371 * asin(sqrt(min(1, $a))), 9);
    }

    private function ownedOrder(Request $request, string $invoice): Order
    {
        return $request->user('web')->orders()->where('invoice_number', $invoice)->firstOrFail();
    }

    private function clearFinishedTracker(Request $request, Order $order): void
    {
        if ($request->session()->get('active_invoice') === $order->invoice_number
            && in_array($order->status, ['completed', 'cancelled'], true)) {
            $request->session()->forget('active_invoice');
        }
    }

    public function trackOrder(Request $request, string $invoice)
    {
        $order = $this->ownedOrder($request, $invoice)->load('orderItems.menu');
        $this->clearFinishedTracker($request, $order);

        return response()->view('customer.track', compact('order'))->header('Cache-Control', 'private, no-store');
    }

    public function orderStatus(Request $request, string $invoice)
    {
        $order = $this->ownedOrder($request, $invoice);
        $this->clearFinishedTracker($request, $order);

        return response()->json(['status' => $order->status])->header('Cache-Control', 'private, no-store');
    }

    public function paymentProof(Request $request, string $invoice)
    {
        return $this->ownedOrder($request, $invoice)->paymentProofResponse();
    }

    public function uploadProof(Request $request, string $invoice)
    {
        $order = $this->ownedOrder($request, $invoice);
        $request->validate(['payment_proof' => 'required|image|mimes:jpeg,png,jpg|max:5120']);
        $conflict = 'Status pesanan sudah berubah. Periksa kembali invoice.';
        if ($order->status !== 'pending_payment') {
            return back()->with('error', $conflict);
        }

        $path = null;
        try {
            $path = $request->file('payment_proof')->store('payment_proofs', 'local');
            if (!$path) {
                throw new \RuntimeException('Gagal menyimpan file bukti pembayaran.');
            }

            // Hanya satu upload dapat memenangkan transisi, termasuk saat request bersamaan.
            $updated = $request->user('web')->orders()->whereKey($order->id)
                ->where('status', 'pending_payment')->update([
                    'payment_proof' => basename($path),
                    'status' => 'waiting_verification',
                ]);
        } catch (\Throwable $e) {
            report($e);
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            return back()->with('error', 'Bukti pembayaran gagal disimpan. Silakan coba lagi.');
        }

        if (!$updated) {
            Storage::disk('local')->delete($path);
            return back()->with('error', $conflict);
        }

        return back()->with('success', 'Bukti pembayaran berhasil terkirim!');
    }

    public function account()
    {
        $user = Auth::user();
        $orders = Order::where('user_id', $user->id)->orderBy('created_at', 'desc')->get();
        return view('customer.account', compact('user', 'orders'));
    }

    public function updateAccount(Request $request)
    {
        $user = Auth::user();
        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'address' => 'nullable|string',
        ]);

        User::where('id', $user->id)->update([
            'name' => $request->name,
            'phone' => $request->phone,
            'address' => $request->address,
        ]);

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}