<?php


namespace Dohone\PayOut\Transfer;


use Dohone\DohoneResponse;
use Dohone\Gateway\ApiExchange;
use Dohone\Gateway\DohoneApiException;
use Dohone\Gateway\Operator;
use Dohone\Gateway\Reference;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Payout through the Dohone API Exchange (intent "cash_in", tutorial v1.1.12): the former /transfert endpoint is no
 * longer served. The setters are unchanged; the former modes (5 = MTN, 6 = Orange, 3 = Express Union, 1 = Dohone)
 * are translated to the new operator IDs.
 */
abstract class DohoneTransfer
{
    private $amount;
    private $payerPhoneAccount;
    private $method;
    private $currency;
    private $receiverName;
    private $receiverAccount;
    private $receiverCity;
    private $receiverCountry;
    private $transactionID;
    private $receiverID;
    private $notifyUrl;
    private $hashCode;
    private $description;

    /**
     * @return mixed
     */
    public function getReceiverID()
    {
        return $this->receiverID;
    }

    /**
     * @param mixed $receiverID
     *
     * @return DohoneTransfer
     */
    public function setReceiverID($receiverID)
    {
        $this->receiverID = $receiverID;
        return $this;
    }

    /**
     * Send the payout.
     *
     * isSuccess() is true when Dohone took the request: ACCEPTED (the receiver has the money), PENDING (the
     * notification will give the final status) or UNKNOWN (timeout, the request may have been processed).
     * getMessage() ends with " / {acquirertrxref}" when Dohone gave a reference.
     *
     * @return DohoneResponse
     */
    public function post()
    {
        $validator = Validator::make($this->getData(), $this->getRules());
        if ($validator->fails()) {
            return $this->reply(false, 'Please set all required values listed in errors logs', $validator->errors());
        }

        $api = new ApiExchange();
        if (!$api->hasCredentials()) {
            return $this->reply(false, 'Dohone API Exchange credentials are missing: set DOHONE_API_USERNAME and DOHONE_API_PASSWORD');
        }

        try {
            $response = $api->send($this->getData());
        } catch (ConnectionException $exception) {
            if (self::isTimeout($exception)) {
                // Sent but unanswered: Dohone may have paid, only the notification can settle it
                return $this->reply(true, DohoneResponse::STATE_UNKNOWN . ' : ' . $exception->getMessage(), null, false, null, DohoneResponse::STATE_UNKNOWN);
            }
            return $this->reply(false, $exception->getMessage());
        } catch (DohoneApiException $exception) {
            return $this->reply(false, $exception->getMessage());
        }

        return $this->parse($response);
    }

    /**
     * The cash_in payment object sent to /payment/send
     *
     * @return array
     */
    public function getData()
    {
        $data = [
            'intent'               => 'cash_in',
            'createtime'           => (int)round(microtime(true) * 1000),
            'amount'               => $this->normalizedAmount(),
            'currency'             => $this->getCurrency(),
            'walletdestination'    => $this->getReceiverAccount() === null ? null : preg_replace('/[\s+]/', '', (string)$this->getReceiverAccount()),
            'tomember'             => Operator::forPayout($this->getMethod()),
            'issuertrxref'         => $this->getTransactionID() === null ? null : Reference::encode($this->getTransactionID()),
            'notifyUrl'            => $this->getNotifyUrl(),
            'description'          => $this->getDescription() === null ? null : Str::limit($this->sanitize_string((string)$this->getDescription()), 250, ''),
            'receivercustomerdata' => $this->receiverCustomerData(),
        ];

        return array_filter($data, function ($value) {
            return $value !== null && $value !== '';
        });
    }

    private function normalizedAmount()
    {
        $amount = $this->getAmount();
        if (is_numeric($amount) && (float)$amount == (int)$amount) {
            return (int)$amount;
        }

        return $amount;
    }

    /**
     * @return mixed
     */
    public function getAmount()
    {
        return $this->amount;
    }

    /**
     * Amount in XAF, without decimals
     *
     * @param mixed $amount
     *
     * @return DohoneTransfer
     */
    public function setAmount($amount)
    {
        $this->amount = $amount;
        return $this;
    }

    /**
     * @return mixed
     */
    public function getCurrency()
    {
        return empty($this->currency) ? config("dohone.currency") : $this->currency;
    }

    /**
     * @param mixed $currency
     *
     * @return DohoneTransfer
     */
    public function setCurrency($currency)
    {
        $this->currency = $currency;
        return $this;
    }

