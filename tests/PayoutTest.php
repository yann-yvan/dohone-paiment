<?php


namespace Dohone\Tests;


use Dohone\DohoneResponse;
use Dohone\Gateway\Reference;
use Dohone\PayOut\DohonePayOut;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PayoutTest extends TestCase
{
    private const TOKEN = ['access_token' => '42c93229-59b2-49fd-9366-69f5e7177712', 'token_type' => 'bearer', 'refresh_token' => 'r', 'expires_in' => 14400, 'scope' => 'read'];
    private const UUID = '0f8fad5b-d9cb-469f-a165-70867728950e';

    private function payout()
    {
        return DohonePayOut::mobile()
            ->setAmount(10000)
            ->setMethod(DohonePayOut::ORANGE)
            ->setReceiverAccount('237 699 442 200')
            ->setReceiverCity('Yaoundé')
            ->setReceiverCountry('Cameroun')
            ->setReceiverName('Dior Alain Junior')
            ->setTransactionID(self::UUID)
            ->setDescription('Retrait du portefeuille');
    }

    private function fake(array $answer, int $status = 200): void
    {
        Http::fake([
            'dohone.test/api-exchange/sandbox/oauth/token' => Http::response(self::TOKEN),
            'dohone.test/api-exchange/sandbox/payment/send' => Http::response($answer, $status),
        ]);
    }

    public function test_an_accepted_payout_sends_a_cash_in_and_keeps_the_reference_at_the_end_of_the_message()
    {
        $this->fake(['state' => 'ACCEPTED', 'acquirertrxref' => '96541323214832230', 'tomembertrxref' => 'OM123', 'issuertrxref' => Reference::encode(self::UUID)]);

        $response = $this->payout()->post();

        $this->assertTrue($response->isSuccess());
        $this->assertTrue($response->isAccepted());
        $this->assertFalse($response->isPending());
        $this->assertSame('96541323214832230', $response->getReference());
        $this->assertSame('OM123', $response->getOperatorReference());
        // nycorp/finance reads the reference as the last segment after "/"
        $this->assertSame('96541323214832230', trim(last(explode('/', $response->getMessage()))));

        Http::assertSent(function (Request $request) {
            if (!Str::endsWith($request->url(), '/payment/send')) {
                return false;
            }
            $data = $request->data();
            return $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer 42c93229-59b2-49fd-9366-69f5e7177712')
                && $data['intent'] === 'cash_in'
                && $data['amount'] === 10000
                && $data['currency'] === 'XAF'
                && $data['walletdestination'] === '237699442200'
                && $data['tomember'] === 'orange'
                && $data['issuertrxref'] === Reference::encode(self::UUID)
                && $data['notifyUrl'] === 'https://shop.test/dohone/payout'
                && $data['receivercustomerdata'] === ['firstname' => 'Dior', 'secondname' => 'Alain Junior']
                && $data['description'] === 'Retrait du portefeuille'
                && is_int($data['createtime'])
                && !array_key_exists('hash', $data)
                && !array_key_exists('ville', $data);
        });
        Http::assertSent(function (Request $request) {
            return Str::endsWith($request->url(), '/oauth/token')
                && $request['grant_type'] === 'password'
                && $request['client_id'] === 'restapp'
                && $request['username'] === 'test-login'
                && $request['password'] === 'test-password';
        });
    }

    public function test_a_pending_payout_is_a_success_to_settle_by_the_notification()
    {
        $this->fake(['state' => 'PENDING', 'acquirertrxref' => '123']);

        $response = $this->payout()->post();

        $this->assertTrue($response->isSuccess());
        $this->assertTrue($response->isPending());
        $this->assertFalse($response->isAccepted());
        $this->assertSame(DohoneResponse::STATE_PENDING, $response->getState());
        $this->assertSame('PENDING / 123', $response->getMessage());
    }

    public function test_a_rejected_payout_fails_with_the_dohone_error()
    {
        $this->fake(['error' => 'insufficient_balance', 'error_description' => 'Solde insuffisant', 'state' => 'REJECTED'], 400);

        $response = $this->payout()->post();

        $this->assertFalse($response->isSuccess());
        $this->assertSame('Solde insuffisant', $response->getMessage());
        $this->assertSame(DohoneResponse::STATE_REJECTED, $response->getState());
    }

    public function test_an_unallowed_service_fails()
    {
        $this->fake(['error' => 'forbidden'], 403);

        $response = $this->payout()->post();

        $this->assertFalse($response->isSuccess());
        $this->assertSame('forbidden', $response->getMessage());
    }

    public function test_a_200_with_an_error_and_no_state_fails()
    {
        $this->fake(['error' => 'unknown operator']);

        $this->assertFalse($this->payout()->post()->isSuccess());
    }

    public function test_the_token_is_cached_between_payouts()
    {
        $this->fake(['state' => 'ACCEPTED', 'acquirertrxref' => '1']);

        $this->payout()->post();
        $this->payout()->post();

        Http::assertSentCount(3);
    }

    public function test_a_401_renews_the_token_once()
    {
        Http::fake([
            'dohone.test/api-exchange/sandbox/oauth/token' => Http::sequence()->push(self::TOKEN)->push(array_merge(self::TOKEN, ['access_token' => 'second'])),
            'dohone.test/api-exchange/sandbox/payment/send' => Http::sequence()->push(['error' => 'invalid_token'], 401)->push(['state' => 'ACCEPTED', 'acquirertrxref' => '9']),
        ]);

        $response = $this->payout()->post();

        $this->assertTrue($response->isSuccess());
        Http::assertSent(function (Request $request) {
            return Str::endsWith($request->url(), '/payment/send') && $request->hasHeader('Authorization', 'Bearer second');
        });
    }

    public function test_bad_credentials_fail_without_sending_the_payout()
    {
        Http::fake([
            'dohone.test/api-exchange/sandbox/oauth/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Bad credentials'], 400),
            '*' => Http::response(['state' => 'ACCEPTED'], 200),
        ]);

        $response = $this->payout()->post();

        $this->assertFalse($response->isSuccess());
        $this->assertSame('Dohone authentication failed: Bad credentials', $response->getMessage());
        Http::assertSentCount(1);
    }

    public function test_missing_credentials_fail_without_any_call()
    {
        Http::fake();
        config()->set('dohone.apiPassword', null);

        $response = $this->payout()->post();

        $this->assertFalse($response->isSuccess());
        Http::assertNothingSent();
    }

    public function test_a_timeout_is_an_unknown_state_left_to_the_notification()
    {
        Http::fake([
            'dohone.test/api-exchange/sandbox/oauth/token' => Http::response(self::TOKEN),
            'dohone.test/api-exchange/sandbox/payment/send' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out after 100001 milliseconds');
            },
        ]);

        $response = $this->payout()->post();

        $this->assertTrue($response->isSuccess());
        $this->assertTrue($response->isPending());
        $this->assertSame(DohoneResponse::STATE_UNKNOWN, $response->getState());
        $this->assertNull($response->getReference());
    }

    public function test_a_timeout_of_the_authentication_is_a_failure_because_no_payout_was_sent()
    {
        Http::fake([
            'dohone.test/api-exchange/sandbox/oauth/token' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out after 100001 milliseconds');
            },
        ]);

        $response = $this->payout()->post();

        $this->assertFalse($response->isSuccess());
        $this->assertFalse($response->isPending());
    }

    public function test_a_server_error_or_an_unreadable_answer_is_never_a_failure_because_the_money_may_have_left()
    {
        foreach ([[['error' => 'gateway'], 502], ['<html>', 200], [['state' => 'WHATEVER'], 200]] as [$body, $status]) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            Http::fake([
                'dohone.test/api-exchange/sandbox/oauth/token' => Http::response(self::TOKEN),
                'dohone.test/api-exchange/sandbox/payment/send' => Http::response($body, $status),
            ]);

            $response = $this->payout()->post();

            $this->assertTrue($response->isPending());
            $this->assertFalse($response->isAccepted());
            $this->assertSame(DohoneResponse::STATE_UNKNOWN, $response->getState());
        }
    }

    public function test_a_connection_cut_after_the_request_is_unknown()
    {
        Http::fake([
            'dohone.test/api-exchange/sandbox/oauth/token' => Http::response(self::TOKEN),
            'dohone.test/api-exchange/sandbox/payment/send' => function () {
                throw new ConnectionException('cURL error 52: Empty reply from server');
            },
        ]);

        $this->assertSame(DohoneResponse::STATE_UNKNOWN, $this->payout()->post()->getState());
    }

    public function test_a_connection_failure_is_a_failure()
    {
        Http::fake([
            'dohone.test/api-exchange/sandbox/oauth/token' => Http::response(self::TOKEN),
            'dohone.test/api-exchange/sandbox/payment/send' => function () {
                throw new ConnectionException('cURL error 6: Could not resolve host');
            },
        ]);

        $this->assertFalse($this->payout()->post()->isSuccess());
    }

    public function test_validation_errors_are_returned_without_any_call()
    {
        Http::fake();

        $response = DohonePayOut::mobile()->setAmount(10.5)->post();

        $this->assertFalse($response->isSuccess());
        $this->assertNotNull($response->getErrors());
        Http::assertNothingSent();
    }

    public function test_a_non_uuid_reference_longer_than_30_characters_is_refused()
    {
        Http::fake();

        $response = $this->payout()->setTransactionID(str_repeat('A', 31))->post();

        $this->assertFalse($response->isSuccess());
        Http::assertNothingSent();
    }
}
