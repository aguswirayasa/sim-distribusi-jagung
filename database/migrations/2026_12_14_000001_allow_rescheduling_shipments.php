<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One *active* shipment per order, instead of one shipment row per order.
 *
 * M1 made shipments.order_id unique (Q2: one shipment per order). A
 * cancelled shipment keeps its row (cancelled_at is set, for the order's
 * history), so that index made it impossible to schedule the same order
 * again: ShipmentService::reschedule() (a truck breaks down, a driver is
 * ill) cancels the scheduled row and inserts a new one with a new KRM code,
 * and schedule() must accept an approved order whose only shipment was
 * cancelled.
 *
 * The rule is now enforced by a unique index on a generated column that
 * holds order_id only while the row is not cancelled (NULL otherwise, and
 * NULLs never collide). This works the same on MySQL 8 (index on a virtual
 * column) and SQLite (index on a generated column). ShipmentService still
 * checks first under the order lock; the index is the last guard.
 *
 * MySQL needs an index on order_id for its foreign key, so a plain one is
 * added before the unique one is dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->index('order_id');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropUnique(['order_id']);
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->unsignedBigInteger('active_order_id')
                ->nullable()
                ->virtualAs('case when cancelled_at is null then order_id end');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->unique('active_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropUnique(['active_order_id']);
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn('active_order_id');
        });

        // Fails if an order already has a cancelled and an active shipment.
        Schema::table('shipments', function (Blueprint $table) {
            $table->unique('order_id');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['order_id']);
        });
    }
};