    /**
     * @return mixed
     */
    public function getReceiverAccount()
    {
        return $this->receiverAccount;
    }

    /**
     * Phone number (with the country code, ex: 237699442200), wallet or IBAN of the receiver
     *
     * @param mixed $receiverAccount
     *
     * @return DohoneTransfer
     */
    public function setReceiverAccount($receiverAccount)
    {
        $this->receiverAccount = $receiverAccount;
        return $this;
    }

    /**
     * @return mixed
     */
    public function getMethod()
    {
        return $this->method;
    }

    /**
     * Operator: a former mode (DohonePayOut::MTN = 5, DohonePayOut::ORANGE = 6, ...) or an API Exchange operator ID
     * (Dohone\Gateway\Operator::MTN, "orange", "101", ...)
     *
     * @param mixed $method
     *
     * @return DohoneTransfer
     */
    public function setMethod($method)
    {
        $this->method = $method;
        return $this;
    }

    /**
     * @return mixed
     */
    public function getTransactionID()
    {
        return $this->transactionID;
    }

    /**
     * Your unique reference (issuertrxref, 30 characters at most). A UUID is encoded on 28 characters
     * (Dohone\Gateway\Reference), decode the transID of the notification with Dohone\Gateway\Notification::payOutTransactionId().
     *
     * @param mixed $transactionID
     *
     * @return DohoneTransfer
     */
    public function setTransactionID($transactionID)
    {
        $this->transactionID = $transactionID;
        return $this;
    }

    /**
     * @return mixed
     */
    public function getNotifyUrl()
    {
        return empty($this->notifyUrl) ? config('dohone.payOutNotifyPage') : $this->notifyUrl;
    }

    /**
     * URL called by Dohone (GET) with the final status of the payout (SUCCESS or CANCELED)
     *
     * @param mixed $notifyUrl
     *
     * @return DohoneTransfer
     */
    public function setNotifyUrl($notifyUrl)
    {
        $this->notifyUrl = $notifyUrl;
        return $this;
    }

    /**
     * @return mixed
     */
    public function getDescription()
    {
        return $this->description;
    }

    /**
     * @param mixed $description
     *
     * @return DohoneTransfer
     */
    public function setDescription($description)
    {
        $this->description = $description;
        return $this;
    }

