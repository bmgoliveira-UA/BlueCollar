<?php
declare(strict_types=1);

namespace App\Services;

use App\Repository\AvatarGateway;
use DomainException;

final class AvatarService
{
    // Quadrado de 400 px (ou menos, se a imagem for mais pequena), em JPEG
    private const SIDE       = 400;
    private const MAX_PIXELS = 25000000;

    public function __construct(private AvatarGateway $avatars) {}

    public function path(int $userId): ?string
    {
        return $this->avatars->find($userId);
    }

    /** @param array{tmp:string,mime:string,ext:string,size:int} $upload */
    public function save(int $userId, array $upload): void
    {
        if (!$this->avatars->userIsActive($userId)) {
            throw new ForbiddenException('Esta conta não está ativa.');
        }

        $size = @getimagesize($upload['tmp']);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new DomainException('O ficheiro não é uma imagem válida.');
        }

        [$width, $height] = $size;

        if ($width * $height > self::MAX_PIXELS) {
            throw new DomainException('A imagem tem píxeis a mais. Use uma mais pequena.');
        }

        $bytes = (string) file_get_contents($upload['tmp']);

        // Sem a extensão GD não dá para converter: guarda-se o original, só JPEG ou PNG
        if (!function_exists('imagecreatefromstring')) {
            if ($upload['ext'] === 'webp') {
                throw new DomainException('Este servidor só aceita imagens JPEG ou PNG.');
            }

            $this->avatars->save($userId, $bytes, $upload['ext']);
            return;
        }

        $this->avatars->save($userId, $this->toSquareJpeg($bytes, $upload['mime'], $width, $height), 'jpg');
    }

    public function remove(int $userId): void
    {
        $this->avatars->remove($userId);
    }

    // Recorta o centro, reduz e grava em JPEG. Volta a desenhar a imagem, por isso o ficheiro
    // guardado nunca é o que o utilizador enviou (sem metadados nem conteúdo escondido).
    private function toSquareJpeg(string $bytes, string $mime, int $width, int $height): string
    {
        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            throw new DomainException('Não foi possível ler a imagem.');
        }

        // Fotografias de telemóvel vêm "deitadas" e com a orientação nos metadados
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif  = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
            $angle = match ((int) ($exif['Orientation'] ?? 1)) {
                3       => 180,
                6       => -90,
                8       => 90,
                default => 0,
            };

            if ($angle !== 0) {
                $rotated = imagerotate($source, $angle, 0);

                if ($rotated !== false) {
                    $source = $rotated;
                    $width  = imagesx($source);
                    $height = imagesy($source);
                }
            }
        }

        $side = min($width, $height);
        $out  = min(self::SIDE, $side);

        $canvas = imagecreatetruecolor($out, $out);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255)); // fundo para PNG com transparência
        imagecopyresampled(
            $canvas, $source,
            0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            $out, $out,
            $side, $side
        );

        ob_start();
        imagejpeg($canvas, null, 85);

        return (string) ob_get_clean();
    }
}