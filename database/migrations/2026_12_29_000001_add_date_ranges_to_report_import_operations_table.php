<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_import_operations', function (Blueprint $table): void {
            $table->date('order_date_from')->nullable();
            $table->date('order_date_to')->nullable();
            $table->date('income_date_from')->nullable();
            $table->date('income_date_to')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('report_import_operations', function (Blueprint $table): void {
            $table->dropColumn(['order_date_from', 'order_date_to', 'income_date_from', 'income_date_to']);
        });
    }
};
