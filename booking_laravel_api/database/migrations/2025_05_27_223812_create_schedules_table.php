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
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->morphs('schedulable');
            $table->enum('type', ['regular', 'exception', 'holiday', 'break']);
            $table->tinyInteger('day_of_week')->nullable(); // 0=Sunday, 1=Monday, etc.
            $table->date('specific_date')->nullable(); // for exceptions/holidays
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_available')->default(true); // false for breaks/holidays
            $table->text('notes')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'schedulable_type', 'schedulable_id']);
            $table->index(['day_of_week', 'is_available']);
            $table->index(['specific_date', 'is_available']);
            $table->index(['effective_from', 'effective_until']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};