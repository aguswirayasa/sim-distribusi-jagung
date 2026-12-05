<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // ORD-2612-0001
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->decimal('qty_kg', 12, 2);
            $table->string('destination_regency', 100);
            $table->text('destination_address');
            $table->date('requested_date')->nullable();
            $table->enum('status', [
                'menunggu_penawaran', 'ditawarkan', 'ditolak_pembeli', 'disetujui',
                'dijadwalkan', 'dalam_pengiriman', 'selesai', 'dibatalkan',
            ])->default('menunggu_penawaran');
            // Null until the buyer accepts an offer (R3).
            $table->decimal('agreed_price_per_kg', 15, 2)->nullable();
            $table->decimal('total_amount', 15, 2)->nullable();
            $table->text('notes')->nullable();
            // Who entered it: the buyer, or the admin for a phone order (A-15).
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('destination_regency');
            $table->index('requested_date');
            $table->index('approved_at');
            $table->index('created_at');
            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
