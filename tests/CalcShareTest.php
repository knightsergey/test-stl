<?php

use PHPUnit\Framework\TestCase;

class CalcShareTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!file_exists(APP_SQLITE)) {
            self::fail('Тестовая БД не создана. Запустите: php bin/reset-test-db.php');
        }
    }

    public function testCalcShareByWeight(): void
    {
        $shares = calc_share(1);

        $this->assertArrayHasKey(1, $shares);
        $this->assertArrayHasKey(2, $shares);

        $this->assertSame(300.0, (float)$shares[1]['weight_kg']);
        $this->assertSame(700.0, (float)$shares[2]['weight_kg']);

        $this->assertEqualsWithDelta(0.3, $shares[1]['share'], 1e-9);
        $this->assertEqualsWithDelta(0.7, $shares[2]['share'], 1e-9);

        $this->assertSame(3000.0, $shares[1]['amount']);
        $this->assertSame(7000.0, $shares[2]['amount']);
    }
}
