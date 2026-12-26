<?php
declare(strict_types=1);

namespace App\Repository;

use App\Support\Storage;

// Uma imagem por identificador, em storage/uploads/{pasta}/{id}.jpg (ou .png/.webp).
// Não há coluna na base de dados: o ficheiro existir é que diz se há imagem.
// Quem usa o trait define a constante FOLDER.
trait ImageFiles
{
    // Caminho do ficheiro, ou null se não houver imagem
    public static function locate(int $id): ?string
    {
        foreach (['jpg', 'png', 'webp'] as $ext) {
            $path = Storage::find(self::FOLDER, $id . '.' . $ext);

            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }

    // Guarda a imagem nova e apaga a anterior, mesmo que tivesse outra extensão
    public function store(int $id, string $bytes, string $ext): void
    {
        Storage::write(self::FOLDER, $id . '.' . $ext, $bytes);

        foreach (['jpg', 'png', 'webp'] as $other) {
            if ($other !== $ext) {
                Storage::remove(self::FOLDER, $id . '.' . $other);
            }
        }
    }

    public function delete(int $id): void
    {
        foreach (['jpg', 'png', 'webp'] as $ext) {
            Storage::remove(self::FOLDER, $id . '.' . $ext);
        }
    }
}