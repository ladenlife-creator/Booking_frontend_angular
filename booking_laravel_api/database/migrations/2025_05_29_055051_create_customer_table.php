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
        // Criar tabela customers com estrutura multi-tenant
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('set null');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('secondary_phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->enum('gender', ['male', 'female', 'other', 'prefer_not_to_say'])->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->boolean('is_global')->default(false); // Se é um customer global (não vinculado a tenant específico)
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index(['phone']);
            $table->index(['email']);
            $table->index(['is_global']);
            $table->index(['first_name', 'last_name']);
        });

        // Criar tabela pivot para relacionamento many-to-many entre customers e tenants
        Schema::create('customer_tenants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->string('customer_number')->nullable(); // Número do cliente específico para este tenant
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active');
            $table->text('notes')->nullable(); // Notas específicas para este tenant
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamps();

            // Garantir que um customer não seja duplicado no mesmo tenant
            $table->unique(['customer_id', 'tenant_id']);

            // Indexes
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'customer_number']);
            $table->index(['customer_id', 'tenant_id']);
            $table->index(['customer_number']);
        });

        // Criar tabela customer_addresses com suporte a endereços globais
        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->onDelete('cascade');
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['home', 'work', 'billing', 'shipping', 'other'])->default('home');
            $table->string('street_address');
            $table->string('city', 100);
            $table->string('state', 100);
            $table->string('postal_code', 20);
            $table->string('country', 50)->default('MZ');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_global')->default(false); // Se é endereço global (acessível por todos os tenants)
            $table->timestamps();

            // Indexes
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['customer_id', 'is_default']);
            $table->index(['customer_id', 'type']);
            $table->index(['customer_id', 'is_global']);
            $table->index(['is_global']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customer_tenants');
        Schema::dropIfExists('customers');
    }
};