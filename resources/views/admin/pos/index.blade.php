@extends('layouts.admin')

@section('content')
<!-- Include POS Offline Engine Script -->
<script src="{{ asset('js/pos-offline-sync.js') }}"></script>

<div data-pos class="flex flex-col md:flex-row relative pb-24 md:pb-0 min-h-screen md:min-h-0 md:h-[calc(100vh-80px)] gap-4" x-data="posSystem()">
    
    <!-- KIRI: KDS & Grid Menu -->
    <div class="flex-1 flex flex-col w-full">
        
        <!-- TOP TOOLBAR: Status Online/Offline, Sync Button & Shift Closing -->
        <div class="bg-white border border-gray-200 rounded-lg p-2.5 md:p-3.5 mb-3 shadow-sm flex flex-wrap items-center justify-between gap-2">
            <!-- Left: Network status & Offline queue badge -->
            <div class="flex items-center gap-2">
                <!-- Status Network Pill -->
                <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold border"
                     :class="isOnline ? 'bg-slate-900 text-white border-slate-900' : 'bg-gray-100 text-gray-800 border-gray-400'">
                    <span class="w-1.5 h-1.5 rounded-sm"
                          :class="isOnline ? 'bg-emerald-400' : 'bg-gray-500'"></span>
                    <span x-text="isOnline ? 'ONLINE' : 'OFFLINE MODE'"></span>
                </div>

                <!-- Pending Offline Count Badge -->
                <template x-if="pendingOfflineCount > 0">
                    <span class="bg-gray-900 text-white text-[10px] font-extrabold px-2 py-0.5 rounded-md flex items-center gap-1">
                        <span x-text="pendingOfflineCount"></span> Belum Sync
                    </span>
                </template>
            </div>

            <!-- Right: Action Buttons -->
            <div class="flex items-center gap-2">
                <!-- Manual Sync Button -->
                <button @click="triggerManualSync()" 
                        :disabled="isSyncing || pendingOfflineCount === 0"
                        class="bg-slate-100 hover:bg-slate-200 disabled:opacity-40 disabled:hover:bg-slate-100 text-slate-800 border border-slate-300 font-bold px-2.5 py-1.5 rounded-md text-xs flex items-center gap-1.5 shadow-sm active:scale-95 transition">
                    <svg class="w-3.5 h-3.5" :class="isSyncing ? 'animate-spin text-amber-600' : 'text-slate-600'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                    </svg>
                    <span x-text="isSyncing ? 'Syncing...' : 'Sync Offline'"></span>
                    <span x-show="pendingOfflineCount > 0" class="bg-slate-700 text-white font-black text-[9px] px-1.5 py-0.5 rounded-sm" x-text="pendingOfflineCount"></span>
                </button>

                <!-- Tutup Kasir / Closing Shift Button -->
                <button @click="openClosingModal()" 
                        class="bg-amber-500 hover:bg-amber-400 active:bg-amber-600 text-slate-900 font-extrabold px-3 py-1.5 rounded-md text-xs flex items-center gap-1.5 shadow-sm active:scale-95 transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                    </svg>
                    <span>Closing Shift</span>
                </button>
            </div>
        </div>
        
        <!-- PANEL ANTREAN DAPUR (KDS) -->
        <div class="bg-slate-900 p-3 md:p-4 shadow-md text-white mb-3 md:rounded-lg shrink-0 w-full relative z-10">
            <div class="flex justify-between items-center mb-2.5">
                <h3 class="font-bold text-xs md:text-sm tracking-wide flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-sm bg-amber-500"></span>
                    DAPUR (AKTIF: <span x-text="activeOrders.length"></span>/5)
                </h3>
            </div>
            
            <div class="flex overflow-x-auto gap-2.5 pb-1 snap-x hide-scrollbar">
                <template x-for="order in activeOrders" :key="order.id">
                    <div class="min-w-[85vw] md:min-w-[260px] bg-slate-800 border border-slate-700 rounded-lg p-3 flex flex-col justify-between snap-center shadow-inner">
                        <div>
                            <div class="flex justify-between items-start mb-2 border-b border-slate-700 pb-2">
                                <span class="font-bold text-amber-400 text-sm truncate pr-2" x-text="order.customer_name"></span>
                                <span class="text-[9px] font-mono bg-slate-700 px-1.5 py-0.5 rounded text-gray-300 font-mono tabular-nums" x-text="order.invoice_number.split('-').pop()"></span>
                            </div>
                            <p class="font-mono tabular-nums text-xs mb-2" x-text="Math.max(0,Math.floor((queueTime-Date.parse(order.created_at))/60000))+' menit'"></p>
                            <ul class="text-[11px] md:text-xs space-y-1.5 mb-3">
                                <template x-for="item in order.order_items" :key="item.id">
                                    <li class="flex flex-col">
                                        <span class="font-semibold text-gray-200" x-text="item.quantity + 'x ' + (item.menu ? item.menu.name : 'Item')"></span>
                                        <span class="text-xs text-gray-300" x-text="[item.ice_level,item.sugar_level,item.note].filter(Boolean).join(' · ') || 'Tanpa catatan'"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                        <button @click="markAsCompleted(order.id)" class="w-full bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold py-2 rounded text-[11px] md:text-xs uppercase tracking-wider transition shadow-sm">
                            SELESAI
                        </button>
                    </div>
                </template>
                <template x-if="activeOrders.length === 0">
                    <div class="text-[10px] md:text-xs text-slate-400 italic py-4 w-full text-center border border-dashed border-slate-700 rounded-lg">
                        Dapur kosong, siap nerima order.
                    </div>
                </template>
            </div>
        </div>

        <!-- AREA KATALOG MENU -->
        <div class="bg-white md:rounded-lg md:shadow-sm md:border md:border-gray-200 p-2 md:p-6 flex flex-col flex-1">
            <div class="flex justify-between items-center mb-3 px-1 md:px-0">
                <h2 class="text-base md:text-xl font-black text-gray-800">Menu Kasir</h2>
                <div class="flex space-x-2">
                    <label for="pos-search">Cari menu</label><input type="text" x-model="search" id="pos-search" placeholder="Cari..." class="border border-gray-300 px-2.5 py-1.5 rounded text-xs w-28 md:w-48 focus:outline-none focus:ring-1 focus:ring-amber-500 bg-gray-50">
                    <button @click="showHistory = true" class="bg-slate-900 text-white px-2.5 py-1.5 rounded text-xs font-bold shadow-sm active:bg-slate-800">
                        Riwayat
                    </button>
                </div>
            </div>

            <!-- Grid Menu Compact buat HP -->
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-2 md:gap-4 pb-2">
                <template x-for="menu in filteredMenus" :key="menu.id">
                    <button type="button" @click="addToCart(menu)" class="border border-gray-200 rounded-lg p-2 hover:border-amber-500 active:scale-95 cursor-pointer transition flex flex-col justify-between bg-white shadow-sm">
                        <div>
                            <div class="aspect-square md:aspect-video w-full rounded bg-gray-100 overflow-hidden mb-1.5 relative">
                                <img :src="menu.image_url || '{{ asset('images/menus/placeholders/coffee.jpg') }}'"
                                     :data-fallback="menu.fallback_url || '{{ asset('images/menus/placeholders/coffee.jpg') }}'"
                                     onerror="if (this.src === this.dataset.fallback) { this.hidden = true } else { this.src = this.dataset.fallback }" :alt="menu.name" class="w-full h-full object-cover">
                                <span class="absolute top-1 right-1 bg-black/80 text-amber-400 text-[8px] md:text-[10px] px-1 py-0.5 rounded uppercase font-bold" x-text="menu.category"></span>
                            </div>
                            <h4 class="font-bold text-[11px] md:text-sm text-gray-800 leading-tight line-clamp-2" x-text="menu.name"></h4>
                        </div>
                        <div class="mt-2 flex justify-between items-center border-t border-gray-100 pt-1.5">
                            <span class="text-[10px] md:text-xs font-black text-amber-700 font-mono tabular-nums" x-text="formatRupiah(menu.selling_price)"></span>
                            <span class="bg-slate-900 text-white text-[8px] md:text-[10px] font-bold px-1.5 py-0.5 rounded shadow">+</span>
                        </div>
                    </button>
                </template>
            </div>
        </div>
    </div>

    <!-- STICKY BOTTOM BAR (Mobile Only) -->
    <div class="md:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-200 p-3 shadow-[0_-10px_20px_-5px_rgba(0,0,0,0.15)] z-[60] flex justify-between items-center pb-safe">
        <div class="flex flex-col">
            <span class="text-[9px] text-gray-500 font-bold uppercase tracking-wider">Total Pembayaran</span>
            <span class="text-lg font-black text-amber-600 leading-none font-mono tabular-nums" x-text="formatRupiah(calculateTotal())"></span>
        </div>
        <button @click="showCartMobile = true" class="bg-slate-900 active:bg-slate-800 text-white font-bold px-4 py-2.5 rounded-lg shadow-md flex items-center gap-2">
            <span class="text-[11px] uppercase tracking-wide">Checkout</span>
            <span class="bg-amber-500 text-slate-900 text-[10px] px-2 py-0.5 rounded-md font-black" x-text="cart.length"></span>
        </button>
    </div>

    <!-- KANAN: KERANJANG (Drawer Fullscreen di Mobile, Sidebar di Desktop) -->
    <div :class="showCartMobile ? 'fixed inset-0 z-[100] flex flex-col bg-white h-full' : 'hidden md:flex w-[350px] bg-white rounded-lg shadow-sm border border-gray-200 flex-col justify-between overflow-hidden shrink-0'">
        
        <!-- Header Keranjang Mobile -->
        <div class="p-4 md:p-6 flex flex-col h-full bg-gray-50 md:bg-white">
            <div class="flex justify-between items-center mb-3 pb-2 border-b border-gray-200">
                <h3 class="text-base md:text-lg font-black text-gray-800">Keranjang Kasir</h3>
                <div class="flex items-center gap-3">
                    <button @click="clearCart()" class="text-[10px] md:text-[11px] text-red-500 font-bold uppercase tracking-wider bg-red-50 px-2 py-1 rounded" x-show="cart.length > 0">Reset</button>
                    <!-- Tombol Close Besar untuk Mobile -->
                    <button @click="showCartMobile = false" class="md:hidden bg-gray-200 text-gray-600 font-bold w-8 h-8 rounded-full flex items-center justify-center active:bg-gray-300">&times;</button>
                </div>
            </div>

            <!-- Form Detail Pesanan -->
            <div class="space-y-2.5 mb-3">
                <label for="pos-customerName">Pelanggan atau meja</label><input type="text" x-model="customerName" id="pos-customerName" placeholder="Nama Pelanggan / Meja" class="w-full border border-gray-300 p-2.5 rounded-md text-xs font-bold focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white shadow-sm">
                
                <div class="grid grid-cols-2 gap-2">
                    <label for="pos-orderSource">Kanal penjualan</label><select x-model="orderSource" id="pos-orderSource" class="w-full border border-gray-300 p-2 rounded-md text-[11px] font-bold text-slate-700 bg-white shadow-sm">
                        <option value="pos">POS Kasir</option>
                        <option value="shopeefood">ShopeeFood</option>
                        <option value="gofood">GoFood</option>
                        <option value="grabfood">GrabFood</option>
                    </select>
                    <label for="pos-paymentMethod">Pembayaran</label><select x-model="paymentMethod" id="pos-paymentMethod" class="w-full border border-gray-300 p-2 rounded-md text-[11px] font-bold text-slate-700 bg-white shadow-sm">
                        <option value="cash">Tunai / Cash</option>
                        <option value="qris">QRIS</option>
                        <option value="transfer">Debit/CC</option>
                    </select>
                </div>
            </div>

            <!-- List Item Cart -->
            <div class="flex-1 overflow-y-auto space-y-2.5 pr-1 border-t border-gray-200 pt-3">
                <template x-if="cart.length === 0">
                    <div class="text-center py-12 text-gray-400 flex flex-col items-center">
                        <p class="text-[11px] font-bold">Keranjang masih kosong</p>
                    </div>
                </template>

                <template x-for="(item, index) in cart" :key="index">
                    <div class="flex flex-col bg-white p-3 rounded-lg border border-gray-200 shadow-sm space-y-2">
                        <div class="flex justify-between items-start">
                            <span class="font-bold text-xs md:text-sm text-gray-800 pr-2" x-text="item.name"></span>
                            <span class="text-[11px] md:text-xs font-black text-amber-600 font-mono tabular-nums" x-text="formatRupiah(item.selling_price * item.quantity)"></span>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-[10px]">
                            <label>Es<select x-model="item.ice_level" class="border border-gray-200 p-1.5 rounded bg-gray-50 font-semibold text-gray-600">
                                <option value="Normal Ice">Normal Ice</option>
                                <option value="Less Ice">Less Ice</option>
                                <option value="No Ice">No Ice</option>
                            </select></label>
                            <label>Gula<select x-model="item.sugar_level" class="border border-gray-200 p-1.5 rounded bg-gray-50 font-semibold text-gray-600">
                                <option value="Normal Sugar">Normal Sugar</option>
                                <option value="Less Sugar">Less Sugar</option>
                                <option value="Extra Sugar">Extra Sugar</option>
                            </select></label>
                        </div>
                        <div class="flex justify-between items-center pt-2 border-t border-gray-100">
                            <button @click="removeFromCart(index)" class="text-[10px] text-red-500 font-bold uppercase tracking-wider active:bg-red-50 px-1 rounded">Hapus</button>
                            <div class="flex items-center space-x-3 bg-gray-100 border border-gray-200 rounded-md p-1">
                                <button @click="updateQty(index, -1)" class="w-6 h-6 bg-white text-gray-800 rounded flex items-center justify-center font-bold text-xs shadow-sm active:bg-gray-200">-</button>
                                <span class="text-xs font-black w-4 text-center" x-text="item.quantity"></span>
                                <button @click="updateQty(index, 1)" class="w-6 h-6 bg-amber-400 text-slate-900 rounded flex items-center justify-center font-bold text-xs shadow-sm active:bg-amber-500">+</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Total & Checkout Action -->
            <div class="pt-4 border-t border-gray-200 mt-2 bg-gray-50 md:bg-white pb-6 md:pb-0">
                <div class="flex justify-between items-center mb-3">
                    <span class="text-[10px] font-bold text-gray-500 uppercase tracking-widest">Total Bayar</span>
                    <span class="text-2xl font-black text-amber-600 font-mono tabular-nums" x-text="formatRupiah(calculateTotal())"></span>
                </div>

                <section class="border rounded-md p-2 text-sm" aria-live="polite">
                    <p x-text="notice"></p>
                    <p>Tersimpan di perangkat · <span x-text="pendingOfflineCount"></span> menunggu sinkronisasi</p>
                    <ul><template x-for="row in pendingOrders" :key="row.client_id"><li class="font-mono tabular-nums break-all" x-text="row.client_id + (row.conflict ? ' · '+row.conflict : '')"></li></template></ul>
                </section>
                <button @click="processPayment()" :disabled="cart.length === 0 || loading" class="w-full bg-slate-900 hover:bg-slate-800 disabled:bg-gray-300 text-white font-black py-4 rounded-lg text-sm uppercase tracking-widest shadow-lg active:scale-[0.98] transition flex justify-center items-center space-x-2">
                    <span x-show="!loading" x-text="isOnline ? 'PROSES PEMBAYARAN' : 'SIMPAN OFFLINE (LOKAL)'"></span>
                    <span x-show="loading">MEMPROSES...</span>
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL RIWAYAT TRANSAKSI -->
    <div x-show="showHistory" style="display: none;" class="fixed inset-0 z-[110] flex justify-end">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="showHistory = false"></div>
        
        <div class="w-full md:w-[400px] bg-white h-full relative z-10 shadow-sm flex flex-col transform transition-transform"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="translate-x-full"
             x-transition:enter-end="translate-x-0"
             x-transition:leave="transition ease-in duration-300"
             x-transition:leave-start="translate-x-0"
             x-transition:leave-end="translate-x-full">
            
            <div class="p-4 border-b border-gray-200 flex justify-between items-center bg-slate-900 text-white">
                <div>
                    <h3 class="text-base font-bold">Riwayat Transaksi</h3>
                </div>
                <button @click="showHistory = false" class="text-gray-300 hover:text-white font-bold text-2xl">&times;</button>
            </div>

            <div class="flex-1 overflow-y-auto p-3 space-y-2.5 bg-gray-50">
                @forelse($recentPosOrders as $ro)
                    <div class="border border-gray-200 rounded-lg p-3 shadow-sm bg-white">
                        <div class="flex justify-between items-start mb-1.5">
                            <div>
                                <span class="text-[9px] text-gray-400 font-bold">{{ $ro->created_at->format('d M, H:i') }}</span>
                                <h4 class="font-bold text-[11px] text-gray-800 font-mono tabular-nums">{{ $ro->invoice_number }}</h4>
                            </div>
                            @if(strtolower($ro->status) == 'processing')
                                <span class="bg-blue-100 text-blue-800 text-[8px] font-bold px-1.5 py-0.5 rounded uppercase">DAPUR</span>
                            @elseif($ro->status === 'cancelled')
                                <span>Dibatalkan</span>
                            @else
                                <span class="bg-emerald-100 text-emerald-800 text-[8px] font-bold px-1.5 py-0.5 rounded uppercase">SELESAI</span>
                            @endif
                        </div>
                        
                        <div class="flex justify-between items-end mt-2 pt-2 border-t border-gray-100">
                            <div>
                                <p class="text-[11px] font-bold text-gray-700">{{ $ro->customer_name }}</p>
                                <p class="text-[8px] font-bold text-gray-500 uppercase">{{ $ro->payment_method }}</p>
                            </div>
                            <div class="text-right flex flex-col items-end">
                                <span class="font-black text-xs text-amber-600 mb-1 font-mono tabular-nums">Rp{{ number_format($ro->total_amount, 0, ',', '.') }}</span>
                                <a href="{{ route('orders.show', $ro->id) }}" class="text-[9px] font-bold bg-slate-200 text-slate-700 px-2 py-1 rounded active:bg-slate-300">
                                    Detail
                                </a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-center py-10 text-gray-400">
                        <p class="text-[11px] font-bold">Belum ada transaksi.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL CLOSING KASIR / SHIFT RECONCILIATION -->
    <!-- ============================================================== -->
    <div x-show="showClosingModal" style="display: none;" class="fixed inset-0 z-[120] flex items-center justify-center p-3 md:p-6">
        <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" @click="if(!closingLoading) showClosingModal = false"></div>
        
        <div class="bg-white rounded-md shadow-sm w-full max-w-lg relative z-10 overflow-hidden flex flex-col max-h-[90vh]"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100">
            
            <!-- Modal Header -->
            <div class="bg-slate-900 text-white p-4 md:p-5 flex justify-between items-center border-b border-slate-800">
                <div class="flex items-center gap-3">
                    <div>
                        <h3 class="text-base font-black tracking-wide">Closing Shift Kasir</h3>
                    </div>
                </div>
                <button @click="showClosingModal = false" class="text-gray-400 hover:text-white font-bold text-2xl leading-none">&times;</button>
            </div>

            <!-- Modal Body (Form / Preview) -->
            <div class="p-4 md:p-6 overflow-y-auto space-y-4 flex-1">
                
                <!-- View Mode: FORM CLOSING -->
                <template x-if="!closingSuccessData">
                    <div class="space-y-4">
                        <!-- Shift Meta Pill -->
                        <div class="bg-slate-50 border border-slate-200 rounded-md p-3 flex justify-between items-center text-xs">
                            <div>
                                <span class="text-gray-500 font-semibold text-[10px] block">KASIR BERTUGAS</span>
                                <span class="font-bold text-slate-800" x-text="shiftSummary.cashier_name || 'Kasir NOTTE'"></span>
                            </div>
                            <div class="text-right">
                                <span class="text-gray-500 font-semibold text-[10px] block">SHIFT DIMULAI</span>
                                <span class="font-mono text-[11px] font-bold text-slate-700" x-text="shiftSummary.shift_start_time || '-'"></span>
                            </div>
                        </div>

                        <!-- System Sales Summary Card -->
                        <div class="grid grid-cols-2 gap-2.5">
                            <div class="bg-white border border-gray-200 rounded-md p-3">
                                <span class="text-[10px] font-bold text-gray-500 uppercase tracking-wider block">Penjualan Kas (Sistem)</span>
                                <span class="text-base font-black text-gray-900 font-mono tabular-nums" x-text="formatRupiah(shiftSummary.system_cash_sales || 0)"></span>
                            </div>
                            <div class="bg-white border border-gray-200 rounded-md p-3">
                                <span class="text-[10px] font-bold text-gray-500 uppercase tracking-wider block">Penjualan QRIS (Sistem)</span>
                                <span class="text-base font-black text-gray-900 font-mono tabular-nums" x-text="formatRupiah(shiftSummary.system_qris_sales || 0)"></span>
                            </div>
                        </div>

                        <!-- Input Saldo Kas Awal & Uang Fisik -->
                        <div class="space-y-3 pt-2">
                            <div>
                                <label for="closing-opening_cash" class="block text-[11px] font-black text-gray-700 uppercase tracking-wider mb-1">
                                    1. Saldo Kas Awal / Modal Laci (Rp)
                                </label>
                                <input type="number" 
                                       x-model.number="closingForm.opening_cash" id="closing-opening_cash"
                                       placeholder="Contoh: 100000" 
                                       class="w-full border border-gray-300 px-3 py-2.5 rounded-lg text-sm font-bold focus:ring-2 focus:ring-amber-500 focus:border-amber-500 bg-white">
                            </div>

                            <div>
                                <label for="closing-physical_cash_count" class="block text-[11px] font-black text-gray-700 uppercase tracking-wider mb-1">
                                    2. Total Uang Kas Fisik di Laci (Rp)
                                </label>
                                <input type="number" 
                                       x-model.number="closingForm.physical_cash_count" id="closing-physical_cash_count"
                                       placeholder="Hitung seluruh uang lembaran & koin di laci..." 
                                       class="w-full border-2 border-amber-400 px-3 py-2.5 rounded-lg text-base font-black text-slate-900 focus:ring-2 focus:ring-amber-500 bg-amber-50/30">
                            </div>

                            <div>
                                <label for="closing-notes" class="block text-[11px] font-black text-gray-700 uppercase tracking-wider mb-1">
                                    3. Catatan / Alasan Selisih (Opsional)
                                </label>
                                <textarea x-model="closingForm.notes" id="closing-notes"
                                          rows="2" 
                                          placeholder="Tuliskan jika ada kendala uang kembalian / tips / pembulatan..." 
                                          class="w-full border border-gray-300 p-2.5 rounded-lg text-xs font-medium focus:ring-2 focus:ring-amber-500 bg-white"></textarea>
                            </div>
                        </div>

                        <!-- LIVE RECONCILIATION RESULT BOX -->
                        <div class="rounded-md border p-4 transition"
                             :class="{
                                 'bg-white border-gray-300 text-gray-900': calculatedDiff === 0,
                                 'bg-white border-gray-400 text-gray-900': calculatedDiff < 0,
                                 'bg-white border-gray-300 text-gray-900': calculatedDiff > 0
                             }">
                            <div class="flex justify-between items-center text-xs font-semibold mb-1.5">
                                <span>Kas Seharusnya (Modal Awal + Penjualan Kas):</span>
                                <span class="font-mono font-bold font-mono tabular-nums" x-text="formatRupiah(expectedCashInDrawer)"></span>
                            </div>
                            <div class="flex justify-between items-center text-xs font-semibold mb-2 pb-2 border-b border-gray-200">
                                <span>Total Uang Fisik Terhitung:</span>
                                <span class="font-mono font-bold font-mono tabular-nums" x-text="formatRupiah(closingForm.physical_cash_count || 0)"></span>
                            </div>

                            <div class="flex justify-between items-center">
                                <div>
                                    <span class="text-[10px] font-black uppercase tracking-wider block">Status Rekonsiliasi:</span>
                                    <span class="text-sm font-black uppercase tracking-wide"
                                          x-text="calculatedDiff === 0 ? 'MATCH' : (calculatedDiff < 0 ? 'SHORTAGE' : 'SURPLUS')"></span>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] font-black uppercase tracking-wider block">Selisih Kas:</span>
                                    <span class="text-base font-black font-mono"
                                          x-text="(calculatedDiff > 0 ? '+' : '') + formatRupiah(calculatedDiff)"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- View Mode: CLOSING SUCCESS RECEIPT -->
                <template x-if="closingSuccessData">
                    <div class="space-y-4 text-center py-2" id="closing-receipt-area">
                        <h4 class="text-lg font-black text-slate-800">Closing Shift Selesai</h4>

                        <!-- Struk Ringkasan Closing -->
                        <div class="bg-gray-50 border border-gray-300 rounded-md p-4 text-left font-mono text-xs space-y-2 max-w-sm mx-auto shadow-inner">
                            <div class="text-center pb-2 border-b border-dashed border-gray-300">
                                <h5 class="font-black text-sm text-slate-900">NOTTE COFFEE</h5>
                                <p class="text-[10px] text-gray-500">STRUK PENUTUPAN SHIFT KASIR</p>
                                <p class="text-[9px] text-gray-400 mt-1" x-text="'Ref ID: #' + closingSuccessData.closing_id + ' | ' + closingSuccessData.closing_time"></p>
                            </div>

                            <div class="space-y-1 pt-1 text-[11px]">
                                <div class="flex justify-between">
                                    <span>Kasir:</span>
                                    <span class="font-bold" x-text="closingSuccessData.cashier_name"></span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Modal Awal:</span>
                                    <span x-text="formatRupiah(closingSuccessData.opening_cash)"></span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Penjualan Tunai:</span>
                                    <span x-text="formatRupiah(closingSuccessData.system_cash_sales)"></span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Penjualan QRIS:</span>
                                    <span x-text="formatRupiah(closingSuccessData.system_qris_sales)"></span>
                                </div>
                                <div class="flex justify-between pt-1 border-t border-dashed border-gray-300">
                                    <span class="font-bold">Kas Fisik Laci:</span>
                                    <span class="font-bold font-mono tabular-nums" x-text="formatRupiah(closingSuccessData.physical_cash_count)"></span>
                                </div>
                                <div class="flex justify-between font-black"
                                     :class="closingSuccessData.cash_difference < 0 ? 'text-rose-600' : (closingSuccessData.cash_difference > 0 ? 'text-blue-600' : 'text-emerald-600')">
                                    <span>Selisih Kas:</span>
                                    <span x-text="(closingSuccessData.cash_difference > 0 ? '+' : '') + formatRupiah(closingSuccessData.cash_difference)"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

            </div>

            <!-- Modal Footer -->
            <div class="p-4 bg-gray-50 border-t border-gray-200 flex justify-end gap-2.5">
                <template x-if="!closingSuccessData">
                    <div class="flex gap-2 w-full justify-end">
                        <button type="button" 
                                @click="showClosingModal = false" 
                                class="px-4 py-2 text-xs font-bold text-gray-600 bg-white border border-gray-300 rounded-md hover:bg-gray-100 active:bg-gray-200 transition">
                            Batal
                        </button>
                        <button type="button" 
                                @click="submitClosingShift()" 
                                :disabled="closingLoading"
                                class="px-5 py-2 text-xs font-extrabold text-slate-900 bg-amber-500 hover:bg-amber-400 active:bg-amber-600 rounded-md shadow transition flex items-center gap-1.5">
                            <span x-show="!closingLoading">SIMPAN & CLOSING</span>
                            <span x-show="closingLoading">MENYIMPAN...</span>
                        </button>
                    </div>
                </template>

                <template x-if="closingSuccessData">
                    <div class="flex gap-2 w-full justify-end">
                        <button type="button" 
                                @click="window.print()" 
                                class="px-4 py-2 text-xs font-bold text-slate-800 bg-slate-200 hover:bg-slate-300 rounded-md transition flex items-center gap-1">
                            Cetak Struk
                        </button>
                        <button type="button" 
                                @click="showClosingModal = false; closingSuccessData = null;" 
                                class="px-5 py-2 text-xs font-black text-white bg-slate-900 hover:bg-slate-800 rounded-md transition">
                            Selesai & Tutup
                        </button>
                    </div>
                </template>
            </div>

        </div>
    </div>

