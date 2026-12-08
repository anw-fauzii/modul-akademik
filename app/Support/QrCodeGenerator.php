<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Generator QR Code ISO/IEC 18004 mandiri (pure PHP + GD) untuk mencetak NIS pada Kartu Pelajar.
 * Mendukung Byte Mode pada ECC Level M (Version 1 s/d 4, hingga 62 byte UTF-8) tanpa dependensi eksternal.
 */
final class QrCodeGenerator
{
    /**
     * Spesifikasi kapasitas ECC Level M (Version 1-4): [totalDataCodewords, ecPerBlock, numBlocks, remainderBits, alignmentCenters].
     *
     * @var array<int, array{0: int, 1: int, 2: int, 3: int, 4: list<int>}>
     */
    private const array VERSION_SPEC = [
        1 => [16, 10, 1, 0, []],
        2 => [28, 16, 1, 7, [6, 18]],
        3 => [44, 26, 1, 7, [6, 22]],
        4 => [64, 18, 2, 7, [6, 26]],
    ];

    /**
     * @var array<int, int>|null
     */
    private static ?array $gfExp = null;

    /**
     * @var array<int, int>|null
     */
    private static ?array $gfLog = null;

    /**
     * Menghasilkan matriks QR Code biner (0 = putih, 1 = hitam).
     *
     * @return list<list<int>>
     */
    public static function encodeMatrix(string $payload): array
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $byteLength = count($bytes);
        if ($byteLength === 0) {
            throw new InvalidArgumentException('Payload QR Code tidak boleh kosong.');
        }

        $version = self::selectVersion($byteLength);
        [$totalDataCw, $ecPerBlock, $numBlocks, $remainderBits, $alignCenters] = self::VERSION_SPEC[$version];

        $dataCodewords = self::buildByteModeCodewords($bytes, $totalDataCw);
        $finalStream = self::buildErrorCorrectedStream($dataCodewords, $ecPerBlock, $numBlocks, $remainderBits);

        $size = 17 + ($version * 4);
        [$baseMatrix, $reserved] = self::initializeFunctionMatrix($size, $alignCenters);

