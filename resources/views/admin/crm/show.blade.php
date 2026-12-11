@extends('layouts.admin')
@section('content')
<a href="{{ route('crm.index') }}">Kembali ke pelanggan</a>
<h1 class="text-2xl font-semibold">{{ $customer->name }}</h1>
<table class="w-full text-left"><thead><tr><th>Invoice</th><th>Status</th><th>Total</th></tr></thead>
<tbody>@forelse($orders as $order)
<tr class="border-b"><td class="font-mono tabular-nums"><a href="{{ route('orders.show',$order) }}">{{ $order->invoice_number }}</a></td><td>{{ $order->status }}</td><td class="font-mono tabular-nums">Rp{{ number_format($order->total_amount,0,',','.') }}</td></tr>
@empty<tr><td colspan="3">Belum ada pesanan.</td></tr>@endforelse</tbody></table>
{{ $orders->links() }}
@endsection
