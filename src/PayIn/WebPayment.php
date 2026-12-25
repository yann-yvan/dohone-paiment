<?php


namespace Dohone\PayIn;


use Dohone\DohoneResponse;
use Dohone\Gateway\ApiExchange;
use Dohone\Gateway\DohoneApiException;
use Dohone\Gateway\Operator;
use Dohone\Gateway\Reference;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Validator;

/**
 * Web payment through the Dohone API Exchange (tutorial v1.1.12): the invoice is declared with "bill_new", then the
 * customer is redirected to {apiUrl}/pay/{acquirertrxref}[/{operator}] where they pay. It replaces the form of
 * payWithUI(), no HTML page has to be rendered or stored.
 */
class WebPayment
{
    private $amount;
    private $currency;
    private $commandID;
    private $description;
    private $notifyPage;
    private $endPage;
    private $cancelPage;
    private $projectLogo;
    private $clientPhone;
    private $method;

    /**
     * Declare the invoice and get the payment link.
     *
     * On success: getPaymentUrl() is the page to redirect the customer to and getReference() the Dohone reference
     * (keep it, DohonePayIn::paymentStatus() needs it). The state is PENDING: nothing is paid yet.
     */
    public function create(): DohoneResponse
    {
        $data = $this->getData();
        $validator = Validator::make(array_merge($data, $this->linkData()), $this->getRules());
        if ($validator->fails()) {
            return new DohoneResponse(false, 'Please set all required values listed in errors logs', $validator->errors());
        }

        $api = new ApiExchange();
        try {
            $response = $api->send($data);
        } catch (ConnectionException | DohoneApiException $exception) {
            return new DohoneResponse(false, $exception->getMessage());
        }

        $body = ApiExchange::decode($response);
        $reference = isset($body['acquirertrxref']) && is_scalar($body['acquirertrxref']) ? trim((string)$body['acquirertrxref']) : '';
        $state = strtoupper(trim((string)($body['state'] ?? DohoneResponse::STATE_ACCEPTED)));
        if (!$response->successful() || !empty($body['error']) || $state !== DohoneResponse::STATE_ACCEPTED || $reference === '') {
            return new DohoneResponse(false, ApiExchange::errorMessage($response), null, false, null, DohoneResponse::STATE_REJECTED, $reference ?: null, null, $body);
        }

        // Dohone answers ACCEPTED for the invoice, which is not a payment
        return new DohoneResponse(true, 'Redirect to this url', null, false, $this->paymentUrl($reference), DohoneResponse::STATE_PENDING, $reference, null, $body);
    }

    /**
     * Payment page of an invoice already declared, with the operator, pages and phone set on this object
     */
    public function paymentUrl(string $reference): string
    {
        $link = $this->linkData();
        $url = (new ApiExchange())->baseUrl() . '/pay/' . rawurlencode($reference);
        if ($link['operator'] !== null) {
            $url .= '/' . rawurlencode($link['operator']);
        }

        unset($link['operator']);
        $query = http_build_query(array_filter($link), '', '&', PHP_QUERY_RFC3986);

        return $query === '' ? $url : $url . '?' . $query;
    }

    /**
     * The bill_new object sent to /payment/send
     */
    public function getData(): array
    {
        $data = [
            'intent' => 'bill_new',
            'createtime' => (int)round(microtime(true) * 1000),
            'amount' => is_numeric($this->amount) && (float)$this->amount == (int)$this->amount ? (int)$this->amount : $this->amount,
            'currency' => $this->currency ?: config('dohone.currency'),
            'description' => $this->description === null ? null : mb_substr(mb_convert_encoding((string)$this->description, 'UTF-8', 'UTF-8'), 0, 255),
            'issuertrxref' => $this->commandID === null ? null : Reference::encode($this->commandID),
            'notifyUrl' => $this->notifyPage ?: config('dohone.payInNotifyPage'),
            'logo' => $this->logo(),
        ];

        return array_filter($data, function ($value) {
            return $value !== null && $value !== '';
        });
    }

    private function linkData(): array
    {
        return [
            'operator' => Operator::forPayIn($this->method),
            'cancelPage' => $this->cancelPage ?: config('dohone.cancelPage'),
            'endPage' => $this->endPage ?: config('dohone.endPage'),
            'wallet' => preg_replace('/\D/', '', (string)$this->clientPhone),
        ];
    }

    /**
     * The logo is optional: a default one that is not a URL (config 'assets/images/logo.png') is left out
     */
    private function logo()
    {
        if (!empty($this->projectLogo)) {
            return $this->projectLogo;
        }

        $default = config('dohone.projectLogo');
        return filter_var($default, FILTER_VALIDATE_URL) ? $default : null;
    }

    private function getRules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string'],
            'issuertrxref' => ['required', 'string', 'max:' . Reference::MAX_LENGTH],
            'notifyUrl' => ['required', 'url', 'max:255'],
            'logo' => ['nullable', 'url', 'max:255'],
            // A name ("orange") or a Gimac / Canal 1 ID (100 and above): a former code without equivalent is refused
            'operator' => ['nullable', 'regex:/^([a-z]+|\d{3,})$/'],
            'cancelPage' => ['nullable', 'url'],
            'endPage' => ['nullable', 'url'],
        ];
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
     * Page the customer comes back to at the end of the payment: not a proof of payment
     */
    public function setEndPage($endPage): self
    {
        $this->endPage = $endPage;
        return $this;
    }

    public function setCancelPage($cancelPage): self
    {
        $this->cancelPage = $cancelPage;
        return $this;
    }

    public function setProjectLogo($projectLogo): self
    {
        $this->projectLogo = $projectLogo;
        return $this;
    }

    /**
     * Phone of the customer, pre-filled on the payment page
     */
    public function setClientPhone($clientPhone): self
    {
        $this->clientPhone = $clientPhone;
        return $this;
    }

    /**
     * Optional: the only operator to pay with (Dohone\Gateway\Operator, or a former DohonePayIn code).
     * Without it the customer chooses on the page.
     */
    public function setMethod($method): self
    {
        $this->method = $method;
        return $this;
    }
}
