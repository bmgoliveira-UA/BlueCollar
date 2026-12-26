<?php
declare(strict_types=1);

namespace App\Support;

// Validação do NIF português: 9 dígitos, um começo válido e o dígito de controlo certo.
// O dígito de controlo vem da soma dos 8 primeiros dígitos, multiplicados por 9, 8, 7 … 2.
// O resto da divisão por 11 decide o último: 11 menos o resto, ou 0 se der 10 ou 11.
final class Nif
{
    // Começos que a Autoridade Tributária atribui: pessoas singulares (1, 2, 3 e 45), coletivas (5),
    // organismos públicos (6), heranças e outras entidades (70 a 79), empresários em nome individual (8),
    // condomínios e sociedades civis (90, 91, 98 e 99)
    private const PREFIXES = ['1', '2', '3', '45', '5', '6', '70', '71', '72', '74', '75', '77', '78', '79', '8', '90', '91', '98', '99'];

    public static function isValid(string $nif): bool
    {
        if (preg_match('/^\d{9}$/', $nif) !== 1) {
            return false;
        }

        $knownStart = false;

        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($nif, $prefix)) {
                $knownStart = true;
                break;
            }
        }

        if (!$knownStart) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 8; $i++) {
            $sum += (int) $nif[$i] * (9 - $i);
        }

        $check = 11 - ($sum % 11);

        if ($check >= 10) {
            $check = 0;
        }

        return $check === (int) $nif[8];
    }
}