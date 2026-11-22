<?php


namespace Dohone\Tests;


use Dohone\Gateway\Operator;
use Dohone\Gateway\Reference;
use PHPUnit\Framework\TestCase as BaseTestCase;

class ReferenceTest extends BaseTestCase
{
    public function test_a_uuid_is_encoded_on_28_alphanumeric_characters_and_decoded_back()
    {
        $uuid = '0f8fad5b-d9cb-469f-a165-70867728950e';
        $encoded = Reference::encode($uuid);

        $this->assertSame(28, strlen($encoded));
        $this->assertMatchesRegularExpression('/^DU[A-Z2-7]{26}$/', $encoded);
        $this->assertSame($uuid, Reference::decode($encoded));
        $this->assertSame($uuid, Reference::decode(strtolower($encoded)));
        $this->assertSame($uuid, Reference::decode(Reference::encode(strtoupper($uuid))));
    }

    public function test_many_uuids_round_trip()
    {
        for ($i = 0; $i < 200; $i++) {
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
            $this->assertSame($uuid, Reference::decode(Reference::encode($uuid)));
        }
    }

    public function test_short_references_are_kept()
    {
        $this->assertSame('SA785D0012', Reference::encode('SA785D0012'));
        $this->assertSame('SA785D0012', Reference::decode('SA785D0012'));
        $this->assertSame('42', Reference::encode(42));
        $this->assertNull(Reference::decode(null));
    }

    public function test_former_payout_modes_are_translated()
    {
        $this->assertSame(Operator::MTN, Operator::forPayout(5));
        $this->assertSame(Operator::ORANGE, Operator::forPayout('6'));
        $this->assertSame(Operator::EXPRESS_UNION, Operator::forPayout(3));
        $this->assertSame(Operator::DOHONE, Operator::forPayout(1));
        $this->assertSame('orange', Operator::forPayout('Orange'));
        $this->assertSame('101', Operator::forPayout('101'));
        $this->assertSame('17', Operator::forPayout(17));
        $this->assertNull(Operator::forPayout(null));
    }
}
