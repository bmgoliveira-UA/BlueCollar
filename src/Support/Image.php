<?php
declare(strict_types=1);

namespace App\Support;

use DomainException;

// Prepara as imagens enviadas (banner e fotografia do problema) antes de as guardar.
// A imagem é desenhada de novo em JPEG, por isso o ficheiro guardado não leva metadados
// (incluindo a localização GPS das fotografias de telemóvel) nem conteúdo escondido.
final class Image
{
    private const MAX_PIXELS = 16000000;

    /**
     * Reduz a imagem para caber em $maxWidth x $maxHeight (nunca a aumenta). Com $ratio
     * (largura a dividir pela altura), recorta antes o centro com essa proporção.
     *
     * @param array{tmp:string,mime:string,ext:string,size:int} $upload
     * @return array{bytes:string,ext:string}
     */
    public static function prepare(array $upload, int $maxWidth, int $maxHeight, ?float $ratio = null): array
    {
        $size = @getimagesize($upload['tmp']);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new DomainException('O ficheiro não é uma imagem válida.');
        }

        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new DomainException('A imagem tem píxeis a mais. Use uma mais pequena.');
        }

        $bytes = (string) file_get_contents($upload['tmp']);

        // Sem a extensão GD não dá para converter: guarda-se o original, só JPEG ou PNG
        if (!function_exists('imagecreatefromstring')) {
            if ($upload['ext'] === 'webp') {
                throw new DomainException('Este servidor só aceita imagens JPEG ou PNG.');
            }

            return ['bytes' => $bytes, 'ext' => $upload['ext']];
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            throw new DomainException('Não foi possível ler a imagem.');
        }

        // Fotografias de telemóvel vêm "deitadas" e com a orientação nos metadados
        if ($upload['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif  = @exif_read_data($upload['tmp']);
            $angle = match ((int) ($exif['Orientation'] ?? 1)) {
                3       => 180,
                6       => -90,
                8       => 90,
                default => 0,
            };

            if ($angle !== 0) {
                $source = imagerotate($source, $angle, 0) ?: $source;
            }
        }

        $width  = imagesx($source);
        $height = imagesy($source);
        $cropW  = $width;
        $cropH  = $height;

        if ($ratio !== null) {
            if ($width / $height > $ratio) {
                $cropW = max(1, (int) round($height * $ratio));
            } else {
                $cropH = max(1, (int) round($width / $ratio));
            }
        }

        // Com proporção fixa manda a largura e a altura sai dela, para o arredondamento do recorte não a desviar
        $scale = $ratio === null
            ? min(1, $maxWidth / $cropW, $maxHeight / $cropH)
            : min(1, $maxWidth / $cropW);
        $outW  = max(1, (int) round($cropW * $scale));
        $outH  = max(1, (int) round($ratio === null ? $cropH * $scale : $outW / $ratio));

        $canvas = imagecreatetruecolor($outW, $outH);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255)); // fundo para PNG com transparência
        imagecopyresampled(
            $canvas, $source,
            0, 0,
            intdiv($width - $cropW, 2), intdiv($height - $cropH, 2),
            $outW, $outH,
            $cropW, $cropH
        );

        ob_start();
        imagejpeg($canvas, null, 85);

        return ['bytes' => (string) ob_get_clean(), 'ext' => 'jpg'];
    }
}