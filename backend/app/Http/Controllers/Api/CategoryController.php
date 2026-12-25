<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        // Tenant scoping: product counts reflect the caller's store only
        // (Admins see global counts).
        if ($user && $user->role !== 'Admin') {
            $categories = Category::withCount(['products' => function ($q) use ($user) {
                $q->forUser($user);
            }])->get();
        } else {
            $categories = Category::withCount('products')->get();
        }

        return response()->json([
            'success' => true,
            'data' => $categories
        ]);
    }

    public function store(Request $request)
    {
        if (!in_array($request->user()->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Administrators and Managers can create categories.'
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories',
        ]);

        $category = Category::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Category created successfully',
            'data' => $category
        ], 201);
    }

    public function show(Request $request, Category $category)
    {
        $user = $request->user();

        // Tenant scoping: categories are global, but the products inside
        // them belong to stores — only expose the caller's store's products
        // (Admins see all).
        if ($user && $user->role !== 'Admin') {
            $category->load(['products' => function ($q) use ($user) {
                $q->forUser($user);
            }]);
        } else {
            $category->load('products');
        }

        return response()->json([
            'success' => true,
            'data' => $category
        ]);
    }

    public function update(Request $request, Category $category)
    {
        if (!in_array($request->user()->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Administrators and Managers can update categories.'
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name,' . $category->id,
        ]);

        $category->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Category updated successfully',
            'data' => $category
        ]);
    }

    public function destroy(Request $request, Category $category)
    {
        if (!in_array($request->user()->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Administrators and Managers can delete categories.'
            ], 403);
        }

        if ($category->products()->count() > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete category with existing products'
            ], 400);
        }

        $category->delete();

        return response()->json([
            'success' => true,
            'message' => 'Category deleted successfully'
        ]);
    }
}