<?php


namespace Dohone\Tests;


use Dohone\Gateway\Notification;
use Dohone\Gateway\Reference;

class NotificationTest extends TestCase
{
    public function test_payout_hash_of_the_tutorial_example()
    {
        // Tutorial v1.1.12 p.40: MD5(6154698745212458 + 1001 + 3000 + 20E16B94120019CA879)
        $data = ['refTrans' => '6154698745212458', 'transID' => '1001', 'amount' => '3000', 'status' => 'SUCCESS', 'Hash' => 'b891d6a8aed2038c06a0aefc9e6381a7'];

        $this->assertTrue(Notification::verifyPayOut($data));
        $this->assertSame('SUCCESS', Notification::payOutStatus($data));
        $this->assertSame('1001', Notification::payOutTransactionId($data));
    }

    public function test_payout_hash_accepts_the_lowercase_key_and_uppercase_hash()
    {
        $data = ['refTrans' => '6154698745212458', 'transID' => '1001', 'amount' => '3000', 'hash' => 'B891D6A8AED2038C06A0AEFC9E6381A7'];

        $this->assertTrue(Notification::verifyPayOut($data));
    }

    public function test_payout_hash_rejects_a_tampered_amount_a_missing_hash_or_another_code()
    {
        $this->assertFalse(Notification::verifyPayOut(['refTrans' => '6154698745212458', 'transID' => '1001', 'amount' => '300000', 'Hash' => 'b891d6a8aed2038c06a0aefc9e6381a7']));
        $this->assertFalse(Notification::verifyPayOut(['refTrans' => '6154698745212458', 'transID' => '1001', 'amount' => '3000']));
        $this->assertFalse(Notification::verifyPayOut(['refTrans' => '6154698745212458', 'transID' => '1001', 'amount' => '3000', 'Hash' => 'b891d6a8aed2038c06a0aefc9e6381a7'], 'OTHERCODE'));
    }

    public function test_payout_transaction_id_is_decoded_and_hashed_as_sent()
    {
        $uuid = '0f8fad5b-d9cb-469f-a165-70867728950e';
        $sent = Reference::encode($uuid);
        $data = ['refTrans' => '987', 'transID' => $sent, 'amount' => '5000', 'Hash' => md5('987' . $sent . '5000' . '20E16B94120019CA879')];

        $this->assertTrue(Notification::verifyPayOut($data));
        $this->assertSame($uuid, Notification::payOutTransactionId($data));
    }

    public function test_the_hash_code_is_the_payout_hash_code_already_configured()
    {
        config()->set('dohone.payOutHashCode', 'ACCOUNTCODE');
        $data = ['refTrans' => '1', 'transID' => '2', 'amount' => '3', 'Hash' => md5('123ACCOUNTCODE')];

        $this->assertSame('ACCOUNTCODE', Notification::hashCode());
        $this->assertTrue(Notification::verifyPayOut($data));
        $this->assertTrue(Notification::verifyPayIn(['idReqDoh' => '1', 'rI' => '2', 'rMt' => '3', 'hash' => md5('123ACCOUNTCODE')]));
    }

    public function test_payin_hash_of_the_tutorial_example()
    {
        $data = ['idReqDoh' => '6154698745212458', 'rI' => '1001', 'rMt' => '3000', 'hash' => 'b891d6a8aed2038c06a0aefc9e6381a7'];

        $this->assertTrue(Notification::verifyPayIn($data));
        $this->assertFalse(Notification::verifyPayIn(array_merge($data, ['rMt' => '1'])));
    }
}
