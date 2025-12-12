<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Get dashboard summary data
     */
    public function getDashboardData()
    {
        try {
            // Get total active products count
            $totalProducts = Product::where('is_deleted', 0)->count();

            // Get low stock count (products at or below alert level)
            $lowStockCount = Product::where('is_deleted', 0)
                ->whereRaw('weight <= stock_alert')
                ->count();

            // Get today's sales
            $todayStart = Carbon::today()->startOfDay();
            $todayEnd = Carbon::today()->endOfDay();

            $todaySales = Sale::whereBetween('sale_date', [$todayStart, $todayEnd])->get();
            $todaySalesCount = $todaySales->count();
            $todaySalesAmount = $todaySales->sum('total_amount');

            // Calculate total inventory value
            $inventoryValue = Product::where('is_deleted', 0)
                ->selectRaw('SUM(weight * price) as total_value')
                ->value('total_value') ?? 0;

            // Get last 7 days sales
            $last7DaysSales = [];
            for ($i = 6; $i >= 0; $i--) {
                $date = Carbon::today()->subDays($i);
                $dateStr = $date->format('Y-m-d');

                $daySales = Sale::whereDate('sale_date', $date)->sum('total_amount');

                $last7DaysSales[] = [
                    'date' => $dateStr,
                    'sales_amount' => $daySales
                ];
            }

            // Get top 5 products sold in last 30 days
            $last30Days = Carbon::today()->subDays(30);

            $topProducts = SaleItem::select(
                'products.product_id',
                'products.type',
                'categories.category_name',
                DB::raw('SUM(sale_items.quantity) as total_quantity'),
                DB::raw('SUM(sale_items.quantity * sale_items.price_per_kg) as total_revenue')
            )
                ->join('sales', 'sale_items.sale_id', '=', 'sales.sale_id')
                ->join('products', 'sale_items.product_id', '=', 'products.product_id')
                ->leftJoin('categories', 'products.category_id', '=', 'categories.category_id')
                ->where('sales.sale_date', '>=', $last30Days)
                ->groupBy('products.product_id', 'products.type', 'categories.category_name')
                ->orderBy('total_revenue', 'desc')
                ->limit(5)
                ->get();

            // Get low stock items details
            $lowStockItems = Product::select(
                'product_id',
                'type',
                'weight',
                'stock_alert',
                'price'
            )
                ->where('is_deleted', 0)
                ->whereRaw('weight <= stock_alert')
                ->orderBy('weight', 'asc')
                ->limit(10)
                ->get();

            return response()->json([
                'total_products' => $totalProducts,
                'low_stock_count' => $lowStockCount,
                'today_sales_count' => $todaySalesCount,
                'today_sales_amount' => $todaySalesAmount,
                'inventory_value' => $inventoryValue,
                'last_7_days_sales' => $last7DaysSales,
                'top_products' => $topProducts,
                'low_stock_items' => $lowStockItems
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch dashboard data',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get quick statistics
     */
    public function getQuickStats()
    {
        try {
            $totalProducts = Product::where('is_deleted', 0)->count();
            $lowStockCount = Product::where('is_deleted', 0)
                ->whereRaw('weight <= stock_alert')
                ->count();

            $todayStart = Carbon::today()->startOfDay();
            $todayEnd = Carbon::today()->endOfDay();
            $todaySalesCount = Sale::whereBetween('sale_date', [$todayStart, $todayEnd])->count();

            $inventoryValue = Product::where('is_deleted', 0)
                ->selectRaw('SUM(weight * price) as total_value')
                ->value('total_value') ?? 0;

            return response()->json([
                'total_products' => $totalProducts,
                'low_stock_count' => $lowStockCount,
                'today_sales_count' => $todaySalesCount,
                'inventory_value' => $inventoryValue
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch quick stats',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
