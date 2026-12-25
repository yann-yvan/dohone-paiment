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
     * Payment methods of the former /pay API (DohonePayIn constants, 16 = Visa / Mastercard). YUP (17) is gone.
     */
    const LEGACY_PAYIN_METHODS = [
        1 => self::MTN,
        2 => self::ORANGE,
        3 => self::EXPRESS_UNION,
        10 => self::DOHONE,
        16 => self::VISA,
    ];

    /**
     * The operator ID for a pay-in: a former method (1, 2, 3, 10, 16) is translated, anything else is kept.
     */
    public static function forPayIn($method): ?string
    {
        return self::translate($method, self::LEGACY_PAYIN_METHODS);
    }

    /**
     * The "tomember" value for a payout: a former mode (1, 3, 5, 6) is translated, anything else is kept.
     */
    public static function forPayout($mode): ?string
    {
        return self::translate($mode, self::LEGACY_PAYOUT_MODES);
    }

    private static function translate($mode, array $legacy): ?string
    {
        if ($mode === null || $mode === '') {
            return null;
        }

        if (is_numeric($mode) && array_key_exists((int)$mode, $legacy) && (string)(int)$mode === (string)$mode) {
            return $legacy[(int)$mode];
        }

        $mode = trim((string)$mode);
        return is_numeric($mode) ? $mode : strtolower($mode);
    }
}
