<?php


namespace Dohone\PayIn;


use Dohone\DohoneResponse;
use Dohone\Gateway\ApiExchange;
use Dohone\Gateway\Operator;
use Illuminate\Support\Facades\Validator;

/**
 * Payment request sent to the wallet of the customer, who confirms it on their phone, without any Dohone page
 * (intent "request_to_pay", tutorial v1.1.12 III.4). It replaces payWithAPI() of the former API.
 */
class RequestToPay extends ApiPayIn
{
    /** Dohone keeps a synchronous request open for 5 minutes at most */
    const SYNCHRONOUS_TIMEOUT = 310;

    private $synchronous = false;
    private $otpCode;
    private $additionalInformation;
    private $dohoneReference;

    /**
     * Send the request.
     *
     * isSuccess() only means that the request was taken: isAccepted() says that the customer paid. While isPending(),
     * wait for the notification or ask DohonePayIn::paymentStatus(getReference()) every 15 seconds. getReference() is
     * null when the answer was lost (UNKNOWN): only the notification can then settle the payment.
     */
    public function send(): DohoneResponse
    {
        $data = $this->getData();
        $validator = Validator::make($data, $this->getRules());
        if ($validator->fails()) {
            return new DohoneResponse(false, 'Please set all required values listed in errors logs', $validator->errors());
        }

        return (new ApiExchange())->pay($data, $this->synchronous ? self::SYNCHRONOUS_TIMEOUT : null);
    }

    public function getData(): array
    {
        return self::withoutEmpty(array_merge($this->commonData('request_to_pay'), [
            'walletsource' => $this->phoneDigits(),
            'tomember' => Operator::forPayIn($this->method),
            'vouchercode' => $this->otpCode === null ? null : trim((string)$this->otpCode),
            'additionalinformation' => $this->additionalInformation,
            'acquirertrxref' => $this->dohoneReference,
            'asynchrone' => !$this->synchronous,
        ]));
    }

    private function getRules(): array
    {
        return array_merge($this->commonRules(), [
            'walletsource' => ['required', 'digits_between:8,20'],
            'tomember' => ['required', $this->operatorRule()],
            'vouchercode' => ['nullable', 'string', 'max:12'],
            'acquirertrxref' => ['nullable', 'string', 'max:20'],
        ]);
    }

    /**
     * Wait for the customer (5 minutes at most) instead of answering PENDING at once: for a queued job or a command,
     * never for a web request.
     */
    public function setSynchronous(bool $synchronous = true): self
    {
        $this->synchronous = $synchronous;
        return $this;
    }

    /**
     * Code given by the operator to the customer, when the operator asks for one (12 characters at most)
     */
    public function setOTPCode($otpCode): self
    {
        $this->otpCode = $otpCode;
        return $this;
    }

    /**
     * Additional information, for the operators that need one
     */
    public function setAdditionalInformation($additionalInformation): self
    {
        $this->additionalInformation = $additionalInformation;
        return $this;
    }

    /**
     * Pay an invoice already declared (getReference() of a webPayment()) instead of a new one
     */
    public function setDohoneReference(?string $dohoneReference): self
    {
        $this->dohoneReference = $dohoneReference;
        return $this;
    }
}
