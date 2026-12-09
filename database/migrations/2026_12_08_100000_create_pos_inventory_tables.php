<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Punto de venta físico + control de inventario por sucursal.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
        | Usuarios: sucursal a la que pertenecen (null = sin sucursal / todas).
        */
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('branch_id')
                ->nullable()
                ->after('id')
                ->constrained('branches')
                ->nullOnDelete();

            $table->boolean('is_active')->default(true)->after('password');
        });

        /*
        | Sucursales: prefijo corto para folios.
        */
        Schema::table('branches', function (Blueprint $table) {
            $table->string('code', 10)->nullable()->unique()->after('slug');
        });

        /*
        | Productos: datos de catálogo para perfumería.
        */
        Schema::table('products', function (Blueprint $table) {
            $table->string('code', 50)->nullable()->unique()->after('id');
            $table->string('category', 100)->nullable()->after('description');
            $table->string('unit', 20)->default('pza')->after('category');
            $table->unsignedInteger('min_stock')->default(0)->after('stock');
        });

        /*
        | Existencias por sucursal.
        */
        Schema::create('branch_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->integer('stock')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });

        /*
        | Historial de movimientos (kárdex).
        */
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            // entrada | ajuste | merma | venta | cancelacion | traspaso_salida | traspaso_entrada
            $table->string('type', 30);
            $table->integer('quantity'); // con signo: + entra, - sale
            $table->integer('stock_before');
            $table->integer('stock_after');

            $table->nullableMorphs('reference');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'product_id', 'created_at']);
            $table->index(['type', 'created_at']);
        });

        /*
        | Cierres diarios por sucursal.
        */
        Schema::create('cash_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->date('closing_date');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->unsignedInteger('sales_count')->default(0);
            $table->unsignedInteger('cancelled_count')->default(0);
            $table->unsignedInteger('items_count')->default(0);

            $table->decimal('total_sales', 12, 2)->default(0);
            $table->decimal('total_discount', 12, 2)->default(0);
            $table->decimal('cash_total', 12, 2)->default(0);
            $table->decimal('card_total', 12, 2)->default(0);
            $table->decimal('transfer_total', 12, 2)->default(0);
            $table->decimal('other_total', 12, 2)->default(0);
            $table->json('payment_totals')->nullable();
            $table->json('seller_totals')->nullable();

            $table->decimal('opening_cash', 12, 2)->default(0);
            $table->decimal('cash_expected', 12, 2)->default(0);
            $table->decimal('cash_counted', 12, 2)->default(0);
            $table->decimal('difference', 12, 2)->default(0);

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'closing_date']);
        });

        /*
        | Ventas: sucursal, vendedor, captura, cierre y cancelación.
        */
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('folio')
                ->constrained('branches')->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->after('branch_id')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->after('seller_id')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('cash_closing_id')->nullable()->after('created_by')
                ->constrained('cash_closings')->nullOnDelete();

            $table->decimal('cash_received', 10, 2)->nullable()->after('total');
            $table->decimal('change_given', 10, 2)->default(0)->after('cash_received');

            $table->timestamp('cancelled_at')->nullable()->after('sold_at');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')
                ->constrained('users')->nullOnDelete();

            $table->index(['branch_id', 'sold_at']);
        });

        /*
        | Solicitudes de cancelación (requieren aprobación).
        */
        Schema::create('sale_cancellation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');

            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        /*
        | Traspasos entre sucursales (requieren aprobación).
        */
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('folio')->unique();
            $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();

            $table->string('status', 20)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('sale_cancellation_requests');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['branch_id', 'sold_at']);
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropConstrainedForeignId('cash_closing_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('seller_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['cash_received', 'change_given', 'cancelled_at']);
        });

        Schema::dropIfExists('cash_closings');
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('branch_stocks');

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'category', 'unit', 'min_stock']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn('is_active');
        });
    }
};
