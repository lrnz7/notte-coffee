<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashFlow;
use App\Models\CashierClosing;
use App\Models\Menu;
use App\Models\Order;
use App\Services\Kitchen;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function __construct(private Kitchen $kitchen) {}

    private function activeShift(int $userId)
    {
        $shifts = DB::table('cashier_shifts')->where('user_id', $userId)->whereNull('closed_at');
        if (! $shifts->exists()) {
            DB::table('cashier_shifts')->insert(['user_id' => $userId, 'opened_at' => now()]);
        }

        return $shifts->first();
    }

    public function index(Request $request)
    {
        $userId = $request->user('admin')->id;
        $shift = DB::transaction(fn () => $this->activeShift($userId), 3);
        $menus = Menu::where('is_active', true)->get(['id', 'name', 'category', 'image', 'selling_price'])
            ->append(['image_url', 'fallback_url']);
        $recentPosOrders = Order::where('shift_id', $shift->id)->latest()->limit(20)->get();

        return view('admin.pos.index', compact('menus', 'recentPosOrders', 'shift'));
    }

    private function sale(array $input, int $userId, bool $offline): Order
    {
        $key = Validator::make($input, ['client_id' => 'required|string|max:100'])->validate()['client_id'];

        return DB::transaction(function () use ($input, $key, $userId, $offline) {
            $existing = Order::where('transaction_key', 'pos-'.$key)->first();
            if ($existing) {
                abort_unless($existing->user_id == $userId, 403);

                return $existing;
            }
            $data = Validator::make($input, [
                'shift_id' => 'required|integer', 'customer_name' => 'required|string|max:255', 'payment_method' => 'required|in:cash,qris,transfer',
                'order_channel' => 'required|in:pos,gofood,grabfood,shopeefood', 'timestamp' => 'required|date',
                'items' => 'required|array|min:1|max:100', 'items.*.menu_id' => 'required|integer', 'items.*.quantity' => 'required|integer|min:1|max:999',
                'items.*.price' => 'required|numeric|min:0', 'items.*.ice_level' => 'nullable|string|max:40', 'items.*.sugar_level' => 'nullable|string|max:40',
            ])->validate();
            $shift = DB::table('cashier_shifts')->where('user_id', $userId)->where('id', $data['shift_id'])->whereNull('closed_at')->first();
            if (! $shift) {
                throw ValidationException::withMessages(['shift_id' => 'Shift sudah ditutup atau milik kasir lain. Rekonsiliasi diperlukan.']);
            }
            $needsKitchen = ! $offline || ($input['fulfillment'] ?? null) === 'kitchen';
            if ($needsKitchen) {
                $this->kitchen->requireSlot();
            }
            $menus = Menu::with('recipes.material')->whereIn('id', array_column($data['items'], 'menu_id'))->where('is_active', true)->get()->keyBy('id');
            $total = $cost = 0;
            $lines = [];
            foreach ($data['items'] as $line) {
                $menu = $menus->get($line['menu_id']);
                if (! $menu || (float) $menu->selling_price !== (float) $line['price']) {
                    throw ValidationException::withMessages(['items' => 'Menu atau harga berubah. Periksa snapshot transaksi.']);
                }
                $hpp = $menu->calculated_hpp;
                $total += $line['price'] * $line['quantity'];
                $cost += $hpp * $line['quantity'];
                $lines[] = ['menu_id' => $menu->id, 'price_at_purchase' => $line['price'], 'cogs_at_purchase' => $hpp,
                    'quantity' => $line['quantity'], 'ice_level' => $line['ice_level'] ?? null, 'sugar_level' => $line['sugar_level'] ?? null];
            }
            $order = Order::create([
                'transaction_key' => 'pos-'.$key, 'customer_name' => $data['customer_name'], 'shift_id' => $shift->id, 'user_id' => $userId,
                'invoice_number' => 'NOTTE-POS-'.Str::ulid(), 'status' => $needsKitchen ? 'processing' : 'completed', 'order_channel' => $data['order_channel'],
                'order_source' => 'pos', 'payment_method' => $data['payment_method'], 'sold_at' => Carbon::parse($data['timestamp'])->timezone(config('app.timezone')),
                'synced_at' => $offline ? now() : null, 'total_amount' => $total, 'total_hpp' => $cost, 'total_cogs' => $cost, 'gross_profit' => $total - $cost,
            ]);
            $order->orderItems()->createMany($lines);
            $this->kitchen->consume($order);
            $this->kitchen->journal($order, 'inflow', 'POS Sales');

            return $order;
        }, 3);
    }

    public function store(Request $request)
    {
        $order = $this->sale($request->all(), $request->user('admin')->id, false);

        return response()->json(['success' => true, 'invoice_number' => $order->invoice_number]);
    }

    public function syncOffline(Request $request)
    {
        $request->validate(['orders' => 'required|array|min:1|max:100', 'orders.*' => 'array']);
        $synced = $failed = [];
        foreach ($request->orders as $input) {
            try {
                $order = $this->sale($input, $request->user('admin')->id, true);
                $synced[] = ['client_id' => $input['client_id'], 'invoice_number' => $order->invoice_number];
            } catch (ValidationException $e) {
                $failed[] = ['client_id' => $input['client_id'] ?? null, 'error' => collect($e->errors())->flatten()->first()];
            }
        }

        return response()->json(['success' => empty($failed), 'synced' => $synced, 'failed' => $failed]);
    }

    public function activeQueue()
    {
        $orders = Order::select('id', 'invoice_number', 'customer_name', 'created_at')->with('orderItems.menu:id,name')->where('status', 'processing')->oldest()->get();

        return response()->json(['success' => true, 'data' => $orders]);
    }

    public function markCompleted(int $id)
    {
        $this->kitchen->transition(Order::findOrFail($id), 'completed');

        return response()->json(['success' => true]);
    }

    private function summary($shift, $user): array
    {
        $sales = Order::where('shift_id', $shift->id)->where('user_id', $user->id)->whereIn('status', ['processing', 'completed'])
            ->groupBy('payment_method')->selectRaw('payment_method, SUM(total_amount) AS amount, COUNT(*) AS entries')->get();
        $byMethod = $sales->pluck('amount', 'payment_method');

        return ['shift_id' => $shift->id, 'shift_start_time' => $shift->opened_at, 'cashier_name' => $user->name,
            'system_cash_sales' => $byMethod['cash'] ?? 0, 'system_qris_sales' => $byMethod['qris'] ?? 0,
            'system_debit_sales' => $byMethod['transfer'] ?? 0, 'total_sales' => $sales->sum('amount'), 'total_orders' => $sales->sum('entries')];
    }

    public function getShiftSummary(Request $request)
    {
        $user = $request->user('admin');
        $data = DB::transaction(fn () => $this->summary($this->activeShift($user->id), $user), 3);

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function closeShift(Request $request)
    {
        $data = $request->validate(['shift_id' => 'required|integer', 'opening_cash' => 'required|numeric|min:0',
            'physical_cash_count' => 'required|numeric|min:0', 'notes' => 'nullable|string|max:500']);
        $user = $request->user('admin');
        $result = DB::transaction(function () use ($data, $user) {
            $shift = DB::table('cashier_shifts')->where('id', $data['shift_id'])->where('user_id', $user->id)->whereNull('closed_at')->firstOrFail();
            $summary = $this->summary($shift, $user);
            $difference = $data['physical_cash_count'] - $data['opening_cash'] - $summary['system_cash_sales'];
            $closing = CashierClosing::create($data + $summary + ['user_id' => $user->id, 'closing_time' => now(), 'cash_difference' => $difference]);
            if ($difference != 0) {
                CashFlow::create(['type' => $difference < 0 ? 'outflow' : 'inflow', 'category' => 'Selisih Kas Kasir',
                    'amount' => abs($difference), 'description' => 'Closing #'.$closing->id]);
            }
            DB::table('cashier_shifts')->where('id', $shift->id)->update(['closed_at' => now()]);

            return $summary + $data + ['closing_id' => $closing->id, 'closing_time' => $closing->closing_time->format('d M Y H:i:s'),
                'cash_difference' => $difference, 'status' => $difference == 0 ? 'MATCH' : ($difference < 0 ? 'SHORTAGE' : 'OVERAGE')];
        }, 3);

        return response()->json(['success' => true, 'data' => $result]);
    }
}
