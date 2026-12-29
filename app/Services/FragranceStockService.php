<?php

namespace App\Services;

use App\Models\Aroma;
use App\Models\FragranceBottle;
use App\Models\FragranceLocationOrder;
use App\Models\FragranceMovement;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Gramos de fragancia por sucursal, guardados frasco por frasco.
 * Único punto donde cambian los gramos de un frasco; cada cambio deja un movimiento.
 * Debe llamarse dentro de una transacción.
 */
class FragranceStockService
{
    /**
     * Gramos de fragancia que lleva una línea de venta.
     * Productos en gramos: la cantidad. Resto: gramos por pieza × piezas. Sin fragancia: 0.
     */
    public static function gramsFor(Product $product, int $quantity): float
    {
        if (! $product->is_refillable) {
            return 0.0;
        }

        if ($product->unit === 'g') {
            return (float) $quantity;
        }

        return round((float) $product->fragrance_grams * $quantity, 2);
    }

    /** Gramos disponibles de una fragancia en la sucursal. */
    public function available(int $branchId, int $aromaId): float
    {
        return round((float) FragranceBottle::query()
            ->where('branch_id', $branchId)
            ->where('aroma_id', $aromaId)
            ->sum('grams'), 2);
    }

    /**
     * Descuenta gramos de los frascos de la fragancia.
     * Primero los frascos "En uso" y luego los demás según el orden de uso de los lugares
     * (se acomoda en Fragancias); en cada lugar, el de menos gramos primero.
     * Si uno no alcanza, se completa con el siguiente.
     * El frasco que se vacía pasa a "Terminado" y, si ya no queda ninguno en uso, el siguiente pasa a "En uso".
     * Con 0 g (producto sin gramos capturados) no descuenta, pero la fragancia debe tener stock.
     *
     * @return string|null Aviso para el vendedor cuando se terminó un frasco.
     */
    public function consume(int $branchId, int $aromaId, float $grams, ?Model $reference = null, ?string $notes = null, ?int $userId = null): ?string
    {
        $this->ensureTransaction();
        $grams = max(round($grams, 2), 0.0);

        $order = FragranceLocationOrder::ordered();
        $places = implode(', ', array_fill(0, count($order), '?'));

        $bottles = FragranceBottle::query()
            ->where('branch_id', $branchId)
            ->where('aroma_id', $aromaId)
            ->where('grams', '>', 0)
            // FIELD da 0 a un lugar fuera de la lista: esos van al final.
            ->orderByRaw("FIELD(location, {$places}) = 0", $order)
            ->orderByRaw("FIELD(location, {$places})", $order)
            ->orderBy('grams')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $available = round($bottles->sum('grams'), 2);

        if ($available + 0.001 < max($grams, 0.01)) {
            $aroma = Aroma::find($aromaId);

            throw new RuntimeException($grams > 0
                ? sprintf('No se puede rellenar con %s %s por falta de stock: hay %s g y se necesitan %s g.', $aroma?->code, $aroma?->name, self::format($available), self::format($grams))
                : sprintf('No se puede rellenar con %s %s: no hay stock de esta fragancia.', $aroma?->code, $aroma?->name));
        }

        $pending = $grams;

        foreach ($bottles as $bottle) {
            if ($pending <= 0) {
                break;
            }

            $take = round(min($bottle->grams, $pending), 2);
            $this->change($bottle, -$take, 'venta', $reference, $notes, $userId);
            $pending = round($pending - $take, 2);
        }

        return $grams > 0 ? $this->rotate($bottles, $aromaId, $reference, $userId) : null;
    }

    /**
     * Después de vender: los frascos vacíos pasan a "Terminado" y el siguiente con gramos a "En uso".
     * Los frascos sin gramos capturados no entran, porque no se sabe cuánto tienen.
     *
     * @param  Collection<int, FragranceBottle>  $bottles  Frascos que tenían gramos, en el orden en que se usan.
     */
    private function rotate(Collection $bottles, int $aromaId, ?Model $reference, ?int $userId): ?string
    {
        $empty = $bottles->filter(fn (FragranceBottle $b) => $b->grams <= 0);
        $empty->each(fn (FragranceBottle $b) => $this->relocate($b, 'terminado', $reference, $userId));

        $left = $bottles->filter(fn (FragranceBottle $b) => $b->grams > 0);
        $next = $left->contains('location', 'en_uso') ? null : $left->first();
        $from = $next ? (FragranceBottle::LOCATIONS[$next->location] ?? $next->location) : null;

        if ($next) {
            $this->relocate($next, 'en_uso', $reference, $userId);
        }

        if ($empty->isEmpty()) {
            return null;
        }

        $aroma = Aroma::find($aromaId);

        return "Se terminó un frasco de {$aroma?->code} {$aroma?->name}. ".match (true) {
            $next !== null => "Ahora está en uso uno de \"{$from}\" con ".self::format($next->grams).' g.',
            $left->isNotEmpty() => 'Sigue el otro que está en uso.',
            default => 'Ya no quedan frascos con gramos.',
        };
    }

