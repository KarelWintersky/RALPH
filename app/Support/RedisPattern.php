<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Redis glob matcher (adapted from Redis stringmatchlen()).
 *
 * A key matches only when both signed-char and unsigned-char ABIs agree,
 * matching the behaviour of the upstream filter.
 */
final class RedisPattern
{
    public static function matches(string $pattern, string $string): bool
    {
        return self::matchesAbi($pattern, $string, true)
            && self::matchesAbi($pattern, $string, false);
    }

    private static function rangeByte(string $character, bool $signed): int
    {
        $value = ord($character);
        if ($signed && $value >= 128) {
            return $value - 256;
        }
        return $value;
    }

    private static function matchesAbi(string $pattern, string $string, bool $signed): bool
    {
        $skipLongerMatches = false;

        return self::matchesImpl(
            $pattern,
            0,
            strlen($pattern),
            $string,
            0,
            strlen($string),
            $skipLongerMatches,
            0,
            $signed
        );
    }

    private static function matchesImpl(
        string $pattern,
        int $patternOffset,
        int $patternLength,
        string $string,
        int $stringOffset,
        int $stringLength,
        bool &$skipLongerMatches,
        int $nesting,
        bool $signed
    ): bool {
        if ($nesting > 1000) {
            return false;
        }

        while ($patternLength && $stringLength) {
            switch ($pattern[$patternOffset]) {
                case '*':
                    while ($patternLength > 1 && $pattern[$patternOffset + 1] === '*') {
                        ++$patternOffset;
                        --$patternLength;
                    }

                    if ($patternLength === 1) {
                        return true;
                    }

                    while ($stringLength) {
                        if (self::matchesImpl(
                            $pattern,
                            $patternOffset + 1,
                            $patternLength - 1,
                            $string,
                            $stringOffset,
                            $stringLength,
                            $skipLongerMatches,
                            $nesting + 1,
                            $signed
                        )) {
                            return true;
                        }

                        if ($skipLongerMatches) {
                            return false;
                        }

                        ++$stringOffset;
                        --$stringLength;
                    }

                    $skipLongerMatches = true;
                    return false;

                case '?':
                    ++$stringOffset;
                    --$stringLength;
                    break;

                case '[':
                    ++$patternOffset;
                    --$patternLength;

                    $not = $patternLength && $pattern[$patternOffset] === '^';
                    if ($not) {
                        ++$patternOffset;
                        --$patternLength;
                    }

                    $match = false;
                    while (true) {
                        if ($patternLength >= 2 && $pattern[$patternOffset] === '\\') {
                            ++$patternOffset;
                            --$patternLength;
                            if ($pattern[$patternOffset] === $string[$stringOffset]) {
                                $match = true;
                            }
                        } elseif ($patternLength && $pattern[$patternOffset] === ']') {
                            break;
                        } elseif ($patternLength === 0) {
                            --$patternOffset;
                            ++$patternLength;
                            break;
                        } elseif ($patternLength >= 3 && $pattern[$patternOffset + 1] === '-') {
                            $start = self::rangeByte($pattern[$patternOffset], $signed);
                            $end = self::rangeByte($pattern[$patternOffset + 2], $signed);
                            $character = self::rangeByte($string[$stringOffset], $signed);

                            if ($start > $end) {
                                [$start, $end] = [$end, $start];
                            }

                            $patternOffset += 2;
                            $patternLength -= 2;
                            if ($character >= $start && $character <= $end) {
                                $match = true;
                            }
                        } elseif ($pattern[$patternOffset] === $string[$stringOffset]) {
                            $match = true;
                        }

                        ++$patternOffset;
                        --$patternLength;
                    }

                    if ($not) {
                        $match = !$match;
                    }
                    if (!$match) {
                        return false;
                    }

                    ++$stringOffset;
                    --$stringLength;
                    break;

                case '\\':
                    if ($patternLength >= 2) {
                        ++$patternOffset;
                        --$patternLength;
                    }
                    // Fall through and compare the escaped byte.
                default:
                    if ($pattern[$patternOffset] !== $string[$stringOffset]) {
                        return false;
                    }

                    ++$stringOffset;
                    --$stringLength;
                    break;
            }

            ++$patternOffset;
            --$patternLength;

            if ($stringLength === 0) {
                while ($patternLength && $pattern[$patternOffset] === '*') {
                    ++$patternOffset;
                    --$patternLength;
                }
                break;
            }
        }

        return $patternLength === 0 && $stringLength === 0;
    }
}
