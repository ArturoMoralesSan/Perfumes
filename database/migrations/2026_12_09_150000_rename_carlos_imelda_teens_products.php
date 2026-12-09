<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Los envases se nombran como en las notas de venta: C. (Carlos), I. (Imelda) y T. (Teens).
 */
return new class extends Migration
{
    private array $names = ['CARLOS' => 'C.', 'IMELDA' => 'I.', 'TEENS' => 'T.'];

    private array $categories = ['Perfume Carlos' => 'Perfume C.', 'Perfume Imelda' => 'Perfume I.', 'Perfume Teens' => 'Perfume T.'];

    public function up(): void
    {
        $this->rename($this->names, $this->categories);
    }

    public function down(): void
    {
        $this->rename(array_flip($this->names), array_flip($this->categories));
    }

    private function rename(array $names, array $categories): void
    {
        foreach ($names as $from => $to) {
            DB::table('products')->where('name', 'like', $from.' %')->get(['id', 'name'])->each(function ($p) use ($from, $to) {
                $name = $to.substr($p->name, strlen($from));
                DB::table('products')->where('id', $p->id)->update(['name' => $name, 'slug' => Str::slug($name)]);
            });
        }

        foreach ($categories as $from => $to) {
            DB::table('products')->where('category', $from)->update(['category' => $to]);
        }
    }
};
