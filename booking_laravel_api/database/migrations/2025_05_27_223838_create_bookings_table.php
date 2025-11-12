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
        // Booking Statuses
        Schema::create('booking_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('color_hex', 7)->default('#0066CC');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_final')->default(false); // completed, cancelled, etc.
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index('slug');
            $table->index('is_active');
        });

        // Bookings
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->foreignId('customer_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('location_id')->constrained()->onDelete('cascade');
            $table->foreignId('staff_id')->constrained()->onDelete('cascade');
            $table->foreignId('service_id')->constrained()->onDelete('cascade');
            $table->float('rating')->nullable();
            $table->foreignId('booking_status_id')->constrained()->onDelete('cascade');
            $table->string('booking_number')->unique();
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            $table->integer('duration'); // in minutes
            $table->decimal('price', 10, 2);
            $table->decimal('deposit_paid', 10, 2)->default(0);
            $table->decimal('total_paid', 10, 2)->default(0);
            $table->text('customer_notes')->nullable();
            $table->text('staff_notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->json('metadata')->nullable(); // additional custom data
            $table->timestamps();

            $table->index(['tenant_id', 'booking_status_id']);
            $table->index(['staff_id', 'start_time']);
            $table->index(['location_id', 'start_time']);
            $table->index(['customer_id', 'start_time']);
            $table->index('start_time');
            $table->index('booking_number');
        });

        // Booking History for status changes
        Schema::create('booking_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->onDelete('cascade');
            $table->foreignId('booking_status_id')->constrained();
            $table->foreignId('changed_by')->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamp('changed_at')->useCurrent();
            $table->timestamps();

            $table->index(['booking_id', 'changed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('booking_histories');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_statuses');
    }
};