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

    /** Gramos de perfumol (fijador) que lleva una línea de venta. Los productos por gramo no llevan. */
    public static function perfumolFor(Product $product, int $quantity): float
    {
        if (! $product->is_refillable || $product->unit === 'g') {
            return 0.0;
        }

        return round((float) $product->perfumol_grams * $quantity, 2);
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
     * Descuenta gramos del frasco "En uso". Cuando se vacía pasa a "Terminado" y entra el siguiente
     * según el orden de uso de los lugares (se acomoda en Fragancias), de 240 g en 240 g.
     * Con 0 g (producto sin gramos capturados) no descuenta, pero la fragancia debe tener stock.
     *
     * @param  int|array<int, int>  $aromaIds  Varias claves solo para los fijadores: se toman como un mismo inventario.
     * @return string|null Aviso para el vendedor cuando se terminó un frasco.
     */
    public function consume(int $branchId, int|array $aromaIds, float $grams, ?Model $reference = null, ?string $notes = null, ?int $userId = null): ?string
    {
        $this->ensureTransaction();
        $grams = max(round($grams, 2), 0.0);
        $aromaIds = (array) $aromaIds;

        $bottles = $this->bottlesInOrder($branchId, $aromaIds);
        $available = round($bottles->sum('grams'), 2);

        if ($available + 0.001 < max($grams, 0.01)) {
            $aroma = Aroma::find($aromaIds[0]);

            throw new RuntimeException($grams > 0
                ? sprintf('No se puede rellenar con %s %s por falta de stock: hay %s g y se necesitan %s g.', $aroma?->code, $aroma?->name, self::format($available), self::format($grams))
                : sprintf('No se puede rellenar con %s %s: no hay stock de esta fragancia.', $aroma?->code, $aroma?->name));
        }

        if ($grams <= 0) {
            return null;
        }

        $pending = $grams;
        $finished = null;
        $opened = null;

        while (true) {
            $current = $bottles->first(fn (FragranceBottle $b) => $b->location === 'en_uso' && $b->grams > 0);

            if (! $current) {
                $opened = $this->openNext($bottles, $reference, $userId) ?? $opened;
                $current = $opened && $opened['bottle']->grams > 0 ? $opened['bottle'] : null;
            }

            if ($pending <= 0 || ! $current) {
                break;
            }

            $take = round(min($current->grams, $pending), 2);
            $this->change($current, -$take, 'venta', $reference, $notes, $userId);
            $pending = round($pending - $take, 2);

            if ($current->grams <= 0) {
                $this->relocate($current, 'terminado', $reference, $userId);
                $finished = $current;
            }
        }

        if (! $finished) {
            return $opened ? $this->openedNotice($opened) : null;
        }

        $aroma = Aroma::find($finished->aroma_id);
        $left = $bottles->contains(fn (FragranceBottle $b) => $b->grams > 0);

        return "Se terminó un frasco de {$aroma?->code} {$aroma?->name}. ".match (true) {
            $opened && $opened['bottle']->grams > 0 => "Ahora está en uso uno de \"{$opened['from']}\" con ".self::format($opened['bottle']->grams).' g.',
            $left => 'Sigue el otro que está en uso.',
            default => 'Ya no quedan frascos con gramos.',
        };
    }

    /**
     * Si lo que está "En uso" quedó en 0 g, pasa el siguiente sin esperar a una venta.
     *
     * @return string|null Aviso cuando pasó un frasco.
     */
    public function refillInUse(int $branchId, int $aromaId, ?int $userId = null): ?string
    {
        $this->ensureTransaction();
        $bottles = $this->bottlesInOrder($branchId, [$aromaId]);

        if ($bottles->contains(fn (FragranceBottle $b) => $b->location === 'en_uso' && $b->grams > 0)) {
            return null;
        }

        $opened = $this->openNext($bottles, null, $userId);

        return $opened ? $this->openedNotice($opened) : null;
    }

    /** Frascos de la fragancia en el orden en que se usan; en cada lugar, el de menos gramos primero. */
    private function bottlesInOrder(int $branchId, array $aromaIds): Collection
    {
        $order = FragranceLocationOrder::ordered();
        $places = implode(', ', array_fill(0, count($order), '?'));

        return FragranceBottle::query()
            ->where('branch_id', $branchId)
            ->whereIn('aroma_id', $aromaIds)
            // FIELD da 0 a un lugar fuera de la lista: esos van al final.
            ->orderByRaw("FIELD(location, {$places}) = 0", $order)
            ->orderByRaw("FIELD(location, {$places})", $order)
            ->orderBy('grams')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Pasa a "En uso" el siguiente frasco con gramos; el que estaba en uso con 0 g queda "Terminado".
     * Si tiene más de 240 g, solo pasan 240 g y el resto se queda en su lugar.
     *
     * @param  Collection<int, FragranceBottle>  $bottles  Frascos en orden de uso; se le agrega el nuevo si se separa.
     * @return array{bottle: FragranceBottle, from: string, rest: float}|null
     */
    private function openNext(Collection $bottles, ?Model $reference, ?int $userId): ?array
    {
        $next = $bottles->first(fn (FragranceBottle $b) => $b->grams > 0);

        if (! $next) {
            return null;
        }

        $bottles->filter(fn (FragranceBottle $b) => $b->location === 'en_uso' && $b->grams <= 0)
            ->each(fn (FragranceBottle $b) => $this->relocate($b, 'terminado', $reference, $userId));

        $from = FragranceBottle::LOCATIONS[$next->location] ?? $next->location;

        if ($next->grams <= FragranceBottle::IN_USE_GRAMS) {
            $this->relocate($next, 'en_uso', $reference, $userId);

            return ['bottle' => $next, 'from' => $from, 'rest' => 0.0];
        }

        $bottle = FragranceBottle::create([
            'branch_id' => $next->branch_id,
            'aroma_id' => $next->aroma_id,
            'location' => 'en_uso',
            'grams' => 0,
            'notes' => $next->notes,
        ]);
        $notes = "Automático: de {$from} a En uso";
        $this->change($next, -FragranceBottle::IN_USE_GRAMS, 'lugar', $reference, $notes, $userId);
        $this->change($bottle, FragranceBottle::IN_USE_GRAMS, 'lugar', $reference, $notes, $userId);
        $bottles->push($bottle);

        return ['bottle' => $bottle, 'from' => $from, 'rest' => $next->grams];
    }

    private function openedNotice(array $opened): string
    {
        return "Pasó a En uso un frasco de \"{$opened['from']}\" con ".self::format($opened['bottle']->grams).' g'
            .($opened['rest'] > 0 ? ' (quedan '.self::format($opened['rest'])." g en \"{$opened['from']}\")." : '.');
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
