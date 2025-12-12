<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class POSController extends Controller
{
    /**
     * Create a new sale transaction
     */
    public function createSale(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'receipt_no' => 'required|string|max:50|unique:sales,receipt_no',
            'total_amount' => 'required|numeric|min:0',
            'amount_paid' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0|max:100',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,product_id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.price_per_kg' => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'message' => $validator->errors()->first()
            ], 422);
        }

        // Validate amount paid is sufficient
        if ($request->amount_paid < $request->total_amount) {
            return response()->json([
                'error' => 'Insufficient payment',
                'message' => 'Amount paid is less than total amount'
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Validate stock availability for all items
            foreach ($request->items as $item) {
                $product = Product::findOrFail($item['product_id']);

                if ($product->is_deleted == 1) {
                    DB::rollBack();
                    return response()->json([
                        'error' => 'Product unavailable',
                        'message' => "Product '{$product->type}' has been removed from inventory"
                    ], 422);
                }

                if ($item['quantity'] > $product->weight) {
                    DB::rollBack();
                    return response()->json([
                        'error' => 'Insufficient stock',
                        'message' => "Not enough stock for '{$product->type}'. Available: {$product->weight} kg, Requested: {$item['quantity']} kg"
                    ], 422);
                }
            }

            // Create the sale
            $sale = Sale::create([
                'receipt_no' => $request->receipt_no,
                'discount' => $request->discount ?? 0,
                'total_amount' => $request->total_amount,
                'amount_paid' => $request->amount_paid,
            ]);

            // Create sale items and update product stock
            foreach ($request->items as $item) {
                // Create sale item
                SaleItem::create([
                    'sale_id' => $sale->sale_id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'price_per_kg' => $item['price_per_kg'],
                ]);

                // Update product stock
                $product = Product::findOrFail($item['product_id']);
                $newWeight = $product->weight - $item['quantity'];
                $product->update(['weight' => max(0, $newWeight)]);
            }

            DB::commit();

            // Calculate change amount
            $changeAmount = $request->amount_paid - $request->total_amount;

            return response()->json([
                'message' => 'Sale completed successfully',
                'sale_id' => $sale->sale_id,
                'receipt_no' => $sale->receipt_no,
                'total_amount' => $sale->total_amount,
                'amount_paid' => $sale->amount_paid,
                'change_amount' => $changeAmount,
                'discount' => $sale->discount,
                'sale_date' => $sale->sale_date
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Sale failed',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all sales
     */
    public function getAllSales()
    {
        try {
            $sales = Sale::with(['saleItems.product'])
                ->orderBy('sale_date', 'desc')
                ->get()
                ->map(function ($sale) {
                    return [
                        'sale_id' => $sale->sale_id,
                        'receipt_no' => $sale->receipt_no,
                        'discount' => $sale->discount,
                        'total_amount' => $sale->total_amount,
                        'amount_paid' => $sale->amount_paid,
                        'change_amount' => $sale->amount_paid - $sale->total_amount,
                        'sale_date' => $sale->sale_date->format('Y-m-d H:i:s'),
                        'items' => $sale->saleItems->map(function ($item) {
                            return [
                                'sale_item_id' => $item->sale_item_id,
                                'product_id' => $item->product_id,
                                'product_type' => $item->product?->type,
                                'quantity' => $item->quantity,
                                'price_per_kg' => $item->price_per_kg,
                                'item_total' => $item->quantity * $item->price_per_kg,
                            ];
                        })
                    ];
                });

            return response()->json($sales);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch sales',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get a specific sale by ID
     */
    public function getSale($id)
    {
        try {
            $sale = Sale::with(['saleItems.product'])->findOrFail($id);

            return response()->json([
                'sale_id' => $sale->sale_id,
                'receipt_no' => $sale->receipt_no,
                'discount' => $sale->discount,
                'total_amount' => $sale->total_amount,
                'amount_paid' => $sale->amount_paid,
                'change_amount' => $sale->amount_paid - $sale->total_amount,
                'sale_date' => $sale->sale_date->format('Y-m-d H:i:s'),
                'items' => $sale->saleItems->map(function ($item) {
                    return [
                        'sale_item_id' => $item->sale_item_id,
                        'product_id' => $item->product_id,
                        'product_type' => $item->product?->type,
                        'supplier' => $item->product?->supplier,
                        'quantity' => $item->quantity,
                        'price_per_kg' => $item->price_per_kg,
                        'item_total' => $item->quantity * $item->price_per_kg,
                    ];
                })
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Sale not found',
                'message' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Get sales summary/statistics
     */
    public function getSalesSummary()
    {
        try {
            $totalSales = Sale::count();
            $totalRevenue = Sale::sum('total_amount');
            $todaysSales = Sale::whereDate('sale_date', today())->count();
            $todaysRevenue = Sale::whereDate('sale_date', today())->sum('total_amount');

            return response()->json([
                'total_sales' => $totalSales,
                'total_revenue' => $totalRevenue,
                'todays_sales' => $todaysSales,
                'todays_revenue' => $todaysRevenue
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch summary',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
