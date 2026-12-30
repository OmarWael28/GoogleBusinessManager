<?php
namespace App\Support;

/** The Reviews API (v1alpha) sends an integer; the older v4.9 API sent a word. */
class Stars
{
    public static function of(mixed $rating): int
    {
        $n = is_numeric($rating) ? (int) $rating
            : (['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5][$rating] ?? 0);

        return $n >= 1 && $n <= 5 ? $n : 0;
    }
}
