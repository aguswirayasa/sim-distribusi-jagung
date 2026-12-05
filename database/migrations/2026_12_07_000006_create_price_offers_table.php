<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->decimal('price_per_kg', 15, 2);
            $table->decimal('total_amount', 15, 2);
            $table->date('valid_until');
            $table->enum('status', ['pending', 'accepted', 'rejected', 'superseded', 'expired'])->default('pending');
            $table->text('admin_note')->nullable();
            $table->text('reject_reason')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('offered_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['status', 'valid_until']); // expireOffers()
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_offers');
    }
};
