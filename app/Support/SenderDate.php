<?php

namespace App\Support;

/**
 * The dates a sender may put on what it pushes (an order, an alert, a reading).
 *
 * The database stores them as TIMESTAMP, which only holds 1970 to 2038: a date outside it was a server error. And a
 * reading dated in the far future would, for the domotics module, be "newer" than every later reading and freeze
 * that measure for good. So a date must be after the year 2000 and at most a day ahead (clocks of devices drift).
 */
final class SenderDate
{
    public const Earliest = '2000-01-01';

    public const Latest = '+1 day';

    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        // A string only, and `bail` so the later rules never see anything else: a bare number reaching the date comparison made it fail with a server error.
        return ['bail', 'string', 'max:40', 'date', 'after_or_equal:'.self::Earliest, 'before_or_equal:'.self::Latest];
    }
}
