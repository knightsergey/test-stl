<?php

use Behat\Behat\Context\Context;
use Behat\Hook\BeforeScenario;
use Behat\Hook\BeforeSuite;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;

/**
 * Контекст Behat: тестовая SQLite через общий bootstrap.
 */
class FeatureContext implements Context
{
    private int $tripId = 0;
    private ?array $response = null;
    private ?array $responseSecond = null;
    private int $httpStatus = 200;
    private ?array $invoiceSnapshot = null;
    private ?string $blockedMessage = null;
    private int $nullVolumeClientId = 0;

    #[BeforeSuite]
    public static function bootstrapTestDb(): void
    {
        require_once dirname(__DIR__, 2) . '/tests/app_bootstrap.php';

        if (!file_exists(APP_SQLITE)) {
            throw new RuntimeException(
                'Тестовая БД не создана. Запустите: php bin/reset-test-db.php'
            );
        }
    }

    #[BeforeScenario]
    public function resetBillingFixtures(): void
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

    #[Given('существует рейс для split по объёму')]
    public function givenVolumeSplitTrip(): void
    {
        $this->tripId = 2;
        $trip = db()->query('SELECT id FROM trips WHERE id = 2')->fetch();
        if (!$trip) {
            throw new RuntimeException('Рейс id=2 не найден в тестовой БД');
        }
    }

    #[When('я запрашиваю распределение стоимости рейса')]
    public function whenRequestSplit(): void
    {
        $this->response = trip_split($this->tripId);
        $this->httpStatus = $this->response === null ? 404 : 200;
    }

    #[When('я дважды запрашиваю распределение стоимости рейса')]
    public function whenRequestSplitTwice(): void
    {
        $this->response = trip_split($this->tripId);
        $this->responseSecond = trip_split($this->tripId);
        $this->httpStatus = $this->response === null ? 404 : 200;
    }

    #[When('я запрашиваю распределение для несуществующего рейса')]
    public function whenRequestUnknownTrip(): void
    {
        $this->tripId = 999999;
        $this->response = trip_split($this->tripId);
        $this->httpStatus = $this->response === null ? 404 : 200;
    }

    #[Then('ответ содержит доли клиентов по объёму')]
    public function thenResponseHasVolumeShares(): void
    {
        if ($this->response === null) {
            throw new RuntimeException('Ожидался ответ распределения, получен null');
        }
        if ($this->response['number'] !== 'МСК-1111') {
            throw new RuntimeException('Неверный номер рейса: ' . $this->response['number']);
        }
        if ($this->response['cost'] !== '48750.50') {
            throw new RuntimeException('Неверный cost: ' . $this->response['cost']);
        }
        $clients = $this->response['clients'];
        if (count($clients) !== 2) {
            throw new RuntimeException('Ожидалось 2 клиента');
        }
        if ((float)$clients[0]['volume_m3'] !== 8.0 || (float)$clients[1]['volume_m3'] !== 2.0) {
            throw new RuntimeException('Неверные объёмы клиентов');
        }
        if ($clients[0]['amount'] !== '39000.40' || $clients[1]['amount'] !== '9750.10') {
            throw new RuntimeException('Неверные суммы: ' . $clients[0]['amount'] . ', ' . $clients[1]['amount']);
        }
    }

    #[Then('сумма amount равна cost до копейки')]
    public function thenAmountsSumEqualsCost(): void
    {
        if ($this->response === null) {
            throw new RuntimeException('Нет ответа');
        }
        $sum = 0.0;
        foreach ($this->response['clients'] as $client) {
            $sum += (float)$client['amount'];
        }
        $cost = (float)$this->response['cost'];
        if (abs($sum - $cost) > 1e-9) {
            throw new RuntimeException("Сумма amount ($sum) != cost ($cost)");
        }
    }

    #[Then('оба ответа распределения идентичны')]
    public function thenBothResponsesIdentical(): void
    {
        if ($this->response !== $this->responseSecond) {
            throw new RuntimeException('Повторный расчёт отличается от первого');
        }
    }

    #[Then('получаю ответ 404')]
    public function thenHttp404(): void
    {
        if ($this->httpStatus !== 404 || $this->response !== null) {
            throw new RuntimeException('Ожидался 404 и null, status=' . $this->httpStatus);
        }
    }

    #[Given('подготовлен период 2026-10 для billing')]
    public function givenBillingPeriodOctober(): void
    {
        $this->invoiceSnapshot = $this->captureInvoices();
    }

