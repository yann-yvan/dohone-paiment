<?php


namespace Dohone\Gateway;


use Dohone\DohoneResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;

/**
 * Status of one of your transactions, by its Dohone reference (intent "bill_inquiry", tutorial v1.1.12 III.2).
 */
class Inquiry
{
    private const STATES = [
        'P' => DohoneResponse::STATE_ACCEPTED,
        'U' => DohoneResponse::STATE_PENDING,
        'F' => DohoneResponse::STATE_REJECTED,
    ];

    /**
     * isSuccess() / isAccepted(): paid. isPending(): not paid yet, or status unknown (no answer, error, transaction
     * not found): never a reason to fail the transaction. State REJECTED: failed or canceled.
     * The bill found, with its dueAmount to compare with yours, is in getBody()['bill'].
     */
    public static function status(string $reference): DohoneResponse
    {
        try {
            $response = (new ApiExchange())->send([
                'intent' => 'bill_inquiry',
                'createtime' => (int)round(microtime(true) * 1000),
                // Both must be unique for each inquiry, 20 and 12 characters at most
                'issuertrxref' => Str::random(20),
                'vouchercode' => Str::random(12),
                'tomember' => config('dohone.apiManager') ?: 'merchantmanager',
                'billInquiryData' => ['billRef' => $reference],
            ]);
        } catch (ConnectionException | DohoneApiException $exception) {
            return self::unknown($exception->getMessage(), $reference);
        }

        $body = ApiExchange::decode($response);
        if (!$response->successful() || !empty($body['error'])) {
            return self::unknown(ApiExchange::errorMessage($response), $reference, $body);
        }

        foreach (is_array($body['billList'] ?? null) ? $body['billList'] : [] as $bill) {
            // Only the bill asked for: another one must never make this transaction look paid
            if (!is_array($bill) || (string)($bill['billRef'] ?? '') !== $reference) {
                continue;
            }

            $state = self::STATES[strtoupper(trim((string)($bill['status'] ?? '')))] ?? DohoneResponse::STATE_UNKNOWN;
            $body['bill'] = $bill;
            return new DohoneResponse($state === DohoneResponse::STATE_ACCEPTED, $state . ' / ' . $reference, null, false, null, $state, $reference, null, $body);
        }

        return self::unknown('Dohone did not return the transaction ' . $reference, $reference, $body);
    }

    private static function unknown(string $message, string $reference, ?array $body = null): DohoneResponse
    {
        return new DohoneResponse(false, $message, null, false, null, DohoneResponse::STATE_UNKNOWN, $reference, null, $body);
    }
}
