<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
{
    DB::statement("
        CREATE VIEW product_status AS
        SELECT
            product_id,
            type,
            category_id,
            supplier,
            weight,
            price,
            expiry_date,
            stock_alert,
            is_deleted,
            CASE
                WHEN expiry_date IS NULL THEN 'fresh'
                WHEN expiry_date < CURDATE() THEN 'expired'
                WHEN expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY) THEN 'expiring'
                ELSE 'fresh'
            END AS status
        FROM products
    ");
}

public function down(): void
{
    DB::statement("DROP VIEW IF EXISTS product_status");
}
};
