<?php

namespace App\Traits;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait FilterableByDate
{
    /**
     * Parse date filter from request and return start/end date strings and label.
     */
    public function resolveDateFilter(Request $request): array
    {
        $request->validate(['start_date' => 'nullable|date_format:Y-m-d', 'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date']);
        $range = $request->get('date_range', 'this_month');
        $startDate = null;
        $endDate = null;
        $label = 'Bulan Ini';

        switch ($range) {
            case 'today':
                $startDate = Carbon::today()->startOfDay();
                $endDate = Carbon::today()->endOfDay();
                $label = 'Hari Ini ('.Carbon::today()->format('d M Y').')';
                break;

            case 'this_week':
                $startDate = Carbon::now()->startOfWeek();
                $endDate = Carbon::now()->endOfWeek();
                $label = 'Minggu Ini ('.$startDate->format('d M').' - '.$endDate->format('d M Y').')';
                break;

            case 'this_month':
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
                $label = 'Bulan Ini ('.Carbon::now()->format('F Y').')';
                break;

            case 'this_year':
                $startDate = Carbon::now()->startOfYear();
                $endDate = Carbon::now()->endOfYear();
                $label = 'Tahun Ini ('.Carbon::now()->format('Y').')';
                break;

            case 'all_time':
                $startDate = null;
                $endDate = null;
                $label = 'Semua Waktu';
                break;

            case 'custom':
                if ($request->filled('start_date') && $request->filled('end_date')) {
                    $startDate = Carbon::parse($request->start_date)->startOfDay();
                    $endDate = Carbon::parse($request->end_date)->endOfDay();
                    $label = $startDate->format('d M Y').' - '.$endDate->format('d M Y');
                } else {
                    $range = 'this_month';
                    $startDate = Carbon::now()->startOfMonth();
                    $endDate = Carbon::now()->endOfMonth();
                    $label = 'Bulan Ini ('.Carbon::now()->format('F Y').')';
                }
                break;

            default:
                $range = 'this_month';
                $startDate = Carbon::now()->startOfMonth();
                $endDate = Carbon::now()->endOfMonth();
                $label = 'Bulan Ini ('.Carbon::now()->format('F Y').')';
                break;
        }

        return [
            'range' => $range,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'label' => $label,
            'raw_start' => $request->get('start_date', ''),
            'raw_end' => $request->get('end_date', ''),
        ];
    }

    /**
     * Apply date range filter to an Eloquent/Query builder.
     */
    public function applyDateFilter($query, array $dateFilter, string $column = 'created_at')
    {
        if (! empty($dateFilter['start_date']) && ! empty($dateFilter['end_date'])) {
            $timestamp = $column === 'created_at' && $query->getModel() instanceof Order
                ? DB::raw('COALESCE(sold_at, created_at)') : $column;
            $query->whereBetween($timestamp, [$dateFilter['start_date'], $dateFilter['end_date']]);
        }

        return $query;
    }

    /**
     * Generate dynamic chart intervals based on the active date filter.
     */
    public function generateChartTrendData(array $dateFilter, $orderQueryBuilder, $cashFlowQueryBuilder): array
    {
        $range = $dateFilter['range'];
        $start = $dateFilter['start_date'] ?? now()->startOfMonth()->subMonths(5);
        $end = $dateFilter['end_date'] ?? now()->endOfMonth();
        $monthly = in_array($range, ['this_year', 'all_time']) || ($range === 'custom' && $start->diffInDays($end) > 31);
        $hourly = $range === 'today';
        $length = $hourly ? 13 : ($monthly ? 7 : 10);
        $format = $hourly ? 'Y-m-d H' : ($monthly ? 'Y-m' : 'Y-m-d');

        // One grouped read per series. Missing intervals receive zero below.
        $aggregate = function ($query, $column, $time) use ($start, $end, $length) {
            $bucket = "substr($time, 1, $length)";

            return (clone $query)->whereBetween(DB::raw($time), [$start, $end])
                ->selectRaw("$bucket AS bucket, SUM($column) AS amount")->groupByRaw($bucket)->pluck('amount', 'bucket');
        };
        $revenues = $aggregate($orderQueryBuilder, 'total_amount', 'COALESCE(sold_at, created_at)');
        $expenses = $aggregate($cashFlowQueryBuilder, 'amount', 'created_at');
        $series = ['labels' => [], 'revenues' => [], 'expenses' => []];
        $cursor = $monthly ? $start->copy()->startOfMonth() : $start->copy();
        while ($cursor->lte($end)) {
            $key = $cursor->format($format);
            $series['labels'][] = $cursor->format($hourly ? 'H:00' : ($monthly ? 'M Y' : 'd M'));
            $series['revenues'][] = (float) ($revenues[$key] ?? 0);
            $series['expenses'][] = (float) ($expenses[$key] ?? 0);
            if ($hourly) {
                $cursor->addHour();
            } elseif ($monthly) {
                $cursor->addMonthNoOverflow();
            } else {
                $cursor->addDay();
            }
        }

        return $series;
    }
}
