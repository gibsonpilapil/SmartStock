<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ValidationService
{
    /**
     * Validate product data with custom rules
     */
    public static function validateProduct(array $data, $isUpdate = false, $storeOwnerId = null)
    {
        // Barcode uniqueness is per store (composite unique on
        // products.user_id + barcode), not global: another store may
        // legitimately carry a product with the same barcode.
        //
        // On CREATE there is deliberately no unique rule at all: a barcode
        // (or name) that already exists in the caller's own store is not an
        // error — ProductController merges the quantity into the existing
        // product instead of creating a duplicate.
        //
        // On UPDATE the barcode must still be unique within the product's
        // own store, ignoring the product being edited.
        $barcodeRule = 'nullable|string|max:64';

        if ($isUpdate && isset($data['id'])) {
            $unique = Rule::unique('products', 'barcode')->ignore($data['id']);

            if ($storeOwnerId !== null) {
                $unique->where('user_id', $storeOwnerId);
            }

            $barcodeRule = ['nullable', 'string', 'max:64', $unique];
        }

        $rules = [
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'quantity' => 'required|integer|min:0',
            'unit_price' => 'required|numeric|min:0|max:999999.99',
            'unit' => 'required|string|max:50',
            'max_stock' => 'nullable|integer|min:1|max:999999',
            'min_stock' => 'nullable|integer|min:0|max:999999',
            'expiry_date' => 'nullable|date',
            'barcode' => $barcodeRule,
        ];

        $messages = [
            'name.required' => 'Product name is required.',
            'name.max' => 'Product name cannot exceed 255 characters.',
            'category_id.required' => 'Please select a category.',
            'category_id.exists' => 'Selected category does not exist.',
            'quantity.required' => 'Quantity is required.',
            'quantity.integer' => 'Quantity must be a whole number.',
            'quantity.min' => 'Quantity cannot be negative.',
            'unit_price.required' => 'Unit price is required.',
            'unit_price.numeric' => 'Unit price must be a valid number.',
            'unit_price.min' => 'Unit price cannot be negative.',
            'unit_price.max' => 'Unit price cannot exceed ₱999,999.99.',
            'unit.required' => 'Unit is required.',
            'unit.max' => 'Unit cannot exceed 50 characters.',
            'max_stock.integer' => 'Max stock must be a whole number.',
            'max_stock.min' => 'Max stock must be at least 1.',
            'min_stock.integer' => 'Min stock must be a whole number.',
            'min_stock.min' => 'Min stock cannot be negative.',
        ];

        $validator = Validator::make($data, $rules, $messages);

        // Custom validation: min_stock should not be greater than max_stock
        $validator->after(function ($validator) use ($data) {
            if (isset($data['min_stock']) && isset($data['max_stock'])) {
                if ($data['min_stock'] > $data['max_stock']) {
                    $validator->errors()->add('min_stock', 'Minimum stock cannot be greater than maximum stock.');
                }
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * Validate transaction data with custom rules
     */
    public static function validateTransaction(array $data)
    {
        $rules = [
            'product_id' => 'required|exists:products,id',
            'type' => 'required|in:stock_in,stock_out',
            'quantity' => 'required|integer|min:1|max:999999',
            'notes' => 'nullable|string|max:1000',
        ];

        $messages = [
            'product_id.required' => 'Please select a product.',
            'product_id.exists' => 'Selected product does not exist.',
            'type.required' => 'Transaction type is required.',
            'type.in' => 'Invalid transaction type.',
            'quantity.required' => 'Quantity is required.',
            'quantity.integer' => 'Quantity must be a whole number.',
            'quantity.min' => 'Quantity must be at least 1.',
            'quantity.max' => 'Quantity cannot exceed 999,999.',
            'notes.max' => 'Notes cannot exceed 1000 characters.',
        ];

        $validator = Validator::make($data, $rules, $messages);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * Validate user data with custom rules
     */
    public static function validateUser(array $data, $isUpdate = false)
    {
        $rules = [
            'name' => 'required|string|max:255',
            'email' => $isUpdate ? 'required|email|unique:users,email,' . ($data['id'] ?? 0) : 'required|email|unique:users',
            'phone' => 'required|string|max:20',
            'role' => 'required|in:Admin,Manager,Cashier',
            'status' => 'required|in:Active,Inactive',
            'password' => $isUpdate ? 'nullable|min:8|confirmed' : 'required|min:8|confirmed',
        ];

        $messages = [
            'name.required' => 'Full name is required.',
            'name.max' => 'Full name cannot exceed 255 characters.',
            'email.required' => 'Email address is required.',
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'This email address is already registered.',
            'phone.required' => 'Phone number is required.',
            'phone.max' => 'Phone number cannot exceed 20 characters.',
            'role.required' => 'User role is required.',
            'role.in' => 'Invalid user role.',
            'status.required' => 'User status is required.',
            'status.in' => 'Invalid user status.',
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least 8 characters long.',
            'password.confirmed' => 'Password confirmation does not match.',
        ];

        $validator = Validator::make($data, $rules, $messages);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * Validate category data with custom rules
     */
    public static function validateCategory(array $data, $isUpdate = false)
    {
        $rules = [
            'name' => $isUpdate ? 'required|string|max:255|unique:categories,name,' . ($data['id'] ?? 0) : 'required|string|max:255|unique:categories',
            'description' => 'nullable|string|max:1000',
        ];

        $messages = [
            'name.required' => 'Category name is required.',
            'name.max' => 'Category name cannot exceed 255 characters.',
            'name.unique' => 'Category name already exists.',
            'description.max' => 'Description cannot exceed 1000 characters.',
        ];

        $validator = Validator::make($data, $rules, $messages);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }
}
