<?php
declare(strict_types=1);

namespace App\Support;

use DomainException;

// Recebe um ficheiro enviado num formulário (multipart) e confere-o antes de alguém o usar.
// O tipo vem do conteúdo do ficheiro (finfo), nunca do nome nem do que o browser diz.
final class Upload
{
    /**
     * @param array<string,string> $allowed tipo MIME => extensão com que se guarda
     * @return array{tmp:string,mime:string,ext:string,size:int}
     * @throws DomainException com uma mensagem em português para mostrar ao utilizador
     */
    public static function receive(string $field, int $maxBytes, array $allowed): array
    {
        $limit = min($maxBytes, self::iniBytes((string) ini_get('upload_max_filesize')));
        $tooBig = 'O ficheiro é demasiado grande. O máximo é ' . self::megabytes($limit) . '.';

        if (!isset($_FILES[$field]) || !is_array($_FILES[$field]) || !isset($_FILES[$field]['error'])) {
            // Se o corpo passou o limite do PHP, o $_FILES chega vazio
            if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && $_FILES === []) {
                throw new DomainException($tooBig);
            }

            throw new DomainException('Escolha um ficheiro.');
        }

        $file = $_FILES[$field];

        switch ((int) $file['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                throw new DomainException('Escolha um ficheiro.');
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new DomainException($tooBig);
            default:
                error_log('Upload: erro ' . (int) $file['error'] . ' ao receber o ficheiro');
                throw new DomainException('Não foi possível receber o ficheiro. Tente outra vez.');
        }

        $tmp = (string) ($file['tmp_name'] ?? '');

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new DomainException('Não foi possível receber o ficheiro. Tente outra vez.');
        }

        $size = (int) filesize($tmp);

        if ($size < 1) {
            throw new DomainException('O ficheiro está vazio.');
        }

        if ($size > $maxBytes) {
            throw new DomainException($tooBig);
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);

        if (!isset($allowed[$mime])) {
            throw new DomainException('Formato não aceite. Use ' . self::names($allowed) . '.');
        }

        return ['tmp' => $tmp, 'mime' => $mime, 'ext' => $allowed[$mime], 'size' => $size];
    }

    // "2M" -> 2097152
    private static function iniBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '') {
            return PHP_INT_MAX;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g'     => $number * 1024 * 1024 * 1024,
            'm'     => $number * 1024 * 1024,
            'k'     => $number * 1024,
            default => $number,
        };
    }

    private static function megabytes(int $bytes): string
    {
        return str_replace('.', ',', (string) round($bytes / (1024 * 1024), 1)) . ' MB';
    }

    /** @param array<string,string> $allowed */
    private static function names(array $allowed): string
    {
        $labels = ['jpg' => 'JPEG', 'png' => 'PNG', 'webp' => 'WebP', 'pdf' => 'PDF'];
        $names  = array_values(array_unique(array_map(fn(string $ext) => $labels[$ext] ?? strtoupper($ext), $allowed)));
        $last   = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names) . ' ou ' . $last;
    }
}