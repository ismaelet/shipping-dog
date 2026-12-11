<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nexi_payments', fn (Blueprint $table) => $table->boolean('build_email_supplied')->default(false));
    }

    public function down(): void
    {
        Schema::table('nexi_payments', fn (Blueprint $table) => $table->dropColumn('build_email_supplied'));
    }
};
