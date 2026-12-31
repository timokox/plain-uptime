<?php

declare(strict_types=1);

namespace App\Core;

use LengthException;
use SensitiveParameter;

/**
 * Draws a QR code (ISO/IEC 18004) of one fixed size: version 6, error correction L, mask 0. That is
 * enough for the address of a one-time code, and it avoids a library with all 40 sizes.
 */
final class QrCode
{
    /** Longest text in bytes. */
    public const int MAX_LENGTH = 134;
    /** Modules on each side, without the margin. */
    public const int SIZE = 41;

    private const int BLOCKS = 2;
    private const int DATA_PER_BLOCK = 68;
    private const int CORRECTION_PER_BLOCK = 18;
    /** Error correction L and mask 0, with their check bits. */
    private const int FORMAT = 0b111011111000100;

    /** @var array<int, array<int, bool>> row => column => is dark */
    private array $modules = [];

    private function __construct(#[SensitiveParameter] string $text)
    {
        $this->drawPatterns();
        $this->drawData(self::codewords($text));
    }

    /** @return list<list<bool>> rows of modules, true for dark ones */
    public static function modules(#[SensitiveParameter] string $text): array
    {
        $rows = new self($text)->modules;
        ksort($rows);

        return array_map(static function (array $row): array {
            ksort($row);
            return array_values($row);
        }, array_values($rows));
    }

    /** All dark modules as the path of an SVG image, one unit for each module. */
    public static function path(#[SensitiveParameter] string $text): string
    {
        $path = '';
        foreach (self::modules($text) as $y => $row) {
            foreach (array_keys($row, true, true) as $x) {
                $path .= "M{$x} {$y}h1v1h-1z";
            }
        }

        return $path;
    }

    private function drawPatterns(): void
    {
        $last = self::SIZE - 1;
        for ($i = 0; $i < self::SIZE; $i++) {
            $this->modules[6][$i] = $this->modules[$i][6] = $i % 2 === 0;
        }
        foreach ([[3, 3], [3, $last - 3], [$last - 3, 3]] as [$row, $column]) {
            $this->drawSquare($row, $column, 4, [2, 4]);
        }
        $this->drawSquare($last - 6, $last - 6, 2, [1]);

        for ($i = 0; $i < 15; $i++) {
            $isDark = (self::FORMAT >> $i & 1) === 1;
            // Once around the corner at the top left, once split between the other two.
            [$row, $column] = $i < 8 ? [$i + (int) ($i > 5), 8] : [8, $i === 8 ? 7 : 14 - $i];
            $this->modules[$row][$column] = $isDark;
            [$row, $column] = $i < 8 ? [8, $last - $i] : [self::SIZE - 15 + $i, 8];
            $this->modules[$row][$column] = $isDark;
        }
        $this->modules[self::SIZE - 8][8] = true;
    }

    /** @param list<int> $lightRings distances from the centre that stay light */
    private function drawSquare(int $centreRow, int $centreColumn, int $radius, array $lightRings): void
    {
        foreach (range(-$radius, $radius) as $y) {
            foreach (range(-$radius, $radius) as $x) {
                [$row, $column] = [$centreRow + $y, $centreColumn + $x];
                if (min($row, $column) >= 0 && max($row, $column) < self::SIZE) {
                    $this->modules[$row][$column] = !in_array(max(abs($x), abs($y)), $lightRings, true);
                }
            }
        }
    }

    /** @param list<int> $codewords filled in from the bottom right in columns of two, up and down in turns */
    private function drawData(array $codewords): void
    {
        $bits = implode('', array_map(static fn (int $codeword): string => sprintf('%08b', $codeword), $codewords));
        $position = 0;
        $isUpward = true;
        for ($right = self::SIZE - 1; $right > 0; $right -= 2) {
            if ($right === 6) {
                $right--;
            }
            $rows = range(0, self::SIZE - 1);
            foreach ($isUpward ? array_reverse($rows) : $rows as $row) {
                foreach ([$right, $right - 1] as $column) {
                    if (!isset($this->modules[$row][$column])) {
                        $isMasked = ($row + $column) % 2 === 0;
                        $this->modules[$row][$column] = (($bits[$position++] ?? '0') === '1') !== $isMasked;
                    }
                }
            }
            $isUpward = !$isUpward;
        }
    }

    /** @return list<int> data and error correction in the order in which they are drawn */
    private static function codewords(#[SensitiveParameter] string $text): array
    {
        if (strlen($text) > self::MAX_LENGTH) {
            throw new LengthException('The text is too long for a QR code.');
        }
        // Mode "bytes", length, text and end mark.
        $hex = '4' . sprintf('%02x', strlen($text)) . bin2hex($text) . '0';
        $data = array_map(hexdec(...), str_split($hex, 2));
        for ($i = 0; count($data) < self::BLOCKS * self::DATA_PER_BLOCK; $i++) {
            $data[] = $i % 2 === 0 ? 0xEC : 0x11;
        }

        $blocks = array_chunk($data, self::DATA_PER_BLOCK);
        $corrections = array_map(self::correction(...), $blocks);

        return [...self::interleave($blocks), ...self::interleave($corrections)];
    }

    /**
     * @param list<list<int>> $blocks
     * @return list<int>
     */
    private static function interleave(array $blocks): array
    {
        return array_merge(...array_map(static fn (int ...$column): array => $column, ...$blocks));
    }

    /**
     * Reed-Solomon code: the remainder of the data divided by the generator polynomial.
     *
     * @param list<int> $data
     * @return list<int>
     */
    private static function correction(array $data): array
    {
        $generator = [1];
        $root = 1;
        for ($i = 0; $i < self::CORRECTION_PER_BLOCK; $i++) {
            $generator[] = 0;
            for ($j = count($generator) - 1; $j > 0; $j--) {
                $generator[$j] ^= self::multiply($generator[$j - 1], $root);
            }
            $root = self::multiply($root, 2);
        }

        $remainder = array_fill(0, self::CORRECTION_PER_BLOCK, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($remainder);
            $remainder[] = 0;
            foreach ($remainder as $i => $value) {
                $remainder[$i] = $value ^ self::multiply($generator[$i + 1], $factor);
            }
        }

        return $remainder;
    }

    /** Multiplication in the finite field with 256 elements that QR codes use. */
    private static function multiply(int $a, int $b): int
    {
        $product = 0;
        for (; $b > 0; $b >>= 1) {
            $product ^= ($b & 1) * $a;
            $a = $a << 1 ^ ($a >> 7) * 0x11D;
        }

        return $product;
    }
}