</div>

<style>
    .pb-safe { padding-bottom: env(safe-area-inset-bottom, 1rem); }
    .hide-scrollbar::-webkit-scrollbar { display: none; }
    .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>

<script>
    function posSystem() {
        return {
            showHistory: false,
            showCartMobile: false,
            menus: @json($menus),
            search: '',
            customerName: '',
            orderSource: 'pos',
            paymentMethod: 'cash',
            cart: [],
            loading: false,
            queueTime: Date.now(),
            activeOrders: [],
            pollInterval: null,

            // Offline Sync Engine State
            isOnline: navigator.onLine,
            isSyncing: false,
            pendingOfflineCount: 0,
            pendingOrders: [],
            notice: '',
            setNotice(message) { this.notice = message; },

            // Shift Closing State
            showClosingModal: false,
            closingLoading: false,
            closingSuccessData: null,
            shiftSummary: {
                shift_start_time: '-',
                system_cash_sales: 0,
                system_qris_sales: 0,
                cashier_name: ''
            },
            closingForm: {
                opening_cash: 0,
                physical_cash_count: 0,
                notes: ''
            },

            async init() {
                sessionStorage.setItem('pos-user', @js($shift->user_id));
                sessionStorage.setItem('pos-shift', @js($shift->id));
                if ('serviceWorker' in navigator) navigator.serviceWorker.register('/pos-worker.js', {scope:'/admin/'}).catch(() => this.setNotice('Pembukaan ulang offline belum tersedia.'));
                // 1. Cache Menu katalog ke IndexedDB
                if (window.posOfflineEngine) {
                    if (this.menus && this.menus.length > 0) {
                        await window.posOfflineEngine.cacheMenus(this.menus);
                    } else {
                        // Jika saat buka halaman lagi offline, ambil dari IndexedDB
                        const cached = await window.posOfflineEngine.getCachedMenus();
                        if (cached && cached.length > 0) {
                            this.menus = cached;
                        }
                    }
                    await this.updatePendingCount();
                }

                // 2. Listen Network & Sync events
                window.addEventListener('pos-network-change', (e) => {
                    this.isOnline = e.detail.online;
                    if (this.isOnline) {
                        this.fetchActiveQueue();
                    }
                });

                window.addEventListener('pos-sync-complete', (e) => {
                    this.updatePendingCount();
                    this.fetchActiveQueue();
                    this.setNotice(e.detail.error || `Tersinkron · ${e.detail.count} transaksi`);
                });

                if (navigator.onLine && this.pendingOfflineCount) await this.triggerManualSync();
                // 3. Queue Polling jika online
                this.fetchActiveQueue();
                this.pollInterval = setInterval(() => {
                    if (navigator.onLine) {
                        this.fetchActiveQueue();
                    }
                    this.updatePendingCount();
                }, 5000);
            },

            async updatePendingCount() {
                if (window.posOfflineEngine) {
                    this.pendingOrders = (await window.posOfflineEngine.getAllPendingOrders()).filter(order => !order.cashier_id || order.cashier_id === @js($shift->user_id));
                    this.pendingOfflineCount = this.pendingOrders.length;
                }
            },

            async triggerManualSync() {
                if (!navigator.onLine) {
                    this.setNotice('Tidak dapat sinkronisasi: Perangkat sedang OFFLINE. Pastikan terhubung internet.');
                    return;
                }
                this.isSyncing = true;
                try {
                    const res = await window.posOfflineEngine.syncOfflineOrders(
                        "{{ csrf_token() }}", 
                        "{{ route('pos.sync_offline') }}"
                    );
                    await this.updatePendingCount();
                    if (res?.error) {
                        this.setNotice(res.error);
                    } else if (res && res.synced > 0) {
                        this.setNotice(`Tersinkron · ${res.synced} transaksi`);
                    }
                } catch (e) {
                    console.error('Manual sync error', e);
                    this.setNotice('Gagal melakukan sinkronisasi: ' + e.message);
                } finally {
                    this.isSyncing = false;
                }
            },

            async fetchActiveQueue() {
                if (!navigator.onLine) return;
                try {
                    const response = await fetch("{{ route('pos.active_queue') }}");
                    const result = await response.json();
                    if (result.success) {
                        this.queueTime = Date.now();
                        this.activeOrders = result.data;
                    }
                } catch (e) {
                    console.error("Gagal menarik data KDS", e);
                }
            },

            async markAsCompleted(orderId) {
                try {
                    const response = await fetch(`/admin/pos/mark-completed/${orderId}`, {
                        method: "POST", 
                        headers: { 
                            "Content-Type": "application/json",
                            "Accept": "application/json",
                            "X-CSRF-TOKEN": "{{ csrf_token() }}" 
                        }
                    });
                    const result = await response.json();
                    if (result.success) {
                        this.fetchActiveQueue();
                    } else {
                        this.setNotice(result.message);
                    }
                } catch (e) {
                    this.setNotice('Gagal mengeksekusi status pesanan.');
                }
            },

            get filteredMenus() {
                if (!this.search) return this.menus;
                return this.menus.filter(m => m.name.toLowerCase().includes(this.search.toLowerCase()));
            },

            addToCart(menu) {
                let existingIndex = this.cart.findIndex(i => i.id === menu.id);
                if (existingIndex > -1) {
                    this.cart[existingIndex].quantity++;
                } else {
                    this.cart.push({ 
                        id: menu.id, 
                        name: menu.name, 
                        selling_price: parseFloat(menu.selling_price), 
                        quantity: 1, 
                        ice_level: 'Normal Ice', 
                        sugar_level: 'Normal Sugar' 
                    });
                }
            },

            removeFromCart(index) { this.cart.splice(index, 1); },
            updateQty(index, change) {
                this.cart[index].quantity += change;
                if (this.cart[index].quantity <= 0) this.removeFromCart(index);
            },
            clearCart() { this.cart = []; },
            calculateTotal() { return this.cart.reduce((sum, item) => sum + (item.selling_price * item.quantity), 0); },
            formatRupiah(number) { return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(number); },
            
            // ==========================================
            // CHECKOUT LOGIC DENGAN OFFLINE INTERCEPTION
            // ==========================================
            async processPayment() {
                if (this.loading) return;
                if (!sessionStorage.getItem('pos-shift')) { location.reload(); return; }
                if (!this.customerName.trim()) { 
                    this.setNotice('Nama pelanggan harus diisi!');
                    return; 
                }
                this.loading = true;

                const payload = {
                    client_id: crypto.randomUUID(),
                    fulfillment: navigator.onLine ? 'kitchen' : 'handed_over',
                    shift_id: @js($shift->id),
                    cashier_id: @js($shift->user_id),
                    timestamp: new Date().toISOString(),
                    customer_name: this.customerName,
                    order_channel: this.orderSource,
                    payment_method: this.paymentMethod,
                    total_amount: this.calculateTotal(),
                    items: this.cart.map(item => ({ 
                        menu_id: item.id,
                        price: item.selling_price,
                        quantity: item.quantity, 
                        ice_level: item.ice_level, 
                        sugar_level: item.sugar_level 
                    }))
                };
                
                const engine = window.posOfflineEngine;
                try {
                    // Persist before sending so a closed tab can replay the same sale.
                    await engine.saveOfflineOrder(payload);
                } catch {
                    this.setNotice('Transaksi belum tersimpan. Periksa penyimpanan perangkat.');
                    this.loading = false;
                    return;
                }

                try {
                    if (navigator.onLine) {
                        const response = await fetch(@js(route('pos.store')), {
                            method:'POST',
                            headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':@js(csrf_token())},
                            body:JSON.stringify(payload)
                        });
                        if ([401,403,419,422].includes(response.status)) {
                            await engine.removeSyncedOrders([payload.client_id]);
                            const error = await response.json().catch(() => ({}));
                            this.setNotice(response.status === 422 ? (error.message || 'Periksa data pesanan.') : 'Masuk kembali sebelum pembayaran.');
                            return;
                        }
                        if (!response.ok) throw new Error('Belum terkonfirmasi');
                        const result = await response.json();
                        if (!result.success) throw new Error('Belum terkonfirmasi');
                        await engine.removeSyncedOrders([payload.client_id]);
                        this.setNotice('Tercatat · '+result.invoice_number);
                        this.fetchActiveQueue();
                    } else {
                        this.setNotice('Tersimpan di perangkat · '+payload.client_id);
                    }
                    this.clearCart();
                    this.customerName = '';
                } catch {
                    this.clearCart();
                    this.customerName = '';
                    this.setNotice('Menunggu konfirmasi server · '+payload.client_id);
                } finally {
                    this.loading = false;
                    await this.updatePendingCount();
                }
            },

            // ==========================================
            // SHIFT CLOSING METHODS
            // ==========================================
            async openClosingModal() {
                this.closingSuccessData = null;
                this.closingLoading = false;
                this.showClosingModal = true;

                try {
                    const res = await fetch("{{ route('pos.shift_summary') }}");
                    const data = await res.json();
                    if (data.success) {
                        this.shiftSummary = data.data;
                    }
                } catch (e) {
                    console.error("Gagal menarik data shift summary", e);
                }
            },

            get expectedCashInDrawer() {
                const opening = parseFloat(this.closingForm.opening_cash) || 0;
                const systemCash = parseFloat(this.shiftSummary.system_cash_sales) || 0;
                return opening + systemCash;
            },

            get calculatedDiff() {
                const physical = parseFloat(this.closingForm.physical_cash_count) || 0;
                return physical - this.expectedCashInDrawer;
            },

            async submitClosingShift() {
                await this.updatePendingCount();
                if (this.pendingOrders.some(row => row.shift_id === @js($shift->id))) {
                    this.setNotice('Sinkronkan transaksi pada perangkat ini sebelum menutup shift.');
                    this.showClosingModal = false;
                    return;
                }
                if (this.closingForm.physical_cash_count === null || this.closingForm.physical_cash_count === undefined || this.closingForm.physical_cash_count === '') {
                    this.setNotice('Harap isi total uang fisik di laci kasir.');
                    return;
                }

                if (!confirm(`Konfirmasi Closing Shift?\nKas Seharusnya: ${this.formatRupiah(this.expectedCashInDrawer)}\nKas Fisik: ${this.formatRupiah(this.closingForm.physical_cash_count)}\nSelisih: ${(this.calculatedDiff > 0 ? '+' : '') + this.formatRupiah(this.calculatedDiff)}`)) {
                    return;
                }

                this.closingLoading = true;
                try {
                    const response = await fetch("{{ route('pos.close_shift') }}", {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            "Accept": "application/json",
                            "X-CSRF-TOKEN": "{{ csrf_token() }}"
                        },
                        body: JSON.stringify({...this.closingForm, shift_id:this.shiftSummary.shift_id})
                    });

                    const result = await response.json();
                    if (result.success) {
                        this.closingSuccessData = result.data;
                        sessionStorage.removeItem('pos-shift');
                    } else {
                        this.setNotice('Gagal closing shift: ' + result.message);
                    }
                } catch (e) {
                    this.setNotice('Koneksi terputus saat submit closing.');
                } finally {
                    this.closingLoading = false;
                }
            }
        }
    }
</script>
@endsection
