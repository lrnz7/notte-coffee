<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Kitchen;
use App\Services\PaymentProof;
use App\Traits\FilterableByDate;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    use FilterableByDate;

    public function index(Request $request)
    {
        $dateFilter = $this->resolveDateFilter($request);

        $query = Order::with('orderItems.menu')
            ->whereIn('order_source', ['online', 'online_web', 'web'])
            ->latest();

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        $this->applyDateFilter($query, $dateFilter, 'created_at');

        $orders = $query->paginate(20)->appends($request->all());

        return view('admin.orders.index', compact('orders', 'dateFilter'));
    }

    public function show(Order $order)
    {
        $order->load('orderItems.menu.recipes.material');

        return view('admin.orders.show', compact('order'));
    }

    public function servePaymentProof(Order $order)
    {
        return PaymentProof::response($order);
    }

    public function updateStatus(Request $request, Order $order, Kitchen $kitchen)
    {
        $data = $request->validate(['status' => 'required|string']);
        $kitchen->transition($order, $data['status']);

        return back()->with('success', 'Status pesanan diperbarui.');
    }
}
