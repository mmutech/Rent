<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone')->nullable()->change();
            $table->string('address')->nullable()->change();
            $table->string('nin')->nullable()->change();
        });

        // Standardize monetary precision across the domain.
        Schema::table('properties', function (Blueprint $table): void {
            $table->decimal('amount', 15, 2)->change();
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->decimal('total_price', 15, 2)->change();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->decimal('amount', 15, 2)->change();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->decimal('amount', 15, 2)->change();
        });

        Schema::table('renewals', function (Blueprint $table): void {
            $table->decimal('new_rent_amount', 15, 2)->change();
        });

        // Referential integrity for core relationships.
        Schema::table('compounds', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->unsignedBigInteger('updated_by')->nullable()->change();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('property_categories', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->unsignedBigInteger('updated_by')->nullable()->change();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('properties', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->unsignedBigInteger('updated_by')->nullable()->change();
            $table->foreign('compound_id')->references('id')->on('compounds')->restrictOnDelete();
            $table->foreign('category_id')->references('id')->on('property_categories')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedBigInteger('updated_by')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('agent_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->foreign('booking_id')->references('id')->on('bookings')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreign('booking_id')->references('id')->on('bookings')->restrictOnDelete();
        });

        Schema::table('leases', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->unsignedBigInteger('updated_by')->nullable()->change();
            $table->foreign('booking_id')->references('id')->on('bookings')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('maintenance_requests', function (Blueprint $table): void {
            $table->foreign('unit_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('renewals', function (Blueprint $table): void {
            $table->foreign('booking_id')->references('id')->on('bookings')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->foreign('property_id')->references('id')->on('properties')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('property_images', function (Blueprint $table): void {
            $table->foreign('property_id')->references('id')->on('properties')->cascadeOnDelete();
        });

        Schema::table('next_of_kin', function (Blueprint $table): void {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('next_of_kin', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
        });

        Schema::table('property_images', function (Blueprint $table): void {
            $table->dropForeign(['property_id']);
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropForeign(['property_id', 'user_id']);
        });

        Schema::table('renewals', function (Blueprint $table): void {
            $table->dropForeign(['booking_id', 'user_id']);
        });

        Schema::table('maintenance_requests', function (Blueprint $table): void {
            $table->dropForeign(['unit_id', 'user_id']);
        });

        Schema::table('leases', function (Blueprint $table): void {
            $table->dropForeign(['booking_id', 'created_by', 'updated_by']);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign(['booking_id']);
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign(['booking_id', 'user_id']);
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropForeign(['user_id', 'property_id', 'agent_id', 'updated_by']);
            $table->decimal('total_price', 8, 2)->change();
        });

        Schema::table('properties', function (Blueprint $table): void {
            $table->dropForeign(['compound_id', 'category_id', 'created_by', 'updated_by']);
            $table->double('amount')->change();
        });

        Schema::table('property_categories', function (Blueprint $table): void {
            $table->dropForeign(['created_by', 'updated_by']);
        });

        Schema::table('compounds', function (Blueprint $table): void {
            $table->dropForeign(['created_by', 'updated_by']);
        });

        Schema::table('renewals', function (Blueprint $table): void {
            $table->decimal('new_rent_amount', 8, 2)->change();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->decimal('amount', 8, 2)->change();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->decimal('amount', 8, 2)->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone')->nullable(false)->change();
            $table->string('address')->nullable(false)->change();
            $table->string('nin')->nullable(false)->change();
        });
    }
};
