<?php


namespace Dohone\Gateway;


use Dohone\DohoneResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Client of the Dohone "API Exchange" (tutorial v1.1.12): OAuth2 password grant, then JSON requests with a Bearer token.
 *
 * Sandbox : https://www.my-dohone.com/dohone-sandbox/api-exchange/sandbox
 * Live    : https://www.my-dohone.com/dohone/api-exchange/live
 */
class ApiExchange
{
    const TOKEN_CACHE_PREFIX = 'dohone.api-exchange.token.';

    public function baseUrl(): string
    {
        return rtrim((string)config('dohone.apiUrl', 'https://www.my-dohone.com/dohone/api-exchange/live'), '/');
    }

    public function hasCredentials(): bool
    {
        return !empty(config('dohone.apiUsername')) && !empty(config('dohone.apiPassword'));
    }

    /**
     * Access token, cached for its validity (expires_in) minus a margin.
     *
     * @throws DohoneApiException
     */
    public function token(bool $fresh = false): string
    {
        $key = $this->tokenCacheKey();
        if (!$fresh) {
            $cached = Cache::get($key);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        if (!$this->hasCredentials()) {
            throw new DohoneApiException('Dohone API Exchange credentials are missing: set DOHONE_API_USERNAME and DOHONE_API_PASSWORD');
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout($this->timeout())
                ->post($this->baseUrl() . '/oauth/token', [
                    'grant_type' => 'password',
                    'client_id' => config('dohone.apiClientId', 'restapp'),
                    'client_secret' => config('dohone.apiClientSecret', 'restapp'),
                    'scope' => 'read',
                    'username' => config('dohone.apiUsername'),
                    'password' => config('dohone.apiPassword'),
                ]);
        } catch (ConnectionException $exception) {
            // Nothing was sent to /payment/send yet: a plain failure, never an unknown payment state
            throw new DohoneApiException('Dohone authentication unreachable: ' . $exception->getMessage(), 0, $exception);
        }

        $token = $response->json('access_token');
        if (!$response->successful() || !is_string($token) || $token === '') {
            $error = $response->json('error_description') ?? $response->json('error') ?? ('HTTP ' . $response->status());
            throw new DohoneApiException('Dohone authentication failed: ' . $error);
        }

        $ttl = max(60, (int)$response->json('expires_in', 3600) - 300);
        Cache::put($key, $token, $ttl);

        return $token;
    }

    public function forgetToken(): void
    {
        Cache::forget($this->tokenCacheKey());
    }

    /**
     * POST a payment object to /payment/send. A 401 (token revoked or expired early) is retried once with a new token.
     *
     * @throws DohoneApiException
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public function send(array $payment, ?int $timeout = null): Response
    {
        $response = $this->postPayment($payment, $this->token(), $timeout);
        if ($response->status() === 401) {
            $this->forgetToken();
            $response = $this->postPayment($payment, $this->token(true), $timeout);
        }

        return $response;
    }

    /**
     * Send a payment object that moves money (cash_in, request_to_pay) and read its state.
     *
     * isSuccess() is true for ACCEPTED, PENDING and UNKNOWN. UNKNOWN: the request may have reached Dohone but its
     * outcome was not read (timeout, connection cut, server error, unreadable answer). It is never a failure, the
     * money may have moved. getMessage() ends with " / {acquirertrxref}" when Dohone gave a reference.
     */
    public function pay(array $payment, ?int $timeout = null): DohoneResponse
    {
        try {
            $response = $this->send($payment, $timeout);
        } catch (DohoneApiException $exception) {
            return new DohoneResponse(false, $exception->getMessage());
        } catch (ConnectionException $exception) {
            // cURL 5, 6, 7, 35, 60: no connection was established, nothing was sent
            return preg_match('/cURL error (5|6|7|35|60)\b/', $exception->getMessage())
                ? new DohoneResponse(false, $exception->getMessage())
                : self::unknown($exception->getMessage());
        }

        $json = self::decode($response);
        $state = strtoupper(self::text($json, 'state') ?? '');
        $reference = self::text($json, 'acquirertrxref');
        $operatorReference = self::text($json, 'tomembertrxref');

        if ($response->serverError()) {
            return self::unknown(self::errorMessage($response), $reference, $operatorReference, $json);
        }

        if (!$response->successful() || !empty($json['error']) || $state === DohoneResponse::STATE_REJECTED) {
            return new DohoneResponse(false, self::errorMessage($response), null, false, null, DohoneResponse::STATE_REJECTED, $reference, $operatorReference, $json);
        }

        if ($state === '' && $reference !== null) {
            // No state but a reference and no error: not settled yet
            $state = DohoneResponse::STATE_PENDING;
        }

        if (!in_array($state, [DohoneResponse::STATE_ACCEPTED, DohoneResponse::STATE_PENDING], true)) {
            return self::unknown(self::errorMessage($response), $reference, $operatorReference, $json);
        }

        $message = $state;
        if (self::text($json, 'message') !== null) {
            $message .= ' : ' . self::text($json, 'message');
        }
        if ($reference !== null) {
            $message .= ' / ' . $reference;
        }

        return new DohoneResponse(true, $message, null, false, null, $state, $reference, $operatorReference, $json);
    }

    private static function unknown(string $message, ?string $reference = null, ?string $operatorReference = null, ?array $body = null): DohoneResponse
    {
        $message = DohoneResponse::STATE_UNKNOWN . ' : ' . $message . ($reference === null ? '' : ' / ' . $reference);

        return new DohoneResponse(true, $message, null, false, null, DohoneResponse::STATE_UNKNOWN, $reference, $operatorReference, $body);
    }

    private static function text(array $json, string $key): ?string
    {
        $value = isset($json[$key]) && is_scalar($json[$key]) ? trim((string)$json[$key]) : '';
        return $value === '' ? null : $value;
    }

    /**
     * GET /balance : {"responseCode":200,"data":[{"code":"PRINCIPAL","value":15950},{"code":"RESERVE","value":0}]}
     *
     * @throws DohoneApiException
     */
    public function balance(): Response
    {
        $response = $this->client($this->token())->get($this->baseUrl() . '/balance');
        if ($response->status() === 401) {
            $this->forgetToken();
            $response = $this->client($this->token(true))->get($this->baseUrl() . '/balance');
        }

        return $response;
    }

    /**
     * The JSON object answered by Dohone, [] when it is not one. Long references keep all their digits.
     */
    public static function decode(Response $response): array
    {
        $json = json_decode($response->body(), true, 512, JSON_BIGINT_AS_STRING);
        return is_array($json) ? $json : [];
    }

    public static function errorMessage(Response $response): string
    {
        $body = self::decode($response);
        foreach (['error_description', 'error', 'message'] as $key) {
            if (!empty($body[$key]) && is_scalar($body[$key])) {
                return (string)$body[$key];
            }
        }

        return 'Unexpected answer of Dohone (HTTP ' . $response->status() . ')';
    }

    private function postPayment(array $payment, string $token, ?int $timeout): Response
    {
        return $this->client($token)->timeout($timeout ?? $this->timeout())->post($this->baseUrl() . '/payment/send', $payment);
    }

    private function client(string $token)
    {
        return Http::withToken($token)->acceptJson()->asJson()->timeout($this->timeout());
    }

    private function timeout(): int
    {
        return (int)config('dohone.apiTimeout', 100);
    }

    private function tokenCacheKey(): string
    {
        return self::TOKEN_CACHE_PREFIX . md5($this->baseUrl() . '|' . config('dohone.apiUsername'));
    }
}
