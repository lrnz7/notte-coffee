<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\CashFlow;
use App\Traits\FilterableByDate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    use FilterableByDate;

    public function index(Request $request)
    {
        // 0. Resolve Filter Tanggal
        $dateFilter = $this->resolveDateFilter($request);

        // 1. Base Query Pesanan yang Berjalan/Selesai
        $completedOrdersQuery = Order::whereIn('status', ['completed', 'processing']);
        $this->applyDateFilter($completedOrdersQuery, $dateFilter, 'created_at');

        // Gross Revenue / Total Penjualan Kotor
        $grossRevenue = (clone $completedOrdersQuery)->sum('total_amount');
        $totalRevenue = $grossRevenue;
        // Snapshot HPP
        $totalHpp = (clone $completedOrdersQuery)->selectRaw('SUM(CASE WHEN total_hpp > 0 THEN total_hpp ELSE total_cogs END) as aggregate')->value('aggregate') ?? 0;
        
        // 1a. Gross Profit
        $grossProfit = $grossRevenue - $totalHpp;

        // 1b. Operational Expenditure (Opex) dengan Filter Tanggal
        $opexQuery = CashFlow::whereIn('type', ['expense', 'outflow'])
            ->where('category', '!=', 'Material Restock')
            ->whereNotIn('category', ['Belanja Bahan Baku','Refund']);
        $this->applyDateFilter($opexQuery, $dateFilter, 'created_at');
        $opex = $opexQuery->sum('amount');

        // 1c. Net Profit = Gross Profit - Opex
        $netProfit = $grossProfit - $opex;

        // 1d. Omnichannel Split (Sesuai rentang tanggal)
        $omnichannelSplit = (clone $completedOrdersQuery)
            ->selectRaw('COALESCE(order_channel, order_source) as channel, SUM(total_amount) as total_sales, COUNT(*) as order_count')
            ->groupBy('channel')
            ->get()
            ->keyBy('channel');

        // 2. Chart Visual: Trend Penjualan vs Pengeluaran
        $chartData = $this->generateChartTrendData(
            $dateFilter,
            Order::whereIn('status', ['completed', 'processing']),
            CashFlow::whereIn('type', ['expense', 'outflow'])->where('category', '!=', 'Material Restock')
        );

        // 3. Total Transaksi (Sesuai Filter)
        $totalOrdersQuery = Order::query();
        $this->applyDateFilter($totalOrdersQuery, $dateFilter, 'created_at');
        $totalOrdersCount = $totalOrdersQuery->count();
        
        $pendingOrdersCount = Order::where('status', 'pending_payment')->count();

        // 4. Low Stock Alert (Bahan baku yang stoknya <= min_stock_alert)
        $lowStockMaterials = Ingredient::whereRaw('stock <= min_stock_alert')->get();

        // 5. Pesanan Terbaru
        $recentOrdersQuery = Order::latest()->take(30);
        $this->applyDateFilter($recentOrdersQuery, $dateFilter, 'created_at');
        $recentOrders = $recentOrdersQuery->get()->map(function ($order) {
            if (empty($order->order_source)) {
                if (str_contains($order->invoice_number, 'NOTTE-POS')) {
                    $order->order_source = 'pos';
                } else {
                    $order->order_source = 'online';
                }
            }
            return $order;
        });

        // 6. Ranking Menu Terlaris (filter periode independen via `menu_period`)
        $validPeriods = ['today', 'this_week', 'this_month', 'all_time'];
        $menuPeriod   = in_array($request->get('menu_period'), $validPeriods)
                            ? $request->get('menu_period')
                            : 'today';

        $topMenuQuery = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('menus',  'order_items.menu_id',  '=', 'menus.id')
            ->whereIn('orders.status', ['completed', 'processing'])
            ->select(
                'menus.id as menu_id',
                'menus.name as menu_name',
                'menus.category',
                DB::raw('SUM(order_items.quantity) as total_qty'),
                DB::raw('SUM(order_items.quantity * order_items.price_at_purchase) as total_sales')
            )
            ->groupBy('menus.id', 'menus.name', 'menus.category');

        // Terapkan filter tanggal sesuai periode yang dipilih
        switch ($menuPeriod) {
            case 'today':
                $topMenuQuery->whereDate('orders.created_at', Carbon::today());
                break;
            case 'this_week':
                $topMenuQuery->whereBetween('orders.created_at', [
                    Carbon::now()->startOfWeek(),
                    Carbon::now()->endOfWeek(),
                ]);
                break;
            case 'this_month':
                $topMenuQuery
                    ->whereMonth('orders.created_at', Carbon::now()->month)
                    ->whereYear('orders.created_at',  Carbon::now()->year);
                break;
            case 'all_time':
            default:
                // Tanpa filter tanggal
                break;
        }

        $topSellingMenus = $topMenuQuery
            ->orderByDesc('total_qty')
            ->take(10)
            ->get();

        return view('admin.dashboard', compact(
            'grossRevenue',
            'totalRevenue',
            'totalHpp',
            'grossProfit',
            'opex',
            'netProfit',
            'omnichannelSplit',
            'chartData',
            'totalOrdersCount',
            'pendingOrdersCount',
            'lowStockMaterials',
            'recentOrders',
            'dateFilter',
            'topSellingMenus',
            'menuPeriod'
        ));
    }
}