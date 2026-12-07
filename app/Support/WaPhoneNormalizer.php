<?php

namespace App\Support;

use App\Models\Admin\DataMaster\Siswa;

/**
 * Helper terpusat normalisasi nomor WhatsApp/telepon format Indonesia (628xxx).
 */
final class WaPhoneNormalizer
{
    /**
     * Menormalkan nomor telepon menjadi format digit E.164 tanpa '+' (mis. 6281234567890).
     * Mengembalikan null jika nomor kosong atau tidak memenuhi panjang/awalan yang valid.
     */
    public static function normalize(?string $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $trimmed);
        if (! is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0062')) {
            $digits = '62'.substr($digits, 4);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        // Nomor Indonesia valid berada di rentang 10-15 digit dan diawali kode negara 62.
        if (preg_match('/^62[0-9]{8,13}$/', $digits) !== 1) {
            return null;
        }

        return $digits;
    }

    /**
     * Mengambil nomor mentah prioritas siswa (`whatsapp` terlebih dahulu, fallback `nomor_hp`).
     */
    public static function extractRawSiswaPhone(?Siswa $siswa): ?string
    {
        if (! $siswa instanceof Siswa) {
            return null;
        }

        $wa = trim((string) ($siswa->whatsapp ?? ''));
        if ($wa !== '') {
            return $wa;
        }

        $hp = trim((string) ($siswa->nomor_hp ?? ''));

        return $hp !== '' ? $hp : null;
    }

    /**
     * Mengambil nomor WhatsApp siswa yang sudah ternormalisasi (`628...`), atau null jika invalid.
     */
    public static function resolveSiswaPhone(?Siswa $siswa): ?string
    {
        return self::normalize(self::extractRawSiswaPhone($siswa));
    }
}