    public function sanitize_string(string $value): string
    {
        // 1️⃣ Remove accents (é → e, ñ → n, etc.)
        $value = Str::ascii($value);

        // 2️⃣ Remove emojis and other non-standard Unicode characters
        $value = preg_replace([
            '/[\x{1F600}-\x{1F64F}]/u', // Emoticons
            '/[\x{1F300}-\x{1F5FF}]/u', // Symbols & pictographs
            '/[\x{1F680}-\x{1F6FF}]/u', // Transport & map symbols
            '/[\x{1F1E0}-\x{1F1FF}]/u', // Flags
            '/[\x{2600}-\x{26FF}]/u',   // Misc symbols
            '/[\x{2700}-\x{27BF}]/u',   // Dingbats
            '/[^\x20-\x7E]/',           // Remove non-ASCII leftovers
        ], '', $value);

        // 3️⃣ Clean up spaces
        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /**
     * Receiver's first and last name: the first word, then the rest of the name
     */
    protected function receiverCustomerData(): ?array
    {
        $name = $this->getReceiverName() === null ? '' : $this->sanitize_string((string)$this->getReceiverName());
        if ($name === '') {
            return null;
        }

        $parts = explode(' ', $name, 2);
        return [
            'firstname'  => $parts[0],
            'secondname' => $parts[1] ?? '',
        ];
    }

    /**
     * @return mixed
     */
    public function getReceiverName()
    {
        return $this->receiverName;
    }

    /**
     * @param mixed $receiverName
     *
     * @return DohoneTransfer
     */
    public function setReceiverName($receiverName)
    {
        $this->receiverName = $receiverName;
        return $this;
    }

    protected function getRules()
    {
        return array_merge($this->validatorRules(), [
            'walletdestination'              => ['required', 'string', 'max:35'],
            'tomember'                       => ['required', 'string', 'max:20'],
            'amount'                         => ['required', 'integer', 'min:1'],
            'issuertrxref'                   => ['required', 'string', 'max:' . Reference::MAX_LENGTH],
            'currency'                       => ['required', 'string'],
            'receivercustomerdata.firstname' => ['required', 'string'],
            'notifyUrl'                      => ['required', 'url'],
        ]);
    }

    protected abstract function validatorRules();

    /**
     * @return DohoneResponse
     */
    protected function reply($success, $message, $errors = null, $codeRequired = false, $redirectUrl = null, $state = null, $reference = null, $operatorReference = null, $body = null)
    {
        return new DohoneResponse($success, $message, $errors, $codeRequired, $redirectUrl, $state, $reference, $operatorReference, $body);
    }

    private static function isTimeout(ConnectionException $exception): bool
    {
        $message = $exception->getMessage();
        return Str::contains($message, ['cURL error 28', 'timed out', 'Operation timed out']);
    }

    /**
     * cash_in answer: state ACCEPTED | PENDING | REJECTED, acquirertrxref, tomembertrxref, error, error_description.
     * HTTP 200 success, 400 rejected, 403 service not allowed.
     */
    protected function parse(Response $response): DohoneResponse
    {
        $json              = $response->json();
        $json              = is_array($json) ? $json : [];
        $state             = strtoupper(trim((string)($json['state'] ?? '')));
        $reference         = isset($json['acquirertrxref']) && is_scalar($json['acquirertrxref']) ? (string)$json['acquirertrxref'] : null;
        $operatorReference = isset($json['tomembertrxref']) && is_scalar($json['tomembertrxref']) ? (string)$json['tomembertrxref'] : null;
        $error             = $json['error_description'] ?? $json['error'] ?? null;

        if ($state === '' && $response->successful() && empty($json['error']) && $reference !== null) {
            // No state but a reference and no error: not settled yet
            $state = DohoneResponse::STATE_PENDING;
        }

        $accepted = $response->successful() && in_array($state, [DohoneResponse::STATE_ACCEPTED, DohoneResponse::STATE_PENDING], true);
        if (!$accepted) {
            $message = is_scalar($error) && (string)$error !== '' ? (string)$error : $this->bodyText($response);
            return $this->reply(false, $message, null, false, null, $state === '' ? DohoneResponse::STATE_REJECTED : $state, $reference, $operatorReference, $json);
        }

        $message = $state;
        if (!empty($json['message']) && is_scalar($json['message'])) {
            $message .= ' : ' . $json['message'];
        }
        if ($reference !== null) {
            $message .= ' / ' . $reference;
        }

        return $this->reply(true, $message, null, false, null, $state, $reference, $operatorReference, $json);
    }

    private function bodyText(Response $response): string
    {
        $body = mb_convert_encoding($response->body(), 'UTF-8', 'UTF-8');
        return $body === '' ? 'Dohone answered HTTP ' . $response->status() : $body;
    }

    /**
     * @return mixed
     * @deprecated The API Exchange pays from the account of the authenticated user (DOHONE_API_USERNAME)
     */
    public function getPayerPhoneAccount()
    {
        return empty($this->payerPhoneAccount) ? config("dohone.payOutPhoneAccount") : $this->payerPhoneAccount;
    }

    /**
     * @param mixed $payerPhoneAccount
     *
     * @return DohoneTransfer
     * @deprecated The API Exchange pays from the account of the authenticated user (DOHONE_API_USERNAME)
     */
    public function setPayerPhoneAccount($payerPhoneAccount)
    {
        $this->payerPhoneAccount = $payerPhoneAccount;
        return $this;
    }

    /**
     * @return mixed
     * @deprecated Not sent by the API Exchange
     */
    public function getReceiverCity()
    {
        return $this->receiverCity;
    }

    /**
     * @param mixed $receiverCity
     *
     * @return DohoneTransfer
     * @deprecated Not sent by the API Exchange
     */
    public function setReceiverCity($receiverCity)
    {
        $this->receiverCity = $receiverCity;
        return $this;
    }

    /**
     * @return mixed
     * @deprecated Not sent by the API Exchange
     */
    public function getReceiverCountry()
    {
        return $this->receiverCountry;
    }

    /**
     * @param mixed $receiverCountry
     *
     * @return DohoneTransfer
     * @deprecated Not sent by the API Exchange
     */
    public function setReceiverCountry($receiverCountry)
    {
        $this->receiverCountry = $receiverCountry;
        return $this;
    }

    /**
     * Hashing code of the account, used to check the notifications (Dohone\Gateway\Notification)
     *
     * @return mixed
     */
    public function getHashCode()
    {
        return empty($this->hashCode) ? config("dohone.payOutHashCode") : $this->hashCode;
    }

    /**
     * @param mixed $hashCode
     *
     * @return DohoneTransfer
     */
    public function setHashCode($hashCode)
    {
        $this->hashCode = $hashCode;
        return $this;
    }

}
