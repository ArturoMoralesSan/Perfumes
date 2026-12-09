<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Terminal Mercado Pago Point: cada sucursal puede tener una terminal asignada
 * y cada cobro enviado a la terminal queda registrado aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('mp_terminal_id')->nullable()->after('is_active');
            $table->boolean('mp_terminal_enabled')->default(false)->after('mp_terminal_id');
        });

        Schema::create('point_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->string('terminal_id');
            $table->string('external_reference', 64)->unique();
            $table->string('order_id')->nullable()->unique();
            $table->string('payment_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('status', 30)->default('created');
            $table->string('status_detail', 60)->nullable();
            $table->string('payment_method')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_payments');

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['mp_terminal_id', 'mp_terminal_enabled']);
        });
    }
};
