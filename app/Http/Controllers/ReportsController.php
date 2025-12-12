<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\Category;
use App\Models\StockAdjustment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    /**
     * Get sales report with filters
     */
    public function getSalesReport(Request $request)
    {
        try {
            $startDate = $request->input('start_date', now()->toDateString());
            $endDate = $request->input('end_date', now()->toDateString());
            $categoryId = $request->input('category_id');
            $receiptNo = $request->input('receipt_no');

            // Build sales query
            $salesQuery = Sale::with(['saleItems.product.category'])
                ->whereBetween('sale_date', [
                    $startDate . ' 00:00:00',
                    $endDate . ' 23:59:59'
                ]);

            // Filter by receipt number if provided
            if ($receiptNo) {
                $salesQuery->where('receipt_no', 'like', '%' . $receiptNo . '%');
            }

            // Filter by category if provided
            if ($categoryId) {
                $salesQuery->whereHas('saleItems.product', function ($q) use ($categoryId) {
                    $q->where('category_id', $categoryId);
                });
            }

            $sales = $salesQuery->orderBy('sale_date', 'desc')->get();

            // Calculate summary
            $summary = [
                'total_sales' => $sales->count(),
                'total_revenue' => $sales->sum('total_amount')
            ];

            // Get top selling products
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
                ->whereBetween('sales.sale_date', [
                    $startDate . ' 00:00:00',
                    $endDate . ' 23:59:59'
                ])
                ->when($categoryId, function ($q) use ($categoryId) {
                    return $q->where('products.category_id', $categoryId);
                })
                ->groupBy('products.product_id', 'products.type', 'categories.category_name')
                ->orderBy('total_revenue', 'desc')
                ->limit(10)
                ->get();

            // Format detailed sales
            $detailedSales = $sales->map(function ($sale) {
                return [
                    'sale_id' => $sale->sale_id,
                    'receipt_no' => $sale->receipt_no,
                    'sale_date' => $sale->sale_date->format('Y-m-d H:i:s'),
                    'total_amount' => $sale->total_amount,
                    'discount' => $sale->discount,
                    'amount_paid' => $sale->amount_paid
                ];
            });

            return response()->json([
                'summary' => $summary,
                'top_products' => $topProducts,
                'detailed_sales' => $detailedSales
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to generate sales report',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get inventory report
     */
    public function getInventoryReport(Request $request)
    {
        try {
            $products = Product::select(
                'products.product_id',
                'products.type',
                'products.supplier',
                'products.weight as current_stock',
                'products.price',
                'products.expiry_date',
                'products.stock_alert',
                'categories.category_name',
                DB::raw('(products.weight * products.price) as inventory_value')
            )
                ->leftJoin('categories', 'products.category_id', '=', 'categories.category_id')
                ->where('products.is_deleted', 0)
                ->orderBy('products.type')
                ->get();

            // Calculate summary
            $totalItems = $products->count();
            $totalValue = $products->sum('inventory_value');
            $lowStockCount = $products->filter(function ($product) {
                return $product->current_stock <= $product->stock_alert;
            })->count();

            $summary = [
                'total_items' => $totalItems,
                'total_value' => $totalValue,
                'low_stock_count' => $lowStockCount
            ];

            return response()->json([
                'summary' => $summary,
                'products' => $products
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to generate inventory report',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get stock adjustments report
     */
    public function getStockAdjustmentsReport(Request $request)
    {
        try {
            $startDate = $request->input('start_date', now()->toDateString());
            $endDate = $request->input('end_date', now()->toDateString());
            $productId = $request->input('product_id');
            $reason = $request->input('reason');

            // Build adjustments query
            $adjustmentsQuery = StockAdjustment::select(
                'stock_adjustments.*',
                'products.type as product_name',
                'categories.category_name'
            )
                ->join('products', 'stock_adjustments.product_id', '=', 'products.product_id')
                ->leftJoin('categories', 'products.category_id', '=', 'categories.category_id')
                ->whereBetween('stock_adjustments.adjustment_date', [
                    $startDate . ' 00:00:00',
                    $endDate . ' 23:59:59'
                ]);

            // Filter by product if provided
            if ($productId) {
                $adjustmentsQuery->where('stock_adjustments.product_id', $productId);
            }

            // Filter by reason if provided
            if ($reason) {
                $adjustmentsQuery->where('stock_adjustments.reason', $reason);
            }

            $adjustments = $adjustmentsQuery->orderBy('stock_adjustments.adjustment_date', 'desc')->get();

            // Calculate summary
            $totalAdjustments = $adjustments->count();
            $totalAdditions = $adjustments->where('quantity_change', '>', 0)->sum('quantity_change');
            $totalReductions = abs($adjustments->where('quantity_change', '<', 0)->sum('quantity_change'));
            $affectedProducts = $adjustments->pluck('product_id')->unique()->count();

            $summary = [
                'total_adjustments' => $totalAdjustments,
                'total_additions' => $totalAdditions,
                'total_reductions' => $totalReductions,
                'affected_products' => $affectedProducts
            ];

            // Get top adjusted products
            $topProducts = StockAdjustment::select(
                'products.product_id',
                'products.type',
                'categories.category_name',
                DB::raw('COUNT(*) as adjustment_count'),
                DB::raw('SUM(stock_adjustments.quantity_change) as net_change'),
                DB::raw('SUM(CASE WHEN stock_adjustments.quantity_change > 0 THEN stock_adjustments.quantity_change ELSE 0 END) as additions'),
                DB::raw('SUM(CASE WHEN stock_adjustments.quantity_change < 0 THEN stock_adjustments.quantity_change ELSE 0 END) as reductions')
            )
                ->join('products', 'stock_adjustments.product_id', '=', 'products.product_id')
                ->leftJoin('categories', 'products.category_id', '=', 'categories.category_id')
                ->whereBetween('stock_adjustments.adjustment_date', [
                    $startDate . ' 00:00:00',
                    $endDate . ' 23:59:59'
                ])
                ->when($productId, function ($q) use ($productId) {
                    return $q->where('stock_adjustments.product_id', $productId);
                })
                ->when($reason, function ($q) use ($reason) {
                    return $q->where('stock_adjustments.reason', $reason);
                })
                ->groupBy('products.product_id', 'products.type', 'categories.category_name')
                ->orderBy('adjustment_count', 'desc')
                ->limit(10)
                ->get();

            return response()->json([
                'summary' => $summary,
                'top_products' => $topProducts,
                'adjustments' => $adjustments
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to generate stock adjustments report',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get report based on type
     */
    public function getReport(Request $request, $type)
    {
        switch ($type) {
            case 'sales':
                return $this->getSalesReport($request);
            case 'inventory':
                return $this->getInventoryReport($request);
            case 'stock_adjustments':
                return $this->getStockAdjustmentsReport($request);
            default:
                return response()->json([
                    'error' => 'Invalid report type'
                ], 400);
        }
    }
}
