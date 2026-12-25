<?php


namespace Dohone\PayIn;


use Dohone\DohoneResponse;
use Dohone\Gateway\ApiExchange;
use Dohone\Gateway\DohoneApiException;
use Dohone\Gateway\Operator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Validator;

/**
 * Web payment through the Dohone API Exchange (tutorial v1.1.12): the invoice is declared with "bill_new", then the
 * customer is redirected to {apiUrl}/pay/{acquirertrxref}[/{operator}] where they pay. It replaces the form of
 * payWithUI(), no HTML page has to be rendered or stored.
 */
class WebPayment extends ApiPayIn
{
    private $endPage;
    private $cancelPage;
    private $projectLogo;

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

    public function getData(): array
    {
        return self::withoutEmpty(array_merge($this->commonData('bill_new'), ['logo' => $this->logo()]));
    }

    private function linkData(): array
    {
        return [
            'operator' => Operator::forPayIn($this->method),
            'cancelPage' => $this->cancelPage ?: config('dohone.cancelPage'),
            'endPage' => $this->endPage ?: config('dohone.endPage'),
            'wallet' => $this->phoneDigits(),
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
        return array_merge($this->commonRules(), [
            'logo' => ['nullable', 'url', 'max:255'],
            'operator' => ['nullable', $this->operatorRule()],
            'cancelPage' => ['nullable', 'url'],
            'endPage' => ['nullable', 'url'],
        ]);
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
}
