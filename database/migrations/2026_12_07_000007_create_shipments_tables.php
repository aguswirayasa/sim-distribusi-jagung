<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // KRM-2612-0001
            // One shipment per order (open question Q2 default).
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            $table->date('scheduled_date');
            $table->enum('status', ['dijadwalkan', 'dalam_pengiriman', 'selesai'])->default('dijadwalkan');
            $table->timestamp('departed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            // Set when the order is cancelled before dispatch (R6). The status
            // keeps its three values (proposal rule 8); a cancelled shipment
            // no longer holds its vehicle or driver.
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('scheduled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('scheduled_date');
            $table->index('departed_at');
            $table->index(['vehicle_id', 'status']);
            $table->index(['driver_id', 'status']);
        });

        Schema::create('shipment_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['dijadwalkan', 'dalam_pengiriman', 'selesai']);
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('changed_at');
            $table->text('note')->nullable();

            $table->index(['shipment_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_status_logs');
        Schema::dropIfExists('shipments');
    }
};
