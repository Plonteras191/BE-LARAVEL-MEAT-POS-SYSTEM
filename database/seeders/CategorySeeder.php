<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('categories')->insert([
            ['category_name' => 'Beef', 'created_at' => now(), 'updated_at' => now()],
            ['category_name' => 'Pork', 'created_at' => now(), 'updated_at' => now()],
            ['category_name' => 'Chicken', 'created_at' => now(), 'updated_at' => now()],
            ['category_name' => 'Seafood', 'created_at' => now(), 'updated_at' => now()],
            ['category_name' => 'Lamb', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
