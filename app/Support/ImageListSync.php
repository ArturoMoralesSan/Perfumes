<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Sincroniza una lista de imágenes (relación HasMany con columnas
 * `image` y `sort_order`) con lo enviado por un componente ImageGallery:
 *
 * - [{ id: 5, sort_order: 0 }]          → conserva la existente y la reordena
 * - [{ file: <UploadedFile>, sort_order }] → sube una nueva
 * - las existentes que no vienen         → se eliminan (registro y archivo)
 */
class ImageListSync
{
    public static function sync(
        HasMany $relation,
        Request $request,
        string $inputKey,
        string $directory,
        array $extra = [],
    ): void {
        $items = $request->input($inputKey, []);

        if (! is_array($items)) {
            $items = [];
        }

        $existing = $relation->get()->keyBy('id');
        $keep = [];

        foreach ($items as $index => $item) {
            $sortOrder = (int) ($item['sort_order'] ?? $index);
            $id = isset($item['id']) && $item['id'] !== '' ? (int) $item['id'] : null;

            if ($id && $existing->has($id)) {
                $existing->get($id)->update(['sort_order' => $sortOrder]);
                $keep[] = $id;

                continue;
            }

            $file = $request->file("{$inputKey}.{$index}.file");

            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            $image = $relation->create([
                'image' => PublicUpload::store($file, $directory),
                'sort_order' => $sortOrder,
                ...$extra,
            ]);

            $keep[] = $image->id;
        }

        foreach ($existing->except($keep) as $image) {
            Storage::disk('public')->delete($image->image);
            $image->delete();
        }
    }

    /**
     * Reglas de validación para la lista de imágenes.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(string $inputKey, int $max = 30): array
    {
        return [
            $inputKey => ['nullable', 'array', "max:{$max}"],
            "{$inputKey}.*.id" => ['nullable', 'integer'],
            "{$inputKey}.*.file" => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            "{$inputKey}.*.sort_order" => ['nullable', 'integer', 'min:0'],
        ];
    }
}
