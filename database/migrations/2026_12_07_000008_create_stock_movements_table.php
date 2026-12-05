<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['in', 'out', 'adjustment']);
            // Positive for in/out; signed for adjustment.
            $table->decimal('qty_kg', 12, 2);
            $table->date('moved_at');
            $table->string('source_note')->nullable();
            // Unique: a shipment has at most one stock-out row (R5 idempotency).
            $table->foreignId('shipment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['type', 'moved_at']);
            $table->index('moved_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
