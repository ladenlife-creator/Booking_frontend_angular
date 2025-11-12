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
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('category')->index(); // system, application, performance, etc.
            $table->string('key')->index(); // maintenance_mode, app_name, etc.
            $table->text('value')->nullable(); // JSON ou string do valor
            $table->string('type')->default('string'); // string, boolean, integer, json, array
            $table->text('description')->nullable(); // Descrição da configuração
            $table->boolean('is_encrypted')->default(false); // Se o valor deve ser criptografado
            $table->timestamp('last_modified_at')->nullable();
            $table->unsignedBigInteger('last_modified_by')->nullable();
            $table->timestamps();

            // Índices compostos
            $table->unique(['category', 'key'], 'unique_category_key');

            // Foreign key para usuário que modificou
            $table->foreign('last_modified_by')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
