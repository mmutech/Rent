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
        Schema::create('payment_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('driver');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('mode')->default('sandbox');
            $table->string('public_key')->nullable();
            $table->text('secret_key')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->string('base_url')->nullable();
            $table->json('config')->nullable();
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->string('gateway_reference')->nullable()->after('reference_number');
            $table->foreignId('payment_provider_id')
                ->nullable()
                ->after('payment_method')
                ->constrained('payment_providers')
                ->nullOnDelete();
            $table->json('gateway_response')->nullable()->after('notes');
            $table->timestamp('paid_at')->nullable()->after('status');
            $table->index('gateway_reference', 'payments_gateway_reference_index');
            $table->index(['payment_provider_id', 'status'], 'payments_provider_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_gateway_reference_index');
            $table->dropIndex('payments_provider_status_index');
            $table->dropConstrainedForeignId('payment_provider_id');
            $table->dropColumn(['gateway_reference', 'gateway_response', 'paid_at']);
        });

        Schema::dropIfExists('payment_providers');
    }
};
