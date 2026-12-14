<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            // Retain the stock ID on paid lines after the inventory row is deleted.
            $table->unsignedBigInteger('inventory_item_id')->nullable()->unique();
            $table->timestamp('inventory_reserved_until')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropUnique(['inventory_item_id']);
            $table->dropIndex(['inventory_reserved_until']);
            $table->dropColumn(['inventory_item_id', 'inventory_reserved_until']);
        });
    }
};
