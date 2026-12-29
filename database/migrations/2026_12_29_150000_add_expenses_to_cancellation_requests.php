<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Las solicitudes de cancelación pueden ser de una venta o de un gasto. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('date');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('sale_cancellation_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('sale_id')->nullable()->change();
            $table->foreignId('expense_id')->nullable()->after('sale_id')->constrained('expenses')->cascadeOnDelete();
        });

        // Aquí (y no solo en el seeder) para no volver a sincronizar los roles ya configurados.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => 'expenses.cancel-request', 'guard_name' => 'web']);

        Role::query()
            ->whereIn('name', ['encargado', 'vendedor'])
            ->where('guard_name', 'web')
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'expenses.cancel-request')->where('guard_name', 'web')->first()?->delete();
        DB::table('sale_cancellation_requests')->whereNull('sale_id')->delete();

        Schema::table('sale_cancellation_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_id');
            $table->unsignedBigInteger('sale_id')->nullable(false)->change();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn('cancelled_at');
        });
    }
};