        $bestMatrix = $baseMatrix;
        $bestPenalty = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyDataAndMask($baseMatrix, $reserved, $finalStream, $size, $mask);
            self::applyFormatInfo($candidate, $size, $mask);
            $penalty = self::evaluatePenalty($candidate, $size);

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMatrix = $candidate;
            }
        }

        return $bestMatrix;
    }

    /**
     * Menghasilkan PNG QR Code tajam berbasis GD dalam format Data URI (aman untuk DomPDF & HTML).
     */
    public static function toPngDataUri(string $payload, int $moduleSize = 6, int $quietZone = 2): string
    {
        $matrix = self::encodeMatrix($payload);
        $dim = count($matrix);
        $scale = max(2, $moduleSize);
        $margin = max(1, $quietZone);
        $imgPx = ($dim + ($margin * 2)) * $scale;

        $img = imagecreate($imgPx, $imgPx);
        if ($img === false) {
            return '';
        }

        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 15, 23, 42);
        imagefill($img, 0, 0, $white);

        for ($r = 0; $r < $dim; $r++) {
            for ($c = 0; $c < $dim; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x1 = ($c + $margin) * $scale;
                    $y1 = ($r + $margin) * $scale;
                    imagefilledrectangle($img, $x1, $y1, $x1 + $scale - 1, $y1 + $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png !== '' ? 'data:image/png;base64,'.base64_encode($png) : '';
    }

    /**
     * Menghasilkan markup SVG ringan untuk preview interaktif di browser.
     */
    public static function toSvg(string $payload, int $quietZone = 2): string
    {
        $matrix = self::encodeMatrix($payload);
        $dim = count($matrix);
        $margin = max(1, $quietZone);
        $total = $dim + ($margin * 2);

        $paths = [];
        for ($r = 0; $r < $dim; $r++) {
            for ($c = 0; $c < $dim; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x = $c + $margin;
                    $y = $r + $margin;
                    $paths[] = "M{$x},{$y}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$total.' '.$total.'" shape-rendering="crispEdges">'
            .'<rect width="100%" height="100%" fill="#ffffff"/>'
            .'<path d="'.$d.'" fill="#0f172a"/>'
            .'</svg>';
    }

    private static function selectVersion(int $byteLength): int
    {
        foreach (self::VERSION_SPEC as $ver => [$totalDataCw]) {
            // Byte mode overhead: 4 bit mode + 8 bit char count = 12 bits (+4 terminator = 16 bits = 2 byte)
            if (($byteLength + 2) <= $totalDataCw) {
                return $ver;
            }
        }

        throw new InvalidArgumentException('Panjang teks QR Code melebihi kapasitas maksimal (62 byte).');
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private static function buildByteModeCodewords(array $bytes, int $totalDataCodewords): array
    {
        $bits = [];
        self::appendBits($bits, 0b0100, 4); // Byte mode indicator
        self::appendBits($bits, count($bytes), 8); // Char count (V1-V9)

        foreach ($bytes as $b) {
            self::appendBits($bits, $b, 8);
        }

        $capacityBits = $totalDataCodewords * 8;
        $terminatorLen = min(4, $capacityBits - count($bits));
        self::appendBits($bits, 0, $terminatorLen);

        while ((count($bits) % 8) !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        $bitCount = count($bits);
        for ($i = 0; $i < $bitCount; $i += 8) {
            $byte = 0;
            for ($b = 0; $b < 8; $b++) {
                $byte = ($byte << 1) | $bits[$i + $b];
            }
            $codewords[] = $byte;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $totalDataCodewords) {
            $codewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        return $codewords;
    }

    /**
     * @param  list<int>  $dataCodewords
     * @return list<int>
     */
    private static function buildErrorCorrectedStream(
        array $dataCodewords,
        int $ecPerBlock,
        int $numBlocks,
        int $remainderBits
    ): array {
        $blockSize = intdiv(count($dataCodewords), $numBlocks);
        $dataBlocks = [];
        $ecBlocks = [];

        for ($b = 0; $b < $numBlocks; $b++) {
            $slice = array_slice($dataCodewords, $b * $blockSize, $blockSize);
            $dataBlocks[] = $slice;
            $ecBlocks[] = self::computeReedSolomon($slice, $ecPerBlock);
        }

        $interleaved = [];
        for ($i = 0; $i < $blockSize; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $interleaved[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $interleaved[] = $ecBlocks[$b][$i];
            }
        }

        $bitStream = [];
        foreach ($interleaved as $cw) {
            self::appendBits($bitStream, $cw, 8);
        }
        self::appendBits($bitStream, 0, $remainderBits);

        return $bitStream;
    }

    /**
     * @param  list<int>  $bits
     */
    private static function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * @return list<int>
     */
    private static function computeReedSolomon(array $data, int $ecCount): array
    {
        self::ensureGfTables();
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $alpha = self::$gfExp[$i];
            foreach ($gen as $j => $coef) {
                $next[$j] ^= $coef;
                $next[$j + 1] ^= self::gfMul($coef, $alpha);
            }
            $gen = $next;
        }

        $work = [...$data, ...array_fill(0, $ecCount, 0)];
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $factor = $work[$i];
            if ($factor === 0) {
                continue;
            }
            for ($j = 1; $j <= $ecCount; $j++) {
                $work[$i + $j] ^= self::gfMul($gen[$j], $factor);
            }
        }

        return array_slice($work, $dataLen);
    }

    private static function ensureGfTables(): void
    {
        if (self::$gfExp !== null) {
            return;
        }

        $exp = array_fill(0, 255, 0);
        $log = array_fill(0, 256, 0);
        $v = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $v;
            $log[$v] = $i;
            $v <<= 1;
            if (($v & 0x100) !== 0) {
                $v ^= 0x11D;
            }
        }

        self::$gfExp = $exp;
        self::$gfLog = $log;
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return self::$gfExp[(self::$gfLog[$a] + self::$gfLog[$b]) % 255];
    }

    /**
     * @param  list<int>  $alignCenters
     * @return array{0: list<list<int>>, 1: list<list<bool>>}
     */
    private static function initializeFunctionMatrix(int $size, array $alignCenters): array
    {
        $matrix = array_fill(0, $size, array_fill(0, $size, 0));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + 1px white separators
        self::placeFinderPattern($matrix, $reserved, $size, 0, 0);
        self::placeFinderPattern($matrix, $reserved, $size, 0, $size - 7);
        self::placeFinderPattern($matrix, $reserved, $size, $size - 7, 0);

        // Alignment patterns
        foreach ($alignCenters as $cy) {
            foreach ($alignCenters as $cx) {
                if (($cy <= 8 && $cx <= 8) || ($cy <= 8 && $cx >= $size - 8) || ($cy >= $size - 8 && $cx <= 8)) {
                    continue;
                }
                self::placeAlignmentPattern($matrix, $reserved, $cy, $cx);
            }
        }

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2) === 0 ? 1 : 0;
            $matrix[6][$i] = $bit;
            $reserved[6][$i] = true;
            $matrix[$i][6] = $bit;
            $reserved[$i][6] = true;
        }

        // Dark module
        $matrix[$size - 8][8] = 1;
        $reserved[$size - 8][8] = true;

        // Reserve Format Info positions
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            if ($i >= $size - 7) {
                $reserved[$i][8] = true;
            }
        }

        return [$matrix, $reserved];
    }

    /**
     * @param  list<list<int>>  $matrix
     * @param  list<list<bool>>  $reserved
     */
    private static function placeFinderPattern(array &$matrix, array &$reserved, int $size, int $top, int $left): void
    {
        for ($dr = -1; $dr <= 7; $dr++) {
            $r = $top + $dr;
            if ($r < 0 || $r >= $size) {
                continue;
            }
            for ($dc = -1; $dc <= 7; $dc++) {
                $c = $left + $dc;
                if ($c < 0 || $c >= $size) {
                    continue;
                }

                $isBorder = ($dr === -1 || $dr === 7 || $dc === -1 || $dc === 7);
                $isDark = ! $isBorder && (
                    $dr === 0 || $dr === 6 || $dc === 0 || $dc === 6
                    || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4)
                );

                $matrix[$r][$c] = $isDark ? 1 : 0;
                $reserved[$r][$c] = true;
            }
        }
    }

    /**
     * @param  list<list<int>>  $matrix
     * @param  list<list<bool>>  $reserved
     */
    private static function placeAlignmentPattern(array &$matrix, array &$reserved, int $cy, int $cx): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $r = $cy + $dr;
                $c = $cx + $dc;
                $isDark = abs($dr) === 2 || abs($dc) === 2 || ($dr === 0 && $dc === 0);
                $matrix[$r][$c] = $isDark ? 1 : 0;
                $reserved[$r][$c] = true;
            }
        }
    }

    /**
     * @param  list<list<int>>  $baseMatrix
     * @param  list<list<bool>>  $reserved
     * @param  list<int>  $bitStream
     * @return list<list<int>>
     */
    private static function applyDataAndMask(
        array $baseMatrix,
        array $reserved,
        array $bitStream,
        int $size,
        int $mask
    ): array {
        $matrix = $baseMatrix;
        $bitIdx = 0;
        $bitCount = count($bitStream);
        $col = $size - 1;
        $dir = -1;

        while ($col > 0) {
            if ($col === 6) {
                $col--;
            }

            for ($step = 0; $step < $size; $step++) {
                $r = $dir < 0 ? ($size - 1 - $step) : $step;
                for ($offset = 0; $offset < 2; $offset++) {
                    $c = $col - $offset;
                    if ($reserved[$r][$c]) {
                        continue;
                    }

                    $bit = $bitIdx < $bitCount ? $bitStream[$bitIdx] : 0;
                    $bitIdx++;
                    if (self::maskCondition($mask, $r, $c)) {
                        $bit ^= 1;
                    }
                    $matrix[$r][$c] = $bit;
                }
            }

            $dir = -$dir;
            $col -= 2;
        }

        return $matrix;
    }

    private static function maskCondition(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
        };
    }

    /**
     * @param  list<list<int>>  $matrix
     */
    private static function applyFormatInfo(array &$matrix, int $size, int $mask): void
    {
        // ECC Level M = 00
        $data = (0b00 << 3) | ($mask & 0b111);
        $bch = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if (($bch & (1 << $i)) !== 0) {
                $bch ^= (0x537 << ($i - 10));
            }
        }
        $formatWord = (($data << 10) | $bch) ^ 0x5412;

        // Copy 1 (sekitar top-left)
        for ($i = 0; $i < 6; $i++) {
            $matrix[8][$i] = ($formatWord >> (14 - $i)) & 1;
        }
        $matrix[8][7] = ($formatWord >> 8) & 1;
        $matrix[8][8] = ($formatWord >> 7) & 1;
        $matrix[7][8] = ($formatWord >> 6) & 1;
        for ($i = 0; $i < 6; $i++) {
            $matrix[5 - $i][8] = ($formatWord >> (5 - $i)) & 1;
        }

        // Copy 2 (bottom-left & top-right)
        for ($i = 0; $i < 7; $i++) {
            $matrix[$size - 1 - $i][8] = ($formatWord >> (14 - $i)) & 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$size - 8 + $i] = ($formatWord >> (7 - $i)) & 1;
        }
    }

    /**
     * Evaluasi 4 aturan penalti ISO/IEC 18004 untuk memilih mask dengan keterbacaan terbaik.
     *
     * @param  list<list<int>>  $matrix
     */
    private static function evaluatePenalty(array $matrix, int $size): int
    {
        $penalty = 0;
        $darkCount = 0;

        // Rule 1 (5+ adjacent modules of same color) + count dark modules
        for ($r = 0; $r < $size; $r++) {
            $runRow = 1;
            $runCol = 1;
            for ($c = 0; $c < $size; $c++) {
                $darkCount += $matrix[$r][$c];
                if ($c > 0) {
                    if ($matrix[$r][$c] === $matrix[$r][$c - 1]) {
                        $runRow++;
                    } else {
                        if ($runRow >= 5) {
                            $penalty += 3 + ($runRow - 5);
                        }
                        $runRow = 1;
                    }

                    if ($matrix[$c][$r] === $matrix[$c - 1][$r]) {
                        $runCol++;
                    } else {
                        if ($runCol >= 5) {
                            $penalty += 3 + ($runCol - 5);
                        }
                        $runCol = 1;
                    }
                }
            }
            if ($runRow >= 5) {
                $penalty += 3 + ($runRow - 5);
            }
            if ($runCol >= 5) {
                $penalty += 3 + ($runCol - 5);
            }
        }

        // Rule 2 (2x2 same-color blocks)
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $matrix[$r][$c];
                if ($matrix[$r][$c + 1] === $v && $matrix[$r + 1][$c] === $v && $matrix[$r + 1][$c + 1] === $v) {
                    $penalty += 3;
                }
            }
        }

        // Rule 4 (dark module balance around 50%)
        $pct = ($darkCount * 100) / ($size * $size);
        $prevMultiple = intdiv((int) $pct, 5) * 5;
        $nextMultiple = $prevMultiple + 5;
        $penalty += min(intdiv(abs($prevMultiple - 50), 5), intdiv(abs($nextMultiple - 50), 5)) * 10;

        return $penalty;
    }
}
