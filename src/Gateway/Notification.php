<?php


namespace Dohone\Gateway;


/**
 * Checks of the notifications Dohone sends to the notifyUrl (MD5, base 16, of a concatenation ending with the
 * hashing code of the account, shown on the profile page of the Dohone account).
 */
class Notification
{
    /**
     * Pay-in (request_to_pay, web payment): MD5(idReqDoh + rI + rMt + hashing code)
     */
    public static function verifyPayIn(array $data, ?string $hashCode = null): bool
    {
        return self::matches(
            self::get($data, 'idReqDoh') . self::get($data, 'rI') . self::get($data, 'rMt'),
            self::get($data, 'hash'),
            $hashCode
        );
    }

    /**
     * Payout (cash_in), GET url-encoded: MD5(refTrans + issuertrxref + amount + hashing code).
     * issuertrxref is the transID received, as it was sent (encoded by Reference when it was a UUID).
     */
    public static function verifyPayOut(array $data, ?string $hashCode = null): bool
    {
        return self::matches(
            self::get($data, 'refTrans') . self::get($data, 'transID') . self::get($data, 'amount'),
            self::get($data, 'Hash', self::get($data, 'hash')),
            $hashCode
        );
    }

    /**
     * The transaction reference of the merchant in a pay-in notification (rI), decoded back to the UUID if it was encoded
     */
    public static function payInTransactionId(array $data): ?string
    {
        $reference = self::get($data, 'rI');
        return $reference === '' ? null : Reference::decode($reference);
    }

    /**
     * The transaction reference of the merchant in a payout notification, decoded back to the UUID if it was encoded
     */
    public static function payOutTransactionId(array $data): ?string
    {
        $transId = self::get($data, 'transID');
        return $transId === '' ? null : Reference::decode($transId);
    }

    /**
     * Payout notification status: SUCCESS or CANCELED
     */
    public static function payOutStatus(array $data): string
    {
        return strtoupper(self::get($data, 'status'));
    }

    /**
     * The hashing code of the account: dohone.payOutHashCode (DOHONE_MERCHANT_HASH), the same code for pay-in and payout
     */
    public static function hashCode(): string
    {
        return (string)config('dohone.payOutHashCode');
    }

    private static function matches(string $payload, string $received, ?string $hashCode): bool
    {
        $hashCode = $hashCode ?? self::hashCode();
        if ($received === '' || $hashCode === '') {
            return false;
        }

        return hash_equals(md5($payload . $hashCode), strtolower($received));
    }

    private static function get(array $data, string $key, string $default = ''): string
    {
        $value = $data[$key] ?? null;
        return is_scalar($value) ? trim((string)$value) : $default;
    }
}
