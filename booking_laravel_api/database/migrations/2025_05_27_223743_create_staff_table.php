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
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('title')->nullable();
            $table->text('bio')->nullable();
            $table->json('specialties')->nullable();
            $table->json('certifications')->nullable();
            $table->decimal('hourly_rate', 8, 2)->nullable();
            $table->decimal('commission_rate', 5, 2)->default(0); // percentage
            $table->date('hire_date')->nullable();
            $table->string('employee_id')->nullable();
            $table->json('availability_preferences')->nullable();
            $table->boolean('accepts_walk_ins')->default(true);
            $table->integer('max_bookings_per_day')->nullable();
            $table->string('color_hex', 7)->default('#0066CC'); // for calendar display
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
            $table->index('user_id');
            $table->unique(['tenant_id', 'employee_id']);
        });

        // Staff Service pivot table
        Schema::create('staff_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained()->onDelete('cascade');
            $table->foreignId('service_id')->constrained()->onDelete('cascade');
            $table->decimal('custom_price', 10, 2)->nullable(); // override service price
            $table->integer('custom_duration')->nullable(); // override service duration
            $table->timestamps();

            $table->unique(['staff_id', 'service_id']);
        });

        // Staff Location pivot table
        Schema::create('staff_location', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained()->onDelete('cascade');
            $table->foreignId('location_id')->constrained()->onDelete('cascade');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['staff_id', 'location_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_location');
        Schema::dropIfExists('staff_service');
        Schema::dropIfExists('staff');
    }
};