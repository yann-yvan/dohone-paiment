<?php


namespace Dohone\Gateway;


/**
 * Dohone limits issuertrxref to 30 characters, a UUID has 36. A UUID is sent as "DU" + its 16 bytes in base32
 * (RFC 4648 alphabet, no padding): 28 characters, letters and digits only, and decoded back from the notification.
 * Any other reference is sent as it is.
 */
class Reference
{
    const MAX_LENGTH = 30;
    const PREFIX = 'DU';
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public static function encode($reference): string
    {
        $reference = (string)$reference;
        if (strlen($reference) <= self::MAX_LENGTH || !preg_match(self::UUID_PATTERN, $reference)) {
            return $reference;
        }

        $bits = '';
        foreach (str_split(hex2bin(str_replace('-', '', strtolower($reference)))) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split(str_pad($bits, (int)ceil(strlen($bits) / 5) * 5, '0'), 5) as $chunk) {
            $encoded .= self::ALPHABET[bindec($chunk)];
        }

        return self::PREFIX . $encoded;
    }

    /**
     * The original reference (UUID in lower case) of an encoded one; any other value is returned unchanged.
     */
    public static function decode($reference): ?string
    {
        if ($reference === null) {
            return null;
        }

        $reference = trim((string)$reference);
        $upper = strtoupper($reference);
        if (strlen($upper) !== 28 || strpos($upper, self::PREFIX) !== 0 || !preg_match('/^[A-Z2-7]{26}$/', substr($upper, 2))) {
            return $reference;
        }

        $bits = '';
        foreach (str_split(substr($upper, 2)) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $hex = '';
        foreach (str_split(substr($bits, 0, 128), 8) as $byte) {
            $hex .= str_pad(dechex(bindec($byte)), 2, '0', STR_PAD_LEFT);
        }

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
