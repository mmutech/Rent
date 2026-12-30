<?php

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->timestamp('reservation_expires_at')->nullable()->after('status');
            $table->index(['status', 'reservation_expires_at'], 'bookings_reservation_expiry_index');
            $table->enum('status', [
                Booking::STATUS_PENDING,
                Booking::STATUS_CONFIRMED,
                Booking::STATUS_CANCELLED,
                Booking::STATUS_EXPIRED,
            ])->default(Booking::STATUS_PENDING)->change();
        });

        DB::table('bookings')
            ->where('status', Booking::STATUS_PENDING)
            ->whereNull('reservation_expires_at')
            ->orderBy('id')
            ->chunkById(200, function ($bookings): void {
                foreach ($bookings as $booking) {
                    DB::table('bookings')
                        ->where('id', $booking->id)
                        ->update([
                            'reservation_expires_at' => CarbonImmutable::parse($booking->created_at)
                                ->addMinutes(Booking::RESERVATION_DURATION_MINUTES),
                        ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('bookings')
            ->where('status', Booking::STATUS_EXPIRED)
            ->update([
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_at' => now()->toDateString(),
            ]);

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('bookings_reservation_expiry_index');
            $table->dropColumn('reservation_expires_at');
            $table->enum('status', [
                Booking::STATUS_PENDING,
                Booking::STATUS_CONFIRMED,
                Booking::STATUS_CANCELLED,
            ])->default(Booking::STATUS_PENDING)->change();
        });
    }
};
