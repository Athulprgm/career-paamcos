<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Pure-PHP ISO-18004 QR Code encoder (Byte mode, ECC Level M, Versions 1..10).
 * Generates a scannable 2D binary matrix and crisp SVG without external libraries.
 */
class SimpleQrGenerator
{
    /**
     * Version parameters for ECC Level M: [totalCodewords, ecCodewordsPerBlock, numBlocksGroup1, dataCwGroup1, numBlocksGroup2, dataCwGroup2]
     *
     * @var array<int, array<int, int>>
     */
    private const VERSION_TABLE_M = [
        1 => [26, 10, 1, 16, 0, 0],
        2 => [44, 16, 1, 28, 0, 0],
        3 => [70, 26, 1, 44, 0, 0],
        4 => [100, 18, 2, 32, 0, 0],
        5 => [134, 24, 2, 43, 0, 0],
        6 => [172, 16, 4, 27, 0, 0],
        7 => [196, 18, 4, 31, 0, 0],
        8 => [242, 22, 2, 38, 2, 39],
        9 => [292, 22, 3, 36, 2, 37],
        10 => [346, 26, 4, 43, 1, 44],
    ];

    /**
     * Alignment pattern center coordinates per version.
     *
     * @var array<int, array<int, int>>
     */
    private const ALIGNMENT_CENTERS = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /**
     * Format info strings for ECC Level M (00) and Mask patterns 0..7 (pre-BCH + XOR 0x5412).
     *
     * @var array<int, int>
     */
    private const FORMAT_INFO_M = [
        0 => 0x5412 ^ 0x0000, // computed dynamically below instead
    ];

    /**
     * Generate a 2D QR matrix of 0 (light) and 1 (dark) modules.
     *
     * @return array<int, array<int, int>>
     */
    public function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        if ($len === 0) {
            throw new InvalidArgumentException('QR payload cannot be empty.');
        }

        $version = $this->selectVersion($len);
        $params = self::VERSION_TABLE_M[$version];
        [$totalCw, $ecPerBlock, $b1, $d1, $b2, $d2] = $params;
        $totalDataCw = ($b1 * $d1) + ($b2 * $d2);

        // 1. Encode data bits (Byte mode: 0100 + length + bytes + terminator + padding)
        $bits = [];
        $this->appendBits($bits, 0b0100, 4);
        $this->appendBits($bits, $len, $version >= 10 ? 16 : 8);
        foreach ($bytes as $b) {
            $this->appendBits($bits, $b, 8);
        }

