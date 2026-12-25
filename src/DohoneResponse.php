<?php


namespace Dohone;


class DohoneResponse
{
    const STATE_ACCEPTED = 'ACCEPTED';
    const STATE_PENDING  = 'PENDING';
    const STATE_REJECTED = 'REJECTED';
    /** The request may have reached Dohone but no answer came back (timeout): the notification will tell */
    const STATE_UNKNOWN = 'UNKNOWN';

    private $success;
    private $message;
    private $shouldVerify;
    private $payment_url;
    private $errors;
    private $state;
    private $reference;
    private $operatorReference;
    private $body;

    /**
     * DohoneResponse constructor.
     *
     * @param      $success
     * @param      $message
     * @param null $errors
     * @param bool $shouldVerify
     * @param      $payment_url
     * @param string|null $state ACCEPTED, PENDING, REJECTED or UNKNOWN (API Exchange only)
     * @param string|null $reference Dohone transaction reference (acquirertrxref)
     * @param string|null $operatorReference reference on the operator side (tomembertrxref)
     * @param array|null $body decoded answer of Dohone
     */
    public function __construct($success, $message, $errors = null, $shouldVerify = false, $payment_url = null, $state = null, $reference = null, $operatorReference = null, $body = null)
    {
        $this->success           = $success;
        $this->message           = $message;
        $this->shouldVerify      = $shouldVerify;
        $this->payment_url       = $payment_url;
        $this->errors            = $errors;
        $this->state             = $state;
        $this->reference         = $reference;
        $this->operatorReference = $operatorReference;
        $this->body              = $body;
    }

    /**
     * For a payout or a request to pay: true when Dohone accepted the request (ACCEPTED, PENDING or UNKNOWN), use isAccepted() / isPending()
     * to know whether the money already moved.
     *
     * @return mixed
     */
    public function isSuccess()
    {
        return $this->success;
    }

    /**
     * @return mixed
     */
    public function getMessage()
    {
        return $this->message;
    }

    /**
     * @return false|mixed
     */
    public function shouldVerifySMS()
    {
        return $this->shouldVerify;
    }

    /**
     * @return mixed|null
     */
    public function getPaymentUrl()
    {
        return $this->payment_url;
    }

    /**
     * @return null
     */
    public function getErrors()
    {
        return $this->errors;
    }

    /**
     * ACCEPTED, PENDING, REJECTED or UNKNOWN; null for the former API
     */
    public function getState(): ?string
    {
        return $this->state;
    }

    /**
     * The money reached the receiver (payout), or the customer paid (request to pay, DohonePayIn::paymentStatus())
     */
    public function isAccepted(): bool
    {
        return $this->state === self::STATE_ACCEPTED;
    }

    /**
     * Still in progress (or no answer): the final status comes with the notification
     */
    public function isPending(): bool
    {
        return in_array($this->state, [self::STATE_PENDING, self::STATE_UNKNOWN], true);
    }

    /**
     * Dohone transaction reference (acquirertrxref)
     */
    public function getReference(): ?string
    {
        return $this->reference;
    }

    /**
     * Reference on the operator side (tomembertrxref)
     */
    public function getOperatorReference(): ?string
    {
        return $this->operatorReference;
    }

    /**
     * The decoded answer of Dohone (API Exchange)
     */
    public function getBody(): ?array
    {
        return $this->body;
    }
}
