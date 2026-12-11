@extends('layouts.admin')
@section('content')
<h1 class="text-2xl font-semibold">Pelanggan</h1>
<table class="w-full text-left"><thead><tr><th>Nama</th><th>Pesanan</th><th>Belanja selesai</th></tr></thead>
<tbody>@forelse($customers as $customer)
<tr class="border-b"><td><a class="underline" href="{{ route('crm.show',$customer) }}">{{ $customer->name }}</a></td><td>{{ $customer->orders_count }}</td><td class="font-mono tabular-nums">Rp{{ number_format($customer->total_spent ?? 0,0,',','.') }}</td></tr>
@empty<tr><td colspan="3">Belum ada pelanggan.</td></tr>@endforelse</tbody></table>
{{ $customers->links() }}
@endsection
