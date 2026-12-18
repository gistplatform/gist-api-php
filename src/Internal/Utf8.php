<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

final class Utf8
{
    public static function scrub(string $value): string
    {
        if ($value === '' || preg_match('//u', $value) === 1) {
            return $value;
        }

        $result = '';
        $length = strlen($value);
        $index = 0;
        while ($index < $length) {
            $byte = ord($value[$index]);
            if ($byte <= 0x7F) {
                $result .= $value[$index];
                $index++;
                continue;
            }

            $needed = 0;
            $minimum = 0;
            $codePoint = 0;
            if ($byte >= 0xC2 && $byte <= 0xDF) {
                $needed = 1;
                $minimum = 0x80;
                $codePoint = $byte & 0x1F;
            } elseif ($byte >= 0xE0 && $byte <= 0xEF) {
                $needed = 2;
                $minimum = 0x800;
                $codePoint = $byte & 0x0F;
            } elseif ($byte >= 0xF0 && $byte <= 0xF4) {
                $needed = 3;
                $minimum = 0x10000;
                $codePoint = $byte & 0x07;
            } else {
                $result .= "\u{FFFD}";
                $index++;
                continue;
            }

            if ($index + $needed >= $length) {
                $result .= "\u{FFFD}";
                $index++;
                continue;
            }

            $valid = true;
            for ($offset = 1; $offset <= $needed; $offset++) {
                $continuation = ord($value[$index + $offset]);
                if (($continuation & 0xC0) !== 0x80) {
                    $valid = false;
                    break;
                }
                $codePoint = ($codePoint << 6) | ($continuation & 0x3F);
            }

            if (
                !$valid
                || $codePoint < $minimum
                || $codePoint > 0x10FFFF
                || ($codePoint >= 0xD800 && $codePoint <= 0xDFFF)
            ) {
                $result .= "\u{FFFD}";
                $index++;
                continue;
            }

            $result .= substr($value, $index, $needed + 1);
            $index += $needed + 1;
        }

        return $result;
    }
}
