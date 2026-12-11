<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Konversi timestamp internal aplikasi ke zona waktu tampilan.
 *
 * Timestamp tetap disimpan dalam UTC (timezone aplikasi), sedangkan
 * tampilan, ekspor, dan perhitungan tanggal lokal memakai zona waktu
 * instansi, secara default Asia/Jakarta (WIB).
 */
final class LocalTime
{
    public static function timezone(): string
    {
        return (string) config('app.display_timezone', 'Asia/Jakarta');
    }

    public static function convert(?CarbonInterface $date): ?Carbon
    {
        if ($date === null) {
            return null;
        }

        return Carbon::createFromInterface($date)
            ->setTimezone(self::timezone());
    }

    public static function format(?CarbonInterface $date, string $format): ?string
    {
        return self::convert($date)?->format($format);
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::timezone());
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }
}
