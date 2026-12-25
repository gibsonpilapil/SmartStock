<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Category;

class CategorySeeder extends Seeder
{
    public function run()
    {
        $categories = [
            'Beverages',
            'Snacks',
            'Meals',
            'Desserts',
            'Supplies',
            'Others',
            'Softdrinks',
            'Coffee',
            'Instant',
            'Water',
        ];
        
        foreach ($categories as $category) {
            Category::firstOrCreate(['name' => $category]);
        }
    }
}