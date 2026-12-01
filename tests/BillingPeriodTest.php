<?php

use PHPUnit\Framework\TestCase;

class BillingPeriodTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!file_exists(APP_SQLITE)) {
            self::fail('Тестовая БД не создана. Запустите: php bin/reset-test-db.php');
        }
    }

    protected function setUp(): void
    {
        $db = db();
        $db->exec('DELETE FROM invoice_lines');
        $db->exec('DELETE FROM invoices');
        $db->exec("INSERT INTO invoices (id, client_id, period, status, total, created_at, sent_at, exported_at)
            VALUES (1, 1, '2026-09', 'sent', 1000.0, '2026-10-01 09:00', '2026-10-02 10:00', NULL)");
        $db->exec("INSERT INTO invoices (id, client_id, period, status, total, created_at, sent_at, exported_at)
            VALUES (2, 1, '2026-10', 'draft', 3000.0, '2026-11-01 09:00', NULL, NULL)");
        $db->exec('INSERT INTO invoice_lines (id, invoice_id, trip_id, amount) VALUES (1, 2, 1, 3000.0)');
        $db->exec("INSERT INTO invoices (id, client_id, period, status, total, created_at, sent_at, exported_at)
            VALUES (3, 2, '2026-10', 'draft', 7000.0, '2026-11-01 09:00', NULL, NULL)");
        $db->exec('INSERT INTO invoice_lines (id, invoice_id, trip_id, amount) VALUES (2, 3, 1, 7000.0)');
        $db->exec("INSERT INTO invoices (id, client_id, period, status, total, created_at, sent_at, exported_at)
            VALUES (4, 4, '2026-10', 'sent', 5000.0, '2026-11-01 09:00', '2026-11-02 12:00', NULL)");
        $db->exec('INSERT INTO invoice_lines (id, invoice_id, trip_id, amount) VALUES (3, 4, 4, 5000.0)');
    }

    public function testPreviewOctoberHasDiffAndNoDbWrite(): void
    {
        $beforeSnap = $this->invoiceSnapshot();
        $preview = billing_preview('2026-10');

        $this->assertNotNull($preview);
        $this->assertSame('2026-10', $preview['period']);
        $this->assertCount(4, $preview['clients']);

        $byId = array();
        foreach ($preview['clients'] as $c) {
            $byId[$c['client_id']] = $c;
        }

        $this->assertSame('3000.00', $byId[1]['before']);
        $this->assertSame(2, $byId[1]['invoice_id']);
        $this->assertSame('draft', $byId[1]['status']);
        $this->assertNotSame('3000.00', $byId[1]['after']);
        $this->assertNotSame('0.00', $byId[1]['diff']);

        $this->assertSame('0.00', $byId[3]['before']);
        $this->assertNull($byId[3]['invoice_id']);
        $this->assertNull($byId[3]['status']);

        $this->assertSame($beforeSnap, $this->invoiceSnapshot());
    }

    public function testPreviewIncludesInvoiceFieldsAndOrderedByName(): void
    {
        $preview = billing_preview('2026-10');
        $names = array();
        foreach ($preview['clients'] as $c) {
            $names[] = $c['name'];
            $this->assertArrayHasKey('status', $c);
            $this->assertArrayHasKey('status_name', $c);
            $this->assertArrayHasKey('sent_at', $c);
            $this->assertArrayHasKey('exported_at', $c);
        }
        $sorted = $names;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $names);
    }

    public function testPreviewKeepsClientWithNullVolumeInvoice(): void
    {
        $preview = billing_preview('2026-10');
        $byId = array();
        foreach ($preview['clients'] as $c) {
            $byId[$c['client_id']] = $c;
        }

        $this->assertArrayHasKey(4, $byId);
        $this->assertSame(4, $byId[4]['invoice_id']);
        $this->assertSame('5000.00', $byId[4]['before']);
        $this->assertSame('5000.00', $byId[4]['after']);
        $this->assertSame('0.00', $byId[4]['diff']);
        $this->assertSame('sent', $byId[4]['status']);
        $this->assertNotSame('', $byId[4]['sent_at']);
    }

    public function testPreviewVolumeGapListsNullVolumeTrips(): void
    {
        $preview = billing_preview('2026-10');
        $this->assertArrayHasKey('volume_gap', $preview);
        $numbers = array_column($preview['volume_gap']['trips'], 'number');
        $this->assertContains('TST-NULL', $numbers);
    }

    public function testPreviewTotalsCoverFullClientList(): void
    {
        $preview = billing_preview('2026-10');
        $sumBefore = 0.0;
        $sumAfter = 0.0;
        foreach ($preview['clients'] as $c) {
            $sumBefore += (float)$c['before'];
            $sumAfter += (float)$c['after'];
        }
        $this->assertSame(billing_money_str($sumBefore), $preview['total_before']);
        $this->assertSame(billing_money_str($sumAfter), $preview['total_after']);
        $this->assertSame(
            billing_money_str($sumAfter - $sumBefore),
            $preview['total_diff']
        );
    }

    public function testPreviewAfterMatchesTripSplitSums(): void
    {
        $preview = billing_preview('2026-10');
        $proposed = billing_proposed_for_period('2026-10')['clients'];

        foreach ($preview['clients'] as $c) {
            $expect = isset($proposed[$c['client_id']])
                ? billing_money_str($proposed[$c['client_id']]['total'])
                : '0.00';
            $this->assertSame($expect, $c['after']);
        }
    }

    public function testPreviewBeforeOctoberReturnsNull(): void
    {
        $this->assertNull(billing_preview('2026-09'));
        $this->assertNull(billing_apply('2026-09'));
    }

    public function testApplyCreatesAndUpdates(): void
    {
        $result = billing_apply('2026-10');

        $this->assertNotNull($result);
        $this->assertSame(1, $result['created']);
        $this->assertSame(2, $result['updated']);
        $this->assertSame(1, $result['unchanged']);

        $proposed = billing_proposed_for_period('2026-10')['clients'];
        foreach ($proposed as $client_id => $row) {
            $invoice = db()->query("SELECT total FROM invoices
                WHERE client_id = $client_id AND period = '2026-10'")->fetch();
            $this->assertNotFalse($invoice);
            $this->assertEqualsWithDelta($row['total'], (float)$invoice['total'], 1e-9);
        }
    }

    public function testApplyIdempotent(): void
    {
        billing_apply('2026-10');
        $snap = $this->invoiceSnapshot();
        $second = billing_apply('2026-10');

        $this->assertSame(0, $second['created']);
        $this->assertSame(0, $second['updated']);
        $this->assertSame(4, $second['unchanged']);
        $this->assertSame($snap, $this->invoiceSnapshot());
        $this->assertSame(4, (int)db()->query("SELECT COUNT(*) FROM invoices WHERE period = '2026-10'")->fetchColumn());
    }

    public function testWeightRunBlockedMessage(): void
    {
        $msg = billing_weight_run_blocked_message();
        $this->assertStringContainsString('объём', $msg);
    }

    private function invoiceSnapshot(): array
    {
        $rows = db()->query('SELECT id, client_id, period, total FROM invoices ORDER BY id')->fetchAll();
        $lines = db()->query('SELECT invoice_id, trip_id, amount FROM invoice_lines ORDER BY invoice_id, trip_id')->fetchAll();
        return array('invoices' => $rows, 'lines' => $lines);
    }
}
