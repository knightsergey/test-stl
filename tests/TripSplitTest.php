<?php

use PHPUnit\Framework\TestCase;

class TripSplitTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!file_exists(APP_SQLITE)) {
            self::fail('Тестовая БД не создана. Запустите: php bin/reset-test-db.php');
        }
    }

    public function testSplitByVolumeLikeMsk1111(): void
    {
        $data = trip_split(2);

        $this->assertNotNull($data);
        $this->assertSame(2, $data['trip_id']);
        $this->assertSame('МСК-1111', $data['number']);
        $this->assertSame('48750.50', $data['cost']);
        $this->assertCount(2, $data['clients']);

        $c1 = $data['clients'][0];
        $c2 = $data['clients'][1];

        $this->assertSame(1, $c1['client_id']);
        $this->assertSame(2, $c1['cargo_count']);
        $this->assertSame(120.0, (float)$c1['weight_kg']);
        $this->assertSame(8.0, (float)$c1['volume_m3']);
        $this->assertEqualsWithDelta(0.8, $c1['share'], 1e-9);
        $this->assertSame('39000.40', $c1['amount']);

        $this->assertSame(2, $c2['client_id']);
        $this->assertSame(1, $c2['cargo_count']);
        $this->assertSame(2000.0, (float)$c2['weight_kg']);
        $this->assertSame(2.0, (float)$c2['volume_m3']);
        $this->assertEqualsWithDelta(0.2, $c2['share'], 1e-9);
        $this->assertSame('9750.10', $c2['amount']);
    }

    public function testAmountsSumEqualsCostWithRemainder(): void
    {
        $data = trip_split(3);

        $this->assertNotNull($data);
        $this->assertSame('100.00', $data['cost']);
        $this->assertCount(3, $data['clients']);

        $sum = 0.0;
        foreach ($data['clients'] as $client) {
            $sum += (float)$client['amount'];
        }
        $this->assertEqualsWithDelta(100.0, $sum, 1e-9);

        $amounts = array_column($data['clients'], 'amount');
        sort($amounts);
        // 100.00 / 3 → две по 33.33 и одна 33.34 (LRM)
        $this->assertSame(array('33.33', '33.33', '33.34'), $amounts);
    }

    public function testIdempotent(): void
    {
        $a = trip_split(2);
        $b = trip_split(2);
        $this->assertSame($a, $b);
    }

    public function testUnknownTripReturnsNull(): void
    {
        $this->assertNull(trip_split(999999));
    }
}
