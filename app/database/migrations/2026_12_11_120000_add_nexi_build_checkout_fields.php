<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nexi_payments', function (Blueprint $table) {
            $table->string('checkout_mode', 10)->default('hpp');
            $table->text('build_session_id')->nullable();
            $table->text('build_fields')->nullable();
            $table->string('build_sri_hash')->nullable();
            $table->string('finalization_status', 20)->default('not_started');
            $table->text('build_redirect_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('nexi_payments', fn (Blueprint $table) => $table->dropColumn([
            'checkout_mode', 'build_session_id', 'build_fields', 'build_sri_hash',
            'finalization_status', 'build_redirect_url',
        ]));
    }
};