    /** Cambia el lugar del frasco y lo deja en el historial (los gramos no cambian). */
    private function relocate(FragranceBottle $bottle, string $location, ?Model $reference, ?int $userId): void
    {
        if ($bottle->location === $location) {
            return;
        }

        $label = fn (string $key) => FragranceBottle::LOCATIONS[$key] ?? $key;
        $notes = "Automático: de {$label($bottle->location)} a {$label($location)}";

        $bottle->update(['location' => $location]);

        FragranceMovement::create([
            'branch_id' => $bottle->branch_id,
            'aroma_id' => $bottle->aroma_id,
            'fragrance_bottle_id' => $bottle->id,
            'user_id' => $userId,
            'type' => 'lugar',
            'grams' => 0,
            'grams_before' => $bottle->grams,
            'grams_after' => $bottle->grams,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'notes' => $notes,
        ]);
    }

    /**
     * Regresa a cada frasco los gramos que se le descontaron por una venta (cancelación).
     */
    public function restore(Model $reference, ?string $notes = null, ?int $userId = null): void
    {
        $this->ensureTransaction();

        $sold = FragranceMovement::query()
            ->where('reference_type', $reference->getMorphClass())
            ->where('reference_id', $reference->getKey())
            ->where('type', 'venta')
            ->get();

        foreach ($sold as $movement) {
            $bottle = $movement->fragrance_bottle_id
                ? FragranceBottle::query()->lockForUpdate()->find($movement->fragrance_bottle_id)
                : null;

            // Si el frasco ya se dio de baja, los gramos vuelven a uno nuevo en la misma sucursal.
            $bottle ??= FragranceBottle::create([
                'branch_id' => $movement->branch_id,
                'aroma_id' => $movement->aroma_id,
                'location' => 'nuevos',
                'grams' => 0,
                'notes' => 'Creado por cancelación',
            ]);

            $this->change($bottle, abs($movement->grams), 'cancelacion', $reference, $notes, $userId);

            // Un frasco terminado que recupera gramos vuelve a estar en uso.
            if ($bottle->location === 'terminado') {
                $this->relocate($bottle, 'en_uso', $reference, $userId);
            }
        }
    }

    /** Frasco nuevo con sus gramos. */
    public function addBottle(int $branchId, int $aromaId, string $location, float $grams, ?string $notes, ?int $userId): FragranceBottle
    {
        $this->ensureTransaction();

        $bottle = FragranceBottle::create([
            'branch_id' => $branchId,
            'aroma_id' => $aromaId,
            'location' => $location,
            'grams' => 0,
            'notes' => $notes,
        ]);

        if ($grams > 0) {
            $this->change($bottle, $grams, 'entrada', null, 'Frasco nuevo', $userId);
        }

        return $bottle;
    }

    /** Deja el frasco con los gramos pesados en la báscula. */
    public function setGrams(FragranceBottle $bottle, float $grams, ?string $notes, ?int $userId): void
    {
        $this->ensureTransaction();
        $bottle = FragranceBottle::query()->lockForUpdate()->findOrFail($bottle->id);
        $diff = round($grams - $bottle->grams, 2);

        if (abs($diff) >= 0.01) {
            $this->change($bottle, $diff, 'ajuste', null, $notes, $userId);
        }
    }

    /** Da de baja el frasco (vacío o perdido): sus gramos salen del inventario. */
    public function removeBottle(FragranceBottle $bottle, ?int $userId): void
    {
        $this->ensureTransaction();
        $bottle = FragranceBottle::query()->lockForUpdate()->findOrFail($bottle->id);

        $this->change($bottle, -$bottle->grams, 'baja', null, 'Frasco dado de baja', $userId, force: true);
        $bottle->delete();
    }

    public static function format(float $grams): string
    {
        return rtrim(rtrim(number_format($grams, 2, '.', ','), '0'), '.');
    }

    private function change(FragranceBottle $bottle, float $grams, string $type, ?Model $reference, ?string $notes, ?int $userId, bool $force = false): void
    {
        $before = round((float) $bottle->grams, 2);
        $after = round($before + $grams, 2);

        if ($after < 0) {
            throw new RuntimeException('Un frasco no puede quedar con gramos negativos.');
        }

        $bottle->update(['grams' => $after]);

        if (abs($grams) < 0.001 && ! $force) {
            return;
        }

        FragranceMovement::create([
            'branch_id' => $bottle->branch_id,
            'aroma_id' => $bottle->aroma_id,
            'fragrance_bottle_id' => $bottle->id,
            'user_id' => $userId,
            'type' => $type,
            'grams' => round($grams, 2),
            'grams_before' => $before,
            'grams_after' => $after,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'notes' => $notes,
        ]);
    }

    private function ensureTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('FragranceStockService debe ejecutarse dentro de una transacción.');
        }
    }
}
