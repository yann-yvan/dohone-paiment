<?php


namespace Dohone\Tests;


use Dohone\DohoneResponse;
use Dohone\Gateway\Notification;
use Dohone\Gateway\Operator;
use Dohone\Gateway\Reference;
use Dohone\PayIn\DohonePayIn;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WebPaymentTest extends TestCase
{
    private const BASE = 'https://dohone.test/api-exchange/sandbox';
    private const UUID = '0f8fad5b-d9cb-469f-a165-70867728950e';

    private function fake($answer, int $status = 200): void
    {
        Http::fake([
            'dohone.test/api-exchange/sandbox/oauth/token' => Http::response(['access_token' => 'token', 'expires_in' => 14400]),
            'dohone.test/api-exchange/sandbox/payment/send' => is_callable($answer) ? $answer : Http::response($answer, $status),
        ]);
    }

    private function payment()
    {
        return DohonePayIn::webPayment()
            ->setAmount('10000')
            ->setCommandID(self::UUID)
            ->setDescription('Facture d’achat')
            ->setNotifyPage('https://shop.test/notify')
            ->setEndPage('https://shop.test/end?a=1&b=2')
            ->setCancelPage('https://shop.test/cancel');
    }

    private function sent(): array
    {
        return Http::recorded(function (Request $request) {
            return Str::endsWith($request->url(), '/payment/send');
        })->first()[0]->data();
    }

    public function test_it_declares_the_invoice_and_returns_the_payment_link()
    {
        $this->fake(['state' => 'ACCEPTED', 'acquirertrxref' => '96541323214832230', 'intent' => 'bill_new']);

        $response = $this->payment()->create();

        $this->assertTrue($response->isSuccess());
        $this->assertSame('96541323214832230', $response->getReference());
        $this->assertSame(
            self::BASE . '/pay/96541323214832230?cancelPage=https%3A%2F%2Fshop.test%2Fcancel&endPage=https%3A%2F%2Fshop.test%2Fend%3Fa%3D1%26b%3D2',
            $response->getPaymentUrl()
        );

        $data = $this->sent();
        $this->assertIsInt($data['createtime']);
        unset($data['createtime']);
        // The default logo of the config is not a URL: it is not sent
        $this->assertSame([
            'intent' => 'bill_new',
            'amount' => 10000,
            'currency' => 'XAF',
            'description' => 'Facture d’achat',
            'issuertrxref' => Reference::encode(self::UUID),
            'notifyUrl' => 'https://shop.test/notify',
        ], $data);
    }

    public function test_a_declared_invoice_is_not_a_paid_one()
    {
        $this->fake(['state' => 'ACCEPTED', 'acquirertrxref' => '1']);

        $response = $this->payment()->create();

        $this->assertFalse($response->isAccepted());
        $this->assertTrue($response->isPending());
    }

    public function test_the_operator_and_the_phone_are_part_of_the_link()
    {
        $link = $this->payment()->setMethod(DohonePayIn::ORANGE)->setClientPhone('+237 657 40 40 40')->paymentUrl('123');

        $this->assertStringStartsWith(self::BASE . '/pay/123/orange?', $link);
        $this->assertStringEndsWith('&wallet=237657404040', $link);
    }

    public function test_former_payin_methods_are_translated_with_their_own_codes()
    {
        $this->assertSame(Operator::MTN, Operator::forPayIn(1));
        $this->assertSame(Operator::ORANGE, Operator::forPayIn('2'));
        $this->assertSame(Operator::EXPRESS_UNION, Operator::forPayIn(3));
        $this->assertSame(Operator::DOHONE, Operator::forPayIn(10));
        $this->assertSame(Operator::VISA, Operator::forPayIn(16));
        $this->assertSame('622', Operator::forPayIn('622'));
        $this->assertNull(Operator::forPayIn(null));
    }

    public function test_an_invalid_payment_is_refused_without_any_call()
    {
        Http::fake();

        $this->assertNotNull($this->payment()->setAmount(10.5)->create()->getErrors());
        $this->assertNotNull($this->payment()->setCommandID(null)->create()->getErrors());
        $this->assertNotNull($this->payment()->setNotifyPage('nope')->create()->getErrors());
        $this->assertNotNull($this->payment()->setMethod(DohonePayIn::YUP)->create()->getErrors());
        Http::assertNothingSent();
    }

    public function test_a_refused_invoice_gives_no_link()
    {
        $this->fake(['error' => 'duplicate', 'error_description' => 'Référence déjà utilisée'], 400);

        $response = $this->payment()->create();

        $this->assertFalse($response->isSuccess());
        $this->assertNull($response->getPaymentUrl());
        $this->assertSame('Référence déjà utilisée', $response->getMessage());
    }

    public function test_an_answer_without_reference_gives_no_link()
    {
        $this->fake(['state' => 'ACCEPTED']);

        $response = $this->payment()->create();

        $this->assertFalse($response->isSuccess());
        $this->assertNull($response->getPaymentUrl());
    }

    public function test_a_timeout_of_the_invoice_is_a_failure()
    {
        $this->fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $this->assertFalse($this->payment()->create()->isSuccess());
    }

    public function test_status_of_a_payment()
    {
        foreach (['P' => DohoneResponse::STATE_ACCEPTED, 'U' => DohoneResponse::STATE_PENDING, 'F' => DohoneResponse::STATE_REJECTED, 'X' => DohoneResponse::STATE_UNKNOWN] as $status => $state) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            // The reference as a JSON number longer than an integer must keep all its digits
            $this->fake(function () use ($status) {
                return Http::response('{"billList":[{"billRef":98754523214559878512,"dueAmount":10000,"status":"' . $status . '"}]}');
            });

            $response = DohonePayIn::paymentStatus('98754523214559878512');

            $this->assertSame($state, $response->getState());
            $this->assertSame($status === 'P', $response->isSuccess());
            $this->assertSame(10000, $response->getBody()['bill']['dueAmount']);
        }

        $data = $this->sent();
        $this->assertSame('bill_inquiry', $data['intent']);
        $this->assertSame('merchantmanager', $data['tomember']);
        $this->assertSame(['billRef' => '98754523214559878512'], $data['billInquiryData']);
        $this->assertSame(20, strlen($data['issuertrxref']));
        $this->assertSame(12, strlen($data['vouchercode']));
    }

    public function test_another_paid_bill_never_makes_the_payment_look_paid()
    {
        $this->fake(['billList' => [['billRef' => 'OTHER', 'status' => 'P']]]);

        $response = DohonePayIn::paymentStatus('123');

        $this->assertFalse($response->isSuccess());
        $this->assertSame(DohoneResponse::STATE_UNKNOWN, $response->getState());
    }

    public function test_a_failed_status_request_leaves_the_payment_pending()
    {
        $this->fake(['error' => 'biller not found'], 400);

        $response = DohonePayIn::paymentStatus('123');

        $this->assertFalse($response->isSuccess());
        $this->assertTrue($response->isPending());
        $this->assertSame('biller not found', $response->getMessage());
    }

    public function test_the_notification_gives_the_uuid_back()
    {
        $sent = Reference::encode(self::UUID);
        $data = ['idReqDoh' => '987', 'rI' => $sent, 'rMt' => '10000', 'hash' => md5('987' . $sent . '10000' . '20E16B94120019CA879')];

        $this->assertTrue(Notification::verifyPayIn($data));
        $this->assertSame(self::UUID, Notification::payInTransactionId($data));
        $this->assertSame('1001', Notification::payInTransactionId(['rI' => '1001']));
    }
}
