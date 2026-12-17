<?php
declare(strict_types=1);

namespace App\Support;

final class Formatter
{
    /**
     * Convert from the server charset (if set) to UTF-8 and escape for HTML.
     */
    public static function html(string $str, ?string $charset = null): string
    {
        if ($charset !== null && $charset !== '') {
            $converted = @mb_convert_encoding($str, 'utf-8', $charset);
            $res = $converted === false ? $str : $converted;
        } else {
            $res = $str;
        }

        $escaped = htmlentities($res, ENT_QUOTES | ENT_SUBSTITUTE, 'utf-8');

        return ($escaped !== '' || $str === '')
            ? $escaped
            : '(' . strlen($str) . ' bytes)';
    }

    /**
     * Convert UTF-8 input into the server charset (if set).
     */
    public static function input(string $str, ?string $charset = null): string
    {
        if ($charset !== null && $charset !== '') {
            $converted = @mb_convert_encoding($str, $charset, 'utf-8');
            return $converted === false ? $str : $converted;
        }

        return $str;
    }

    public static function time(int $time): string
    {
        $minute = 60;
        $hour = $minute * 60;
        $day = $hour * 24;

        if ($time > $day) {
            $days = (int)floor($time / $day);
            $hours = (int)floor(($time / $hour) - (24 * $days));
            $minutes = (int)floor(($time / $minute) - (24 * 60 * $days) - ($hours * 60));
            $seconds = (int)floor($time - (24 * 60 * 60 * $days) - ($hours * 3600) - ($minutes * 60));
            return sprintf(
                '%d day%s %d hour%s %d min%s %d sec%s',
                $days, $days !== 1 ? 's' : '',
                $hours, $hours !== 1 ? 's' : '',
                $minutes, $minutes !== 1 ? 's' : '',
                $seconds, $seconds !== 1 ? 's' : ''
            );
        }

        if ($time > $hour) {
            $hours = (int)floor($time / $hour);
            $minutes = (int)floor(($time / $minute) - ($hours * 60));
            $seconds = (int)floor($time - ($hours * 3600) - ($minutes * 60));
            return sprintf(
                '%d hour%s %d min%s %d sec%s',
                $hours, $hours !== 1 ? 's' : '',
                $minutes, $minutes !== 1 ? 's' : '',
                $seconds, $seconds !== 1 ? 's' : ''
            );
        }

        if ($time > $minute) {
            $minutes = (int)floor($time / $minute);
            $seconds = (int)floor($time - ($minutes * 60));
            return sprintf(
                '%d min%s %d sec%s',
                $minutes, $minutes !== 1 ? 's' : '',
                $seconds, $seconds !== 1 ? 's' : ''
            );
        }

        return sprintf('%d sec%s', $time, $time !== 1 ? 's' : '');
    }

    public static function size(int|float $size): string
    {
        $sizes = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];

        if ($size == 0) {
            return '0 B';
        }

        $i = (int)floor(log((float)$size, 1024));
        return round($size / (1024 ** $i), 1) . ' ' . $sizes[$i];
    }

    public static function ttl(int $seconds): string
    {
        if ($seconds > 60) {
            return sprintf('%d (%s)', $seconds, self::time($seconds));
        }

        return (string)$seconds;
    }

    /**
     * Printable-ASCII random string (used to remove a list element by value).
     */
    public static function randomString(int $length): string
    {
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            $result .= chr(random_int(32, 126));
        }
        return $result;
    }
}
