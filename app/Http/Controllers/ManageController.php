<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\StockAdjustment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ManageController extends Controller
{
    // ==================== PRODUCT ENDPOINTS ====================

    /**
     * Get all active products (not deleted)
     */
    public function getProducts()
    {
        try {
            $products = Product::with('category')
                ->where('is_deleted', 0)
                ->get()
                ->map(function ($product) {
                    return [
                        'product_id' => $product->product_id,
                        'type' => $product->type,
                        'category_id' => $product->category_id,
                        'category_name' => $product->category?->category_name,
                        'supplier' => $product->supplier,
                        'weight' => $product->weight,
                        'price' => $product->price,
                        'expiry_date' => $product->expiry_date?->format('Y-m-d'),
                        'stock_alert' => $product->stock_alert,
                        'is_deleted' => (string) $product->is_deleted,
                    ];
                });

            return response()->json($products);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to fetch products'], 500);
        }
    }

    /**
     * Get all products including deleted ones
     */
    public function getProductsWithDeleted()
    {
        try {
            $products = Product::with('category')
                ->get()
                ->map(function ($product) {
                    return [
                        'product_id' => $product->product_id,
                        'type' => $product->type,
                        'category_id' => $product->category_id,
                        'category_name' => $product->category?->category_name,
                        'supplier' => $product->supplier,
                        'weight' => $product->weight,
                        'price' => $product->price,
                        'expiry_date' => $product->expiry_date?->format('Y-m-d'),
                        'stock_alert' => $product->stock_alert,
                        'is_deleted' => (string) $product->is_deleted,
                    ];
                });

            return response()->json($products);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to fetch products'], 500);
        }
    }

    /**
     * Create a new product
     */
    public function createProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|string|max:100',
            'supplier' => 'required|string|max:100',
            'weight' => 'required|numeric|min:0.01',
            'price' => 'required|numeric|min:0.01',
            'expiry_date' => 'required|date|after_or_equal:today',
            'stock_alert' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'message' => $validator->errors()->first()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $categoryId = $request->category_id;

            // If custom category is provided, create it
            if ($request->category_id === 'custom' && $request->customCategory) {
                $category = Category::firstOrCreate(
                    ['category_name' => trim($request->customCategory)]
                );
                $categoryId = $category->category_id;
            }

            // Check if product with same type and supplier already exists (not deleted)
            $existingProduct = Product::where('type', $request->type)
                ->where('supplier', $request->supplier)
                ->where('is_deleted', 0)
                ->first();

            if ($existingProduct) {
                DB::rollBack();
                return response()->json([
                    'error' => 'A product with this type and supplier already exists'
                ], 409);
            }

            $product = Product::create([
                'type' => $request->type,
                'category_id' => $categoryId,
                'supplier' => $request->supplier,
                'weight' => $request->weight,
                'price' => $request->price,
                'expiry_date' => $request->expiry_date,
                'stock_alert' => $request->stock_alert ?? 10.00,
                'is_deleted' => 0,
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Product created successfully',
                'product' => $product
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Failed to create product',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update an existing product
     */
    public function updateProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,product_id',
            'type' => 'required|string|max:100',
            'supplier' => 'required|string|max:100',
            'price' => 'required|numeric|min:0.01',
            'expiry_date' => 'required|date|after_or_equal:today',
            'stock_alert' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'message' => $validator->errors()->first()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $product = Product::findOrFail($request->product_id);

            $categoryId = $request->category_id;

            // If custom category is provided, create it
            if ($request->category_id === 'custom' && $request->customCategory) {
                $category = Category::firstOrCreate(
                    ['category_name' => trim($request->customCategory)]
                );
                $categoryId = $category->category_id;
            }

            // Check for duplicate (excluding current product)
            $existingProduct = Product::where('type', $request->type)
                ->where('supplier', $request->supplier)
                ->where('product_id', '!=', $request->product_id)
                ->where('is_deleted', 0)
                ->first();

            if ($existingProduct) {
                DB::rollBack();
                return response()->json([
                    'error' => 'A product with this type and supplier already exists'
                ], 409);
            }

            $product->update([
                'type' => $request->type,
                'category_id' => $categoryId,
                'supplier' => $request->supplier,
                'price' => $request->price,
                'expiry_date' => $request->expiry_date,
                'stock_alert' => $request->stock_alert ?? $product->stock_alert,
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Product updated successfully',
                'product' => $product
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Failed to update product',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Soft delete a product
     */
    public function deleteProduct($id)
    {
        try {
            $product = Product::findOrFail($id);
            $product->update(['is_deleted' => 1]);

            return response()->json([
                'message' => 'Product removed successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to remove product',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Restore a soft deleted product
     */
    public function restoreProduct($id)
    {
        try {
            $product = Product::findOrFail($id);
            $product->update(['is_deleted' => 0]);

            return response()->json([
                'message' => 'Product restored successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to restore product',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update product statuses (placeholder for frontend compatibility)
     */
    public function updateProductStatuses()
    {
        // This is handled by the database view, but we return success for frontend
        return response()->json(['message' => 'Statuses updated']);
    }

    // ==================== CATEGORY ENDPOINTS ====================

    /**
     * Get all categories
     */
    public function getCategories()
    {
        try {
            $categories = Category::all();
            return response()->json($categories);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to fetch categories'], 500);
        }
    }

    // ==================== STOCK ADJUSTMENT ENDPOINTS ====================

    /**
     * Create a stock adjustment
     */
    public function createStockAdjustment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,product_id',
            'reason' => 'required|string|in:add,remove',
            'quantity_change' => 'required|numeric',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'message' => $validator->errors()->first()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $product = Product::findOrFail($request->product_id);
            $quantityChange = $request->quantity_change;

            // Validate that we're not removing more than available
            if ($quantityChange < 0 && abs($quantityChange) > $product->weight) {
                DB::rollBack();
                return response()->json([
                    'error' => 'Cannot remove more stock than available'
                ], 422);
            }

            // Create stock adjustment record
            StockAdjustment::create([
                'product_id' => $request->product_id,
                'quantity_change' => $quantityChange,
                'reason' => $request->reason,
                'notes' => $request->notes,
            ]);

            // Update product weight
            $newWeight = $product->weight + $quantityChange;
            $product->update(['weight' => max(0, $newWeight)]);

            DB::commit();

            return response()->json([
                'message' => 'Stock adjustment created successfully',
                'new_weight' => $product->weight
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Failed to create stock adjustment',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
