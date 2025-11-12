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
        Schema::create('tenant_role_has_permissions', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('role_id');
            $table->foreign(['tenant_id', 'role_id'])
            ->references(['tenant_id', 'role_id'])
            ->on('tenant_roles')
            ->onDelete('cascade');
            $table->foreignId('permission_id');
            $table->foreign(['tenant_id', 'permission_id'])
            ->references(['tenant_id', 'permission_id'])
            ->on('tenant_permissions')
            ->onDelete('cascade');
            $table->primary(['tenant_id', 'role_id', 'permission_id'], 'tenant_role_has_permissions_pkey');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_role_has_permissions');
    }
};
