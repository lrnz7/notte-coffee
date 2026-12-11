<dl class="space-y-1.5 text-xs">
    @forelse($omnichannelSplit as $channel => $sales)
        <div class="flex justify-between">
            <dt>{{ config("notte.channel_labels.$channel", $channel) }}</dt>
            <dd class="font-mono tabular-nums">Rp{{ number_format($sales->total_sales, 0, ',', '.') }}</dd>
        </div>
    @empty
        <dd>Belum ada penjualan dalam periode ini.</dd>
    @endforelse
</dl>
