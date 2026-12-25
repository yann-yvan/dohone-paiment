<?php


namespace Dohone\PayIn;


use Dohone\Gateway\Reference;

/**
 * What the pay-ins of the API Exchange have in common: amount, references, notification, customer, operator.
 */
abstract class ApiPayIn
{
    protected $amount;
    protected $currency;
    protected $commandID;
    protected $description;
    protected $notifyPage;
    protected $clientPhone;
    protected $method;

    /**
     * The payment object sent to /payment/send
     */
    abstract public function getData(): array;

    protected function commonData(string $intent): array
    {
        return [
            'intent' => $intent,
            'createtime' => (int)round(microtime(true) * 1000),
            'amount' => is_numeric($this->amount) && (float)$this->amount == (int)$this->amount ? (int)$this->amount : $this->amount,
            'currency' => $this->currency ?: config('dohone.currency'),
            'description' => $this->description === null ? null : mb_substr(mb_convert_encoding((string)$this->description, 'UTF-8', 'UTF-8'), 0, 255),
            'issuertrxref' => $this->commandID === null ? null : Reference::encode($this->commandID),
            'notifyUrl' => $this->notifyPage ?: config('dohone.payInNotifyPage'),
        ];
    }

    protected function commonRules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string'],
            'issuertrxref' => ['required', 'string', 'max:' . Reference::MAX_LENGTH],
            'notifyUrl' => ['required', 'url', 'max:255'],
        ];
    }

    /**
     * A name ("orange") or a Gimac / Canal 1 ID (100 and above): a former code without equivalent is refused
     */
    protected function operatorRule(): string
    {
        return 'regex:/^([a-z]+|\d{3,})$/';
    }

    protected static function withoutEmpty(array $data): array
    {
        return array_filter($data, function ($value) {
            return $value !== null && $value !== '';
        });
    }

    protected function phoneDigits(): string
    {
        return preg_replace('/\D/', '', (string)$this->clientPhone);
    }

    /**
     * Amount in XAF, without decimals
     */
    public function setAmount($amount): self
    {
        $this->amount = $amount;
        return $this;
    }

    public function setCurrency($currency): self
    {
        $this->currency = $currency;
        return $this;
    }

    /**
     * Your unique reference (30 characters at most). A UUID is encoded on 28 characters: read it back from the
     * notification with Dohone\Gateway\Notification::payInTransactionId().
     */
    public function setCommandID($commandID): self
    {
        $this->commandID = $commandID;
        return $this;
    }

    public function setDescription($description): self
    {
        $this->description = $description;
        return $this;
    }

    /**
     * URL called by Dohone, server to server, when the payment succeeds
     */
    public function setNotifyPage($notifyPage): self
    {
        $this->notifyPage = $notifyPage;
        return $this;
    }

    /**
     * Phone of the customer with the country code (237699442200): pre-filled on the page of a web payment, asked to
     * confirm by a request to pay
     */
    public function setClientPhone($clientPhone): self
    {
        $this->clientPhone = $clientPhone;
        return $this;
    }

    /**
     * Operator: Dohone\Gateway\Operator, an ID of the tutorial ("622"), or a former DohonePayIn code.
     * Optional for a web payment (the customer chooses on the page), required for a request to pay.
     */
    public function setMethod($method): self
    {
        $this->method = $method;
        return $this;
    }
}
