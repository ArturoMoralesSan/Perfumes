<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Guarda un archivo subido en el disco público y devuelve su ruta relativa.
 *
 * Usa move() en lugar de store(): store() depende de realpath(), que falla
 * si el servidor no puede leer la carpeta temporal (p. ej. C:/Windows/Temp
 * en Laragon) y lanza "Path must not be empty".
 */
class PublicUpload
{
    public static function store(UploadedFile $file, string $directory): string
    {
        $filename = $file->hashName();

        $file->move(Storage::disk('public')->path($directory), $filename);

        return $directory.'/'.$filename;
    }
}
