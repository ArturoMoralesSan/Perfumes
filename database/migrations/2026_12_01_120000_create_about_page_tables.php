<?php

use App\Models\Link;
use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Página pública "Acerca" del sitio (historia de Sonríe Corriendo).
 *
 * Además de las tablas, registra el permiso "about.edit" y la entrada
 * del menú del admin sin tener que volver a correr los seeders (que
 * reinician los permisos de los roles).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('about_pages', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('text')->nullable();
            $table->string('hashtag', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('about_page_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('about_page_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('image');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['about_page_id', 'sort_order']);
        });

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('menus')) {
            return;
        }

        $permission = Permission::findOrCreate('about.edit', 'web');

        Role::query()
            ->where('name', 'Admin')
            ->where('guard_name', 'web')
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $menu = Menu::firstOrCreate(
            ['name' => 'Acerca'],
            ['icon' => 'BookOpen', 'order' => 8, 'route' => null, 'is_submenu' => true],
        );

        Link::updateOrCreate(
            ['menu_id' => $menu->id, 'name' => 'Página Acerca'],
            [
                'icon' => 'BookOpen',
                'order' => 1,
                'route' => 'admin.about.edit',
                'permission_id' => $permission->id,
            ],
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('menus')) {
            $menu = Menu::where('name', 'Acerca')->first();
            $menu?->links()->delete();
            $menu?->delete();
        }

        if (Schema::hasTable('permissions')) {
            Permission::where('name', 'about.edit')->where('guard_name', 'web')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        Schema::dropIfExists('about_page_images');
        Schema::dropIfExists('about_pages');
    }
};