    #[Given('счета периода 2026-10 уже применены по объёму')]
    public function givenOctoberAlreadyApplied(): void
    {
        billing_apply('2026-10');
        $this->invoiceSnapshot = $this->captureInvoices();
    }

    #[When('я запрашиваю billing preview за 2026-10')]
    public function whenPreviewOctober(): void
    {
        $this->invoiceSnapshot = $this->captureInvoices();
        $this->response = billing_preview('2026-10');
        $this->httpStatus = $this->response === null ? 400 : 200;
    }

    #[When('я запрашиваю billing preview за 2026-09')]
    public function whenPreviewSeptember(): void
    {
        $this->response = billing_preview('2026-09');
        $this->httpStatus = $this->response === null ? 400 : 200;
    }

    #[When('я применяю billing apply за 2026-10')]
    public function whenApplyOctober(): void
    {
        $this->response = billing_apply('2026-10');
        $this->httpStatus = $this->response === null ? 400 : 200;
    }

    #[When('я снова применяю billing apply за 2026-10')]
    public function whenApplyOctoberAgain(): void
    {
        $this->response = billing_apply('2026-10');
        $this->httpStatus = $this->response === null ? 400 : 200;
    }

    #[When('вызываю старый billing_run')]
    public function whenOldBillingRun(): void
    {
        $this->invoiceSnapshot = $this->captureInvoices();
        $this->blockedMessage = billing_weight_run_blocked_message();
        // Скрипт больше не вызывает billing_run_period — только сообщение.
    }

    #[Then('в ответе есть клиенты с before after diff')]
    public function thenPreviewHasClients(): void
    {
        if ($this->response === null || empty($this->response['clients'])) {
            throw new RuntimeException('Нет clients в preview');
        }
        foreach ($this->response['clients'] as $c) {
            foreach (array('before', 'after', 'diff', 'client_id', 'name') as $key) {
                if (!array_key_exists($key, $c)) {
                    throw new RuntimeException("Нет поля $key");
                }
            }
        }
    }

    #[Then('after считается по объёму')]
    public function thenAfterByVolume(): void
    {
        $proposed = billing_proposed_for_period('2026-10')['clients'];
        foreach ($this->response['clients'] as $c) {
            $expect = billing_money_str($proposed[$c['client_id']]['total']);
            if ($c['after'] !== $expect) {
                throw new RuntimeException("after для {$c['client_id']}: {$c['after']} != $expect");
            }
        }
    }

    #[Then('invoices в базе не изменились')]
    public function thenInvoicesUnchanged(): void
    {
        if ($this->invoiceSnapshot !== $this->captureInvoices()) {
            throw new RuntimeException('invoices изменились');
        }
    }

    #[Then('данные счетов не изменились после apply')]
    public function thenInvoicesUnchangedAfterApply(): void
    {
        $this->thenInvoicesUnchanged();
    }

    #[Then('получаю ответ 400')]
    public function thenHttp400(): void
    {
        if ($this->httpStatus !== 400) {
            throw new RuntimeException('Ожидался 400, status=' . $this->httpStatus);
        }
    }

    #[Then('недостающие счета созданы')]
    public function thenMissingCreated(): void
    {
        $count = (int)db()->query("SELECT COUNT(*) FROM invoices WHERE period = '2026-10'")->fetchColumn();
        if ($count !== 4) {
            throw new RuntimeException("Ожидалось 4 счёта за октябрь, есть $count");
        }
    }

