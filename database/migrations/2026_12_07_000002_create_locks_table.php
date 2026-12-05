<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Named mutex rows. StockService locks the `stock` row with
        // SELECT ... FOR UPDATE so that every write touching available stock
        // runs one at a time (see StockService::lockLedger()).
        Schema::create('locks', function (Blueprint $table) {
            $table->string('name', 50)->primary();
        });

        DB::table('locks')->insert(['name' => 'stock']);
    }

    public function down(): void
    {
        Schema::dropIfExists('locks');
    }
};
