<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\Order;
use App\Models\User;
use App\Services\PaymentProof;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        abort_unless($user && $user->role === 'customer', 403);
        $key = $request->validate(['checkout_key' => 'required|uuid'])['checkout_key'];
        $key = 'web-'.$user->id.'-'.$key;
        $order = $user->orders()->where('transaction_key', $key)->first();
        if (! $order) {
            $data = $request->validate([
                'customer_name' => 'required|string|max:255', 'customer_phone' => 'required|string|max:20',
                'order_type' => 'required|in:delivery,pickup', 'shipping_address' => 'required_if:order_type,delivery|nullable|string|max:1000',
                'latitude' => 'exclude_unless:order_type,delivery|required|numeric|between:-90,90',
                'longitude' => 'exclude_unless:order_type,delivery|required|numeric|between:-180,180',
                'cart' => 'required|array|min:1|max:100', 'cart.*.quantity' => 'required|integer|min:1|max:999',
                'cart.*.menu_id' => ['required', 'integer', Rule::exists('menus', 'id')->where('is_active', true)],
                'cart.*.note' => 'nullable|string|max:255',
            ]);
            if ($data['order_type'] === 'delivery') {
                $lat = deg2rad($data['latitude']);
                $origin = deg2rad(config('notte.latitude'));
                $a = sin(($lat - $origin) / 2) ** 2 + cos($origin) * cos($lat) * sin(deg2rad($data['longitude'] - config('notte.longitude')) / 2) ** 2;
                if (6371 * 2 * asin(sqrt(min(1, $a))) > 3) {
                    throw ValidationException::withMessages(['shipping_address' => 'Lokasi pengiriman melebihi 3 km dari kedai.']);
                }
            }
            $order = DB::transaction(function () use ($data, $key, $user) {
                $existing = $user->orders()->where('transaction_key', $key)->first();
                if ($existing) {
                    return $existing;
                }

                $menus = Menu::with('recipes.material')->where('is_active', true)->whereIn('id', array_column($data['cart'], 'menu_id'))->get()->keyBy('id');
                $subtotal = $cost = 0;
                $items = [];
                foreach ($data['cart'] as $item) {
                    $menu = $menus->get($item['menu_id']);
                    if (! $menu) {
                        throw ValidationException::withMessages(['cart' => 'Menu sudah tidak tersedia.']);
                    }
                    $hpp = $menu->calculated_hpp;
                    $subtotal += $menu->selling_price * $item['quantity'];
                    $cost += $hpp * $item['quantity'];
                    $items[] = $item + ['price_at_purchase' => $menu->selling_price, 'cogs_at_purchase' => $hpp];
                }
                $claimed = User::whereKey($user->id)->where('has_claimed_welcome_discount', false)->update(['has_claimed_welcome_discount' => true]);
                $discount = $claimed ? round($subtotal / 2, 2) : 0;
                $order = $user->orders()->create([
                    'transaction_key' => $key, 'invoice_number' => 'INV-ONLINE-'.Str::ulid(),
                    'customer_name' => $data['customer_name'], 'customer_phone' => $data['customer_phone'],
                    'order_type' => $data['order_type'], 'shipping_address' => $data['shipping_address'] ?? null,
                    'payment_method' => 'qris', 'order_source' => 'online', 'order_channel' => 'web', 'status' => 'pending_payment',
                    'total_amount' => $subtotal - $discount, 'discount_amount' => $discount, 'total_hpp' => $cost, 'total_cogs' => $cost,
                    'gross_profit' => $subtotal - $discount - $cost,
                ]);
                $order->orderItems()->createMany($items);

                return $order;
            }, 3);
        }
        $request->session()->put('active_invoice', $order->invoice_number);

        return redirect()->route('customer.order.track', $order->invoice_number);
    }

    private function ownedOrder(Request $request, string $invoice): Order
    {
        $user = $request->user('web');
        abort_unless($user, 403);
        $order = $user->orders()->where('invoice_number', $invoice)->first();
        if ($order) {
            return $order;
        }
        $token = $request->query('token') ?: $request->session()->get('guest_orders.'.$invoice);
        abort_unless(is_string($token) && strlen($token) === 64, 404);
        $order = Order::whereNull('user_id')->where('invoice_number', $invoice)->where('guest_token', $token)->firstOrFail();
        $request->session()->put('guest_orders.'.$invoice, $token);

        return $order;
    }

    public function trackOrder(Request $request, string $invoice)
    {
        $order = $this->ownedOrder($request, $invoice)->load('orderItems.menu');
        if ($request->query('token')) {
            return redirect()->route('customer.order.track', array_filter(['invoice' => $invoice, 'from_history' => $request->boolean('from_history') ? 1 : null]))
                ->header('Referrer-Policy', 'no-referrer');
        }
        $history = $request->boolean('from_history');

        return response()->view('customer.track', compact('order', 'history'))->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, string $invoice)
    {
        $order = $this->ownedOrder($request, $invoice);

        return response()->json([
            'status' => $order->status,
            'order_type' => $order->order_type,
            'updated_at' => $order->updated_at?->toISOString(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function proof(Request $request, string $invoice)
    {
        return PaymentProof::response($this->ownedOrder($request, $invoice));
    }

    public function uploadProof(Request $request, string $invoice)
    {
        $order = $this->ownedOrder($request, $invoice);
        $request->validate(['payment_proof' => 'required|image|mimes:jpeg,jpg,png|max:5120']);
        $path = null;
        try {
            $path = $request->file('payment_proof')->store('payment_proofs', 'local');
            if (! $path) {
                throw new \RuntimeException('Private storage unavailable');
            }
            $updated = Order::whereKey($order->id)->where('status', 'pending_payment')->update([
                'payment_proof' => basename($path), 'status' => 'waiting_verification',
            ]);
            if (! $updated) {
                Storage::disk('local')->delete($path);

                return back()->withErrors(['payment_proof' => 'Status pesanan sudah berubah.']);
            }

            return back()->with('success', 'Bukti pembayaran diterima.');
        } catch (\Throwable $e) {
            report($e);
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            return back()->withErrors(['payment_proof' => 'Bukti belum tersimpan. Coba kembali.']);
        }
    }

    public function account()
    {
        $user = Auth::user();
        $orders = Order::where('user_id', $user->id)->orderBy('created_at', 'desc')->paginate(25);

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
