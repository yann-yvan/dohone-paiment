<?php


namespace Dohone\Gateway;


/**
 * Operator IDs of the API Exchange ("tomember", chapter II.4 of the tutorial v1.1.12).
 * Direct operators are named; Gimac (100+) and Canal 1 (6xx) operators are numeric IDs passed as they are.
 */
class Operator
{
    const ORANGE = 'orange';
    const MTN = 'mtn';
    const YOOMEE = 'yoomee';
    const EXPRESS_UNION = 'eum';
    const DOHONE = 'dohone';
    const VISA = 'visa';

    /**
     * Payout modes of the former /transfert API (DohonePayOut constants) and their API Exchange equivalent.
     */
    const LEGACY_PAYOUT_MODES = [
        1 => self::DOHONE,
        3 => self::EXPRESS_UNION,
        5 => self::MTN,
        6 => self::ORANGE,
    ];

    /**
     * The "tomember" value for a payout: a former mode (1, 3, 5, 6) is translated, anything else is kept.
     */
    public static function forPayout($mode): ?string
    {
        if ($mode === null || $mode === '') {
            return null;
        }

        if (is_numeric($mode) && array_key_exists((int)$mode, self::LEGACY_PAYOUT_MODES) && (string)(int)$mode === (string)$mode) {
            return self::LEGACY_PAYOUT_MODES[(int)$mode];
        }

        $mode = trim((string)$mode);
        return is_numeric($mode) ? $mode : strtolower($mode);
    }
}