        $maxDataBits = $totalDataCw * 8;
        $terminatorLen = min(4, $maxDataBits - count($bits));
        $this->appendBits($bits, 0, $terminatorLen);
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($bits) < $maxDataBits) {
            $this->appendBits($bits, $padBytes[$padIdx % 2], 8);
            $padIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < $maxDataBits; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $val;
        }

        // 2. Split into blocks and compute Reed-Solomon EC codewords
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $generator = $this->rsGeneratorPoly($ecPerBlock);

        for ($i = 0; $i < $b1 + $b2; $i++) {
            $blockLen = $i < $b1 ? $d1 : $d2;
            $block = array_slice($dataCodewords, $offset, $blockLen);
            $offset += $blockLen;
            $dataBlocks[] = $block;
            $ecBlocks[] = $this->rsCompute($block, $generator, $ecPerBlock);
        }

        // 3. Interleave data and EC codewords
        $finalCodewords = [];
        $maxBlockLen = max($d1, $d2);
        for ($col = 0; $col < $maxBlockLen; $col++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$col])) {
                    $finalCodewords[] = $block[$col];
                }
            }
        }
        for ($col = 0; $col < $ecPerBlock; $col++) {
            foreach ($ecBlocks as $ec) {
                $finalCodewords[] = $ec[$col];
            }
        }

        // 4. Build QR module grid
        $size = 17 + 4 * $version;
        $grid = array_fill(0, $size, array_fill(0, $size, 0));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        $this->drawFinderPatterns($grid, $isFunction, $size);
        $this->drawTimingPatterns($grid, $isFunction, $size);
        $this->drawAlignmentPatterns($grid, $isFunction, $version);
        $this->reserveFormatAndVersionAreas($grid, $isFunction, $size, $version);
        $this->placeDataBits($grid, $isFunction, $size, $finalCodewords);

        // 5. Evaluate all 8 masks and apply best
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestGrid = $grid;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $this->applyMask($grid, $isFunction, $size, $mask);
            $this->drawFormatBits($candidate, $size, $mask);
            if ($version >= 7) {
                $this->drawVersionBits($candidate, $size, $version);
            }
            $penalty = $this->calculatePenalty($candidate, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestGrid = $candidate;
            }
        }

        return $bestGrid;
    }

    /**
     * Render a crisp inline SVG string.
     */
    public function toSvg(string $text, int $size = 240, int $margin = 2): string
    {
        $matrix = $this->matrix($text);
        $count = count($matrix);
        $viewSize = $count + ($margin * 2);

        $paths = [];
        for ($y = 0; $y < $count; $y++) {
            for ($x = 0; $x < $count; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $px = $x + $margin;
                    $py = $y + $margin;
                    $paths[] = "M{$px},{$py}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$viewSize.' '.$viewSize.'" width="'.$size.'" height="'.$size.'" shape-rendering="crispEdges">'
            .'<rect width="'.$viewSize.'" height="'.$viewSize.'" fill="#ffffff"/>'
            .'<path d="'.$d.'" fill="#0f172a"/>'
            .'</svg>';
    }

    /**
     * Render a data URI for `<img src="...">` tags.
     */
    public function toSvgDataUri(string $text, int $size = 240, int $margin = 2): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->toSvg($text, $size, $margin));
    }

    private function selectVersion(int $byteLen): int
    {
        foreach (self::VERSION_TABLE_M as $version => $params) {
            [, , $b1, $d1, $b2, $d2] = $params;
            $capacityBytes = ($b1 * $d1) + ($b2 * $d2);
            $headerBytes = $version >= 10 ? 3 : 2;
            if ($byteLen + $headerBytes <= $capacityBytes) {
                return $version;
            }
        }

        throw new InvalidArgumentException('QR payload exceeds supported length for versions 1..10.');
    }

    /**
     * @param  array<int, int>  $bits
     */
    private function appendBits(array &$bits, int $val, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    /**
     * @return array<int, int>
     */
    private function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $factor = $this->gfPow(2, $i);
            foreach ($poly as $idx => $coeff) {
                $next[$idx] ^= $coeff;
                $next[$idx + 1] ^= $this->gfMul($coeff, $factor);
            }
            $poly = $next;
        }

        return $poly;
    }

    /**
     * @param  array<int, int>  $data
     * @param  array<int, int>  $gen
     * @return array<int, int>
     */
    private function rsCompute(array $data, array $gen, int $ecLen): array
    {
        $res = array_merge($data, array_fill(0, $ecLen, 0));
        $dataLen = count($data);

        for ($i = 0; $i < $dataLen; $i++) {
            $factor = $res[$i];
            if ($factor === 0) {
                continue;
            }
            for ($j = 0; $j < count($gen); $j++) {
                $res[$i + $j] ^= $this->gfMul($gen[$j], $factor);
            }
        }

        return array_slice($res, $dataLen);
    }

    private function gfMul(int $a, int $b): int
    {
        $r = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $r ^= $a;
            }
            $hiBit = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($hiBit) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }

        return $r;
    }

    private function gfPow(int $base, int $exp): int
    {
        $res = 1;
        for ($i = 0; $i < $exp; $i++) {
            $res = $this->gfMul($res, $base);
        }

        return $res;
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private function drawFinderPatterns(array &$grid, array &$isFunction, int $size): void
    {
        $positions = [[0, 0], [$size - 7, 0], [0, $size - 7]];
        foreach ($positions as [$ox, $oy]) {
            for ($dy = -1; $dy <= 7; $dy++) {
                for ($dx = -1; $dx <= 7; $dx++) {
                    $x = $ox + $dx;
                    $y = $oy + $dy;
                    if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                        continue;
                    }
                    $dist = max(abs($dx - 3), abs($dy - 3));
                    $dark = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6) && ($dist === 0 || $dist === 1 || $dist === 3);
                    $grid[$y][$x] = $dark ? 1 : 0;
                    $isFunction[$y][$x] = true;
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private function drawTimingPatterns(array &$grid, array &$isFunction, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2 === 0) ? 1 : 0;
            if (! $isFunction[6][$i]) {
                $grid[6][$i] = $dark;
                $isFunction[6][$i] = true;
            }
            if (! $isFunction[$i][6]) {
                $grid[$i][6] = $dark;
                $isFunction[$i][6] = true;
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private function drawAlignmentPatterns(array &$grid, array &$isFunction, int $version): void
    {
        $centers = self::ALIGNMENT_CENTERS[$version] ?? [];
        $count = count($centers);
        for ($i = 0; $i < $count; $i++) {
            for ($j = 0; $j < $count; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $count - 1) || ($i === $count - 1 && $j === 0)) {
                    continue;
                }
                $cx = $centers[$i];
                $cy = $centers[$j];
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $dist = max(abs($dx), abs($dy));
                        $grid[$cy + $dy][$cx + $dx] = ($dist === 0 || $dist === 2) ? 1 : 0;
                        $isFunction[$cy + $dy][$cx + $dx] = true;
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private function reserveFormatAndVersionAreas(array &$grid, array &$isFunction, int $size, int $version): void
    {
        for ($i = 0; $i <= 8; $i++) {
            if (! $isFunction[8][$i]) {
                $isFunction[8][$i] = true;
            }
            if (! $isFunction[$i][8]) {
                $isFunction[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $isFunction[8][$i] = true;
            $isFunction[$i][8] = true;
        }
        $grid[$size - 8][8] = 1;
        $isFunction[$size - 8][8] = true;

        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $isFunction[$i][$size - 11 + $j] = true;
                    $isFunction[$size - 11 + $j][$i] = true;
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     * @param  array<int, array<int, bool>>  $isFunction
     * @param  array<int, int>  $codewords
     */
    private function placeDataBits(array &$grid, array $isFunction, int $size, array $codewords): void
    {
        $totalBits = count($codewords) * 8;
        $bitIdx = 0;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $upward = (($right + 1) & 2) === 0;
                $y = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (! $isFunction[$y][$x] && $bitIdx < $totalBits) {
                        $byte = $codewords[intdiv($bitIdx, 8)];
                        $bit = ($byte >> (7 - ($bitIdx % 8))) & 1;
                        $grid[$y][$x] = $bit;
                        $bitIdx++;
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     * @param  array<int, array<int, bool>>  $isFunction
     * @return array<int, array<int, int>>
     */
    private function applyMask(array $grid, array $isFunction, int $size, int $mask): array
    {
        $out = $grid;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($x + $y) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($x + $y) % 3) === 0,
                    4 => ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0,
                    5 => (($x * $y) % 2 + ($x * $y) % 3) === 0,
                    6 => (((($x * $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    7 => (((($x + $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $out[$y][$x] ^= 1;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     */
    private function drawFormatBits(array &$grid, int $size, int $mask): void
    {
        // ECC Level M = 0b00
        $data = (0b00 << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        for ($i = 0; $i <= 5; $i++) {
            $grid[8][$i] = ($bits >> (14 - $i)) & 1;
        }
        $grid[8][7] = ($bits >> 8) & 1;
        $grid[8][8] = ($bits >> 7) & 1;
        $grid[7][8] = ($bits >> 6) & 1;
        for ($i = 9; $i < 15; $i++) {
            $grid[14 - $i][8] = ($bits >> (14 - $i)) & 1;
        }

        for ($i = 0; $i < 7; $i++) {
            $grid[$size - 1 - $i][8] = ($bits >> (14 - $i)) & 1;
        }
        for ($i = 7; $i < 15; $i++) {
            $grid[8][$size - 15 + $i] = ($bits >> (14 - $i)) & 1;
        }
        $grid[$size - 8][8] = 1;
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     */
    private function drawVersionBits(array &$grid, int $size, int $version): void
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1F25);
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $bit = ($bits >> $i) & 1;
            $a = $size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            $grid[$a][$b] = $bit;
            $grid[$b][$a] = $bit;
        }
    }

    /**
     * @param  array<int, array<int, int>>  $grid
     */
    private function calculatePenalty(array $grid, int $size): int
    {
        $penalty = 0;
        for ($y = 0; $y < $size; $y++) {
            $runColor = $grid[$y][0];
            $runLen = 1;
            for ($x = 1; $x < $size; $x++) {
                if ($grid[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $penalty += 3;
                    } elseif ($runLen > 5) {
                        $penalty++;
                    }
                } else {
                    $runColor = $grid[$y][$x];
                    $runLen = 1;
                }
            }
        }
        for ($x = 0; $x < $size; $x++) {
            $runColor = $grid[0][$x];
            $runLen = 1;
            for ($y = 1; $y < $size; $y++) {
                if ($grid[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $penalty += 3;
                    } elseif ($runLen > 5) {
                        $penalty++;
                    }
                } else {
                    $runColor = $grid[$y][$x];
                    $runLen = 1;
                }
            }
        }

        return $penalty;
    }
}