    #[Then('totals совпадают с trip_split')]
    public function thenTotalsMatchTripSplit(): void
    {
        $proposed = billing_proposed_for_period('2026-10')['clients'];
        foreach ($proposed as $client_id => $row) {
            $invoice = db()->query("SELECT total FROM invoices
                WHERE client_id = $client_id AND period = '2026-10'")->fetch();
            if (!$invoice || abs((float)$invoice['total'] - (float)$row['total']) > 1e-9) {
                throw new RuntimeException("total клиента $client_id не совпал");
            }
        }
    }

    #[Then('after клиента по этому рейсу сохраняет прежнюю сумму')]
    public function thenAfterKeepsPreviousForNullVolume(): void
    {
        foreach ($this->response['clients'] as $c) {
            if ((int)$c['client_id'] === $this->nullVolumeClientId) {
                if ($c['after'] !== '5000.00' || $c['before'] !== '5000.00') {
                    throw new RuntimeException('Ожидались before=after=5000.00, got ' . json_encode($c));
                }
                return;
            }
        }
        throw new RuntimeException('Клиент с NULL volume не найден');
    }

    #[Then('в volume_gap есть номер этого рейса')]
    public function thenVolumeGapHasTrip(): void
    {
        $trips = $this->response['volume_gap']['trips'] ?? array();
        foreach ($trips as $t) {
            if ($t['number'] === 'TST-NULL') {
                return;
            }
        }
        throw new RuntimeException('TST-NULL нет в volume_gap: ' . json_encode($trips));
    }

    #[Then('ответ сообщает создано и обновлено')]
    public function thenApplyReportsChanges(): void
    {
        if (($this->response['created'] ?? 0) < 1 || ($this->response['updated'] ?? 0) < 1) {
            throw new RuntimeException('Ожидались created и updated > 0: ' . json_encode($this->response));
        }
    }

    #[Then('дублей счетов нет')]
    public function thenNoDuplicateInvoices(): void
    {
        $dup = db()->query("SELECT client_id, COUNT(*) AS c FROM invoices
            WHERE period = '2026-10' GROUP BY client_id HAVING c > 1")->fetch();
        if ($dup) {
            throw new RuntimeException('Есть дубли счетов');
        }
    }

    #[Then('ответ отражает отсутствие изменений')]
    public function thenApplyUnchanged(): void
    {
        if (($this->response['created'] ?? -1) !== 0
            || ($this->response['updated'] ?? -1) !== 0
            || ($this->response['unchanged'] ?? 0) < 4) {
            throw new RuntimeException('Ожидался только unchanged (>=4): ' . json_encode($this->response));
        }
    }

    #[Then('получаю ошибку о переходе на расчёт по объёму')]
    public function thenBlockedMessage(): void
    {
        if ($this->blockedMessage === null
            || mb_strpos($this->blockedMessage, 'объём') === false) {
            throw new RuntimeException('Нет сообщения о переходе на объём');
        }
    }

    #[Then('у клиентов есть status sent_at exported_at и invoice_id где счёт есть')]
    public function thenClientsHaveInvoiceFields(): void
    {
        if ($this->response === null || empty($this->response['clients'])) {
            throw new RuntimeException('Нет clients');
        }
        $withInvoice = 0;
        foreach ($this->response['clients'] as $c) {
            foreach (array('status', 'status_name', 'sent_at', 'exported_at', 'invoice_id') as $key) {
                if (!array_key_exists($key, $c)) {
                    throw new RuntimeException("Нет поля $key");
                }
            }
            if ($c['invoice_id'] !== null) {
                $withInvoice++;
                if ($c['status'] === null || $c['status'] === '') {
                    throw new RuntimeException('У счёта пустой status');
                }
            }
        }
        if ($withInvoice < 1) {
            throw new RuntimeException('Ожидался хотя бы один клиент со счётом');
        }
    }

    #[Then('есть before after diff')]
    public function thenHasBeforeAfterDiff(): void
    {
        $this->thenPreviewHasClients();
    }

    #[Given('в периоде есть счёт клиента с грузом без volume_m3')]
    public function givenInvoiceWithNullVolume(): void
    {
        $row = db()->query("SELECT i.id, i.client_id FROM invoices i
            JOIN invoice_lines l ON l.invoice_id = i.id
            JOIN cargo c ON c.trip_id = l.trip_id AND c.client_id = i.client_id
            WHERE i.period = '2026-10' AND c.volume_m3 IS NULL
            LIMIT 1")->fetch();
        if (!$row) {
            throw new RuntimeException('Нет счёта с NULL volume_m3 в фикстурах');
        }
        $this->nullVolumeClientId = (int)$row['client_id'];
    }

    #[Then('этот клиент есть в clients')]
    public function thenNullVolumeClientPresent(): void
    {
        foreach ($this->response['clients'] as $c) {
            if ((int)$c['client_id'] === $this->nullVolumeClientId) {
                return;
            }
        }
        throw new RuntimeException('Клиент с NULL volume не найден в preview');
    }

    private function captureInvoices(): array
    {
        $rows = db()->query('SELECT id, client_id, period, total FROM invoices ORDER BY id')->fetchAll();
        $lines = db()->query('SELECT invoice_id, trip_id, amount FROM invoice_lines ORDER BY invoice_id, trip_id')->fetchAll();
        return array('invoices' => $rows, 'lines' => $lines);
    }
}
