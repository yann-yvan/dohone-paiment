<?php


namespace Dohone\Tests;


use Dohone\DohoneResponse;
use Dohone\Gateway\Reference;
use Dohone\PayIn\DohonePayIn;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RequestToPayTest extends TestCase
{
    private const UUID = '0f8fad5b-d9cb-469f-a165-70867728950e';

    /** Options (timeout) of the last /payment/send */
    private $options = [];

    private function fake($answer, int $status = 200): void
    {
        Http::fake(function (Request $request, array $options) use ($answer, $status) {
            if (Str::endsWith($request->url(), '/oauth/token')) {
                return Http::response(['access_token' => 'token', 'expires_in' => 14400]);
            }
            $this->options = $options;
            return is_callable($answer) ? $answer() : Http::response($answer, $status);
        });
    }

    private function payment()
    {
        return DohonePayIn::requestToPay()
            ->setAmount(10000)
            ->setCommandID(self::UUID)
            ->setClientPhone('+237 699 44 22 00')
            ->setMethod(DohonePayIn::ORANGE)
            ->setNotifyPage('https://shop.test/notify');
    }

    private function sent(): array
    {
        $data = Http::recorded(function (Request $request) {
            return Str::endsWith($request->url(), '/payment/send');
        })->last()[0]->data();
        unset($data['createtime']);
        return $data;
    }

    public function test_it_is_asynchronous_by_default_and_waits_for_the_customer()
    {
        $this->fake(['state' => 'PENDING', 'acquirertrxref' => '987']);

        $response = $this->payment()->send();

        $this->assertTrue($response->isSuccess());
        $this->assertTrue($response->isPending());
        $this->assertFalse($response->isAccepted());
        $this->assertSame('987', $response->getReference());
        $this->assertSame(100, $this->options['timeout']);
        $this->assertSame([
            'intent' => 'request_to_pay',
            'amount' => 10000,
            'currency' => 'XAF',
            'issuertrxref' => Reference::encode(self::UUID),
            'notifyUrl' => 'https://shop.test/notify',
            'walletsource' => '237699442200',
            'tomember' => 'orange',
            'asynchrone' => true,
        ], $this->sent());
    }

    public function test_a_synchronous_request_waits_more_than_the_5_minutes_of_dohone()
    {
        $this->fake(['state' => 'ACCEPTED', 'acquirertrxref' => '987', 'tomembertrxref' => 'OM1']);

        $response = $this->payment()->setSynchronous()->send();

        $this->assertTrue($response->isAccepted());
        $this->assertSame('OM1', $response->getOperatorReference());
        $this->assertGreaterThan(300, $this->options['timeout']);
        $this->assertFalse($this->sent()['asynchrone']);
    }

    public function test_the_optional_values_are_sent()
    {
        $this->fake(['state' => 'PENDING', 'acquirertrxref' => '987']);

        $this->payment()->setOTPCode(12345)->setAdditionalInformation('info')->setDohoneReference('555')->setDescription('Commande')->send();

        $data = $this->sent();
        $this->assertSame('12345', $data['vouchercode']);
        $this->assertSame('info', $data['additionalinformation']);
        $this->assertSame('555', $data['acquirertrxref']);
        $this->assertSame('Commande', $data['description']);
    }

    public function test_a_refused_request_fails()
    {
        foreach ([[['state' => 'REJECTED', 'error_description' => 'Solde insuffisant'], 200], [['error' => 'x', 'error_description' => 'Solde insuffisant'], 400]] as [$body, $status]) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            $this->fake($body, $status);

            $response = $this->payment()->send();

            $this->assertFalse($response->isSuccess());
            $this->assertFalse($response->isPending());
            $this->assertSame('Solde insuffisant', $response->getMessage());
        }
    }

    public function test_a_lost_answer_leaves_the_payment_pending_without_a_reference()
    {
        $this->fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $response = $this->payment()->send();

        $this->assertTrue($response->isPending());
        $this->assertSame(DohoneResponse::STATE_UNKNOWN, $response->getState());
        $this->assertNull($response->getReference());
    }

    public function test_an_invalid_request_is_refused_without_any_call()
    {
        Http::fake();

        $this->assertNotNull($this->payment()->setClientPhone(null)->send()->getErrors());
        $this->assertNotNull($this->payment()->setMethod(null)->send()->getErrors());
        $this->assertNotNull($this->payment()->setMethod(DohonePayIn::YUP)->send()->getErrors());
        $this->assertNotNull($this->payment()->setAmount(0)->send()->getErrors());
        $this->assertNotNull($this->payment()->setOTPCode('1234567890123')->send()->getErrors());
        Http::assertNothingSent();
    }
}
