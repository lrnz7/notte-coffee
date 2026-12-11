@extends('layouts.admin')

@section('content')
<div class="max-w-2xl mx-auto bg-white p-8 rounded-lg shadow-sm border border-gray-200">
    <h2 class="text-2xl font-bold mb-6 text-gray-800">Edit Bahan Baku</h2>
    <form action="{{ route('materials.update', $material->id) }}" method="POST" class="space-y-4">
        @csrf
            <input type="hidden" name="previous_stock" value="{{ $material->stock }}">
            <input type="hidden" name="previous_cost" value="{{ $material->cost_per_unit }}">
        @method('PUT')
        <div>
            <label for="materials-edit.blade-field-1" class="block text-sm font-medium text-gray-700">Nama Bahan</label>
            <input id="materials-edit.blade-field-1" type="text" name="name" value="{{ $material->name }}" required class="w-full mt-1 p-2 border rounded-md">
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label for="materials-edit.blade-field-2" class="block text-sm font-medium text-gray-700">Satuan (Unit)</label>
                <input id="materials-edit.blade-field-2" type="text" name="unit" value="{{ $material->unit }}" required class="w-full mt-1 p-2 border rounded-md">
            </div>
            <div>
                <label for="materials-edit.blade-field-3" class="block text-sm font-medium text-gray-700">Harga per Unit (Rp)</label>
                <input id="materials-edit.blade-field-3" type="number" step="0.01" name="cost_per_unit" value="{{ $material->cost_per_unit }}" required class="w-full mt-1 p-2 border rounded-md">
            </div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label for="materials-edit.blade-field-4" class="block text-sm font-medium text-gray-700">Jumlah Stok</label>
                <input id="materials-edit.blade-field-4" type="number" step="0.01" name="stock" value="{{ $material->stock }}" required class="w-full mt-1 p-2 border rounded-md">
            </div>
            <div>
                <label for="materials-edit.blade-field-5" class="block text-sm font-medium text-gray-700">Batas Minimal Alert</label>
                <input id="materials-edit.blade-field-5" type="number" step="0.01" name="min_stock_alert" value="{{ $material->min_stock_alert }}" required class="w-full mt-1 p-2 border rounded-md">
            </div>
        </div>
        <div class="flex justify-end space-x-3 pt-4">
            <a href="{{ route('materials.index') }}" class="px-4 py-2 border rounded-md text-gray-600">Batal</a>
            <button type="submit" class="px-4 py-2 bg-amber-600 text-white rounded-md">Update Bahan</button>
        </div>
    </form>
</div>
@endsection