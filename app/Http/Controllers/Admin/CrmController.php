<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;

class CrmController extends Controller
{
    public function index()
    {
        // Ambil semua customer beserta relasi orders untuk hitung LTV (Lifetime Value) dengan pagination
        $customers = User::where('role', 'customer')
            ->withCount('orders')
            ->withSum(['orders as total_spent' => fn ($q) => $q->where('status', 'completed')], 'total_amount')
            ->orderBy('total_spent', 'desc')
            ->paginate(25);

        return view('admin.crm.index', compact('customers'));
    }

    public function show(User $customer)
    {
        abort_unless($customer->role === 'customer', 404);
        $orders = $customer->orders()->latest()->paginate(25);

        return view('admin.crm.show', compact('customer', 'orders'));
    }
}
