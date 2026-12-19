<?php
// app/Helpers/Qr.php
// Small QR code generator (byte mode, error correction "M", versions 1-10, up to ~210 characters).
// No extra libraries needed: gives a grid of dark/light squares, drawn as SVG or inside a PDF.

class Qr {
    // Error-correction codewords per block and number of blocks, level M, versions 1..10
    const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    const NUM_BLOCKS    = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];

    private $size, $modules, $isFunction;

    /** @return bool[][] matrix[y][x] = true for a dark square */
    public static function matrix($text) {
        $data = array_values(unpack('C*', (string)$text) ?: []);
        for ($ver = 1; $ver <= 10; $ver++) {
            $capacity = self::numDataCodewords($ver) * 8;
            $needed = 4 + ($ver < 10 ? 8 : 16) + count($data) * 8;
            if ($needed <= $capacity) return (new self())->build($ver, $data);
        }
        throw new InvalidArgumentException('Text too long for QR code');
    }

    public static function svg($text, $px = 4, $dark = '#0B1F3A') {
        $m = self::matrix($text);
        $n = count($m); $q = 4; $w = ($n + 2 * $q);
        $path = '';
        foreach ($m as $y => $row) foreach ($row as $x => $on) if ($on) $path .= 'M' . ($x + $q) . ',' . ($y + $q) . 'h1v1h-1z';
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $w . '" width="' . ($w * $px) . '" height="' . ($w * $px) . '" shape-rendering="crispEdges" role="img" aria-label="QR code">'
             . '<rect width="100%" height="100%" fill="#fff"/><path d="' . $path . '" fill="' . $dark . '"/></svg>';
    }

    /** Draws the QR code into an FPDF document at (x, y) with the given size in mm */
    public static function toPdf($pdf, $text, $x, $y, $sizeMm) {
        $m = self::matrix($text);
        $n = count($m); $q = 4; $cell = $sizeMm / ($n + 2 * $q);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect($x, $y, $sizeMm, $sizeMm, 'F');
        $pdf->SetFillColor(0, 0, 0);
        foreach ($m as $r => $row) foreach ($row as $c => $on) {
            if ($on) $pdf->Rect($x + ($c + $q) * $cell, $y + ($r + $q) * $cell, $cell + 0.02, $cell + 0.02, 'F');
        }
    }

    private static function numRawDataModules($ver) {
        $r = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) {
            $na = intdiv($ver, 7) + 2;
            $r -= (25 * $na - 10) * $na - 55;
            if ($ver >= 7) $r -= 36;
        }
        return $r;
    }

    private static function numDataCodewords($ver) {
        return intdiv(self::numRawDataModules($ver), 8) - self::ECC_PER_BLOCK[$ver] * self::NUM_BLOCKS[$ver];
    }

    private function build($ver, array $data) {
        // 1. Bit stream: byte mode + length + data + terminator + padding
        $bits = [];
        $put = function ($val, $len) use (&$bits) { for ($i = $len - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1; };
        $put(4, 4);
        $put(count($data), $ver < 10 ? 8 : 16);
        foreach ($data as $b) $put($b, 8);
        $capBits = self::numDataCodewords($ver) * 8;
        $put(0, min(4, $capBits - count($bits)));
        $put(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $capBits; $pad ^= 0xEC ^ 0x11) $put($pad, 8);
        $codewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $v = 0; for ($j = 0; $j < 8; $j++) $v = ($v << 1) | $bits[$i + $j];
            $codewords[] = $v;
        }

        // 2. Error correction blocks, interleaved
        $numBlocks = self::NUM_BLOCKS[$ver]; $eccLen = self::ECC_PER_BLOCK[$ver];
        $rawCodewords = intdiv(self::numRawDataModules($ver), 8);
        $numShort = $numBlocks - $rawCodewords % $numBlocks;
        $shortLen = intdiv($rawCodewords, $numBlocks);
        $divisor = self::rsDivisor($eccLen);
        $blocks = []; $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $len = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($codewords, $k, $len); $k += $len;
            $ecc = self::rsRemainder($dat, $divisor);
            if ($i < $numShort) $dat[] = 0;
            $blocks[] = array_merge($dat, $ecc);
        }
        $final = [];
        for ($i = 0; $i < count($blocks[0]); $i++) {
            foreach ($blocks as $j => $blk) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) $final[] = $blk[$i];
            }
        }

        // 3. Place everything in the grid
        $this->size = $ver * 4 + 17;
        $n = $this->size;
        $this->modules = array_fill(0, $n, array_fill(0, $n, false));
        $this->isFunction = array_fill(0, $n, array_fill(0, $n, false));
        $this->drawFunctionPatterns($ver);
        $this->drawCodewords($final);

        // 4. Pick the mask that gives the easiest-to-scan result
        $best = 0; $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormatBits($mask);
            $score = $this->penalty();
            if ($score < $bestScore) { $best = $mask; $bestScore = $score; }
            $this->applyMask($mask); // undo
        }
        $this->applyMask($best);
        $this->drawFormatBits($best);
        return $this->modules;
    }

    private function setF($x, $y, $dark) { $this->modules[$y][$x] = $dark; $this->isFunction[$y][$x] = true; }

    private function drawFunctionPatterns($ver) {
        $n = $this->size;
        for ($i = 0; $i < $n; $i++) { $this->setF(6, $i, $i % 2 === 0); $this->setF($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $d = max(abs($dx), abs($dy)); $xx = $cx + $dx; $yy = $cy + $dy;
                if ($xx >= 0 && $xx < $n && $yy >= 0 && $yy < $n) $this->setF($xx, $yy, $d !== 2 && $d !== 4);
            }
        }
        $pos = $this->alignmentPositions($ver); $np = count($pos);
        for ($i = 0; $i < $np; $i++) for ($j = 0; $j < $np; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $np - 1) || ($i === $np - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $this->setF($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
        }
        $this->drawFormatBits(0);
        if ($ver >= 7) {
            $rem = $ver;
            for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $bits = ($ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3; $b = intdiv($i, 3);
                $this->setF($a, $b, $bit); $this->setF($b, $a, $bit);
            }
        }
    }

    private function alignmentPositions($ver) {
        if ($ver === 1) return [];
        $na = intdiv($ver, 7) + 2;
        $step = (int)(ceil(($ver * 4 + 4) / ($na * 2 - 2)) * 2);
        $res = [6];
        for ($i = 0, $p = $this->size - 7; $i < $na - 1; $i++, $p -= $step) array_splice($res, 1, 0, [$p]);
        return $res;
    }

    private function drawFormatBits($mask) {
        $data = (0 << 3) | $mask; // level M = 0
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $g = fn($i) => (($bits >> $i) & 1) === 1;
        $n = $this->size;
        for ($i = 0; $i <= 5; $i++) $this->setF(8, $i, $g($i));
        $this->setF(8, 7, $g(6)); $this->setF(8, 8, $g(7)); $this->setF(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) $this->setF(14 - $i, 8, $g($i));
        for ($i = 0; $i < 8; $i++) $this->setF($n - 1 - $i, 8, $g($i));
        for ($i = 8; $i < 15; $i++) $this->setF(8, $n - 15 + $i, $g($i));
        $this->setF(8, $n - 8, true);
    }

    private function drawCodewords(array $data) {
        $n = $this->size; $i = 0; $total = count($data) * 8;
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) $right = 5;
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $n - 1 - $vert : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask($mask) {
        $n = $this->size;
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) {
            switch ($mask) {
                case 0: $inv = ($x + $y) % 2 === 0; break;
                case 1: $inv = $y % 2 === 0; break;
                case 2: $inv = $x % 3 === 0; break;
                case 3: $inv = ($x + $y) % 3 === 0; break;
                case 4: $inv = (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0; break;
                case 5: $inv = $x * $y % 2 + $x * $y % 3 === 0; break;
                case 6: $inv = ($x * $y % 2 + $x * $y % 3) % 2 === 0; break;
                default: $inv = (($x + $y) % 2 + $x * $y % 3) % 2 === 0;
            }
            if ($inv && !$this->isFunction[$y][$x]) $this->modules[$y][$x] = !$this->modules[$y][$x];
        }
    }

    /** Simplified penalty (runs, 2x2 blocks, dark/light balance) - enough to pick a good mask */
    private function penalty() {
        $n = $this->size; $m = $this->modules; $score = 0; $dark = 0;
        for ($y = 0; $y < $n; $y++) {
            $runX = 1; $runY = 1;
            for ($x = 0; $x < $n; $x++) {
                if ($m[$y][$x]) $dark++;
                if ($x > 0) {
                    if ($m[$y][$x] === $m[$y][$x - 1]) { $runX++; if ($runX === 5) $score += 3; elseif ($runX > 5) $score++; } else $runX = 1;
                    if ($m[$x][$y] === $m[$x - 1][$y]) { $runY++; if ($runY === 5) $score += 3; elseif ($runY > 5) $score++; } else $runY = 1;
                }
                if ($x > 0 && $y > 0) {
                    $c = $m[$y][$x];
                    if ($c === $m[$y][$x - 1] && $c === $m[$y - 1][$x] && $c === $m[$y - 1][$x - 1]) $score += 3;
                }
            }
        }
        $k = (int)ceil(abs($dark * 20 - $n * $n * 10) / ($n * $n)) - 1;
        return $score + max(0, $k) * 10;
    }

    private static function rsMul($x, $y) {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    private static function rsDivisor($degree) {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::rsMul($result[$j], $root);
                if ($j + 1 < $degree) $result[$j] ^= $result[$j + 1];
            }
            $root = self::rsMul($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder(array $data, array $divisor) {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) $result[$i] ^= self::rsMul($coef, $factor);
        }
        return $result;
    }
}
