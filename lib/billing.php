<?php

/**
 * Доли клиентов в стоимости рейса.
 *
 * Стоимость рейса делится между клиентами пропорционально весу их груза.
 * Возвращает [client_id => [name, weight_kg, share, amount]], share: доля от 0 до 1.
 */
function calc_share($trip_id)
{
    $trip_id = (int)$trip_id;
    $trip = db()->query("SELECT cost FROM trips WHERE id = $trip_id")->fetch();
    $rows = db()->query("SELECT c.client_id, cl.name, SUM(c.weight_kg) AS weight_kg
        FROM cargo c
        JOIN clients cl ON cl.id = c.client_id
        WHERE c.trip_id = $trip_id
        GROUP BY c.client_id, cl.name")->fetchAll();

    $total_weight = 0;
    foreach ($rows as $row) {
        $total_weight += $row['weight_kg'];
    }

    $result = array();
    foreach ($rows as $row) {
        $share = $total_weight > 0 ? $row['weight_kg'] / $total_weight : 0;
        $result[$row['client_id']] = array(
            'name' => $row['name'],
            'weight_kg' => $row['weight_kg'],
            'share' => $share,
            'amount' => round($trip['cost'] * $share, 2),
        );
    }

    return $result;
}

/**
 * Распределение стоимости рейса по объёму груза (м³).
 *
 * Суммы в копейках через Largest Remainder (tie-break: client_id ASC).
 * Нет рейса → null. volume_m3 NULL считается 0. При нулевом суммарном объёме — доли и суммы 0.
 */
function trip_split($trip_id)
{
    $trip_id = (int)$trip_id;
    $trip = db()->query("SELECT id, number, cost FROM trips WHERE id = $trip_id")->fetch();
    if (!$trip) {
        return null;
    }

    $rows = db()->query("SELECT c.client_id, cl.name,
            COUNT(c.id) AS cargo_count,
            SUM(c.weight_kg) AS weight_kg,
            COALESCE(SUM(c.volume_m3), 0) AS volume_m3
        FROM cargo c
        JOIN clients cl ON cl.id = c.client_id
        WHERE c.trip_id = $trip_id
        GROUP BY c.client_id, cl.name
        ORDER BY c.client_id")->fetchAll();

    $total_volume = 0.0;
    foreach ($rows as $row) {
        $total_volume += (float)$row['volume_m3'];
    }

    $cost = (float)$trip['cost'];
    $cost_kop = (int)round($cost * 100);
    $amounts_kop = array();

    if ($total_volume <= 0 || !$rows) {
        foreach ($rows as $i => $row) {
            $amounts_kop[$i] = 0;
        }
    } else {
        $floors = array();
        $fracs = array();
        $sum_floor = 0;
        foreach ($rows as $i => $row) {
            $vol = (float)$row['volume_m3'];
            $exact = $cost_kop * $vol / $total_volume;
            $floor = (int)floor($exact);
            $floors[$i] = $floor;
            $fracs[$i] = $exact - $floor;
            $sum_floor += $floor;
        }

        $order = range(0, count($rows) - 1);
        usort($order, function ($a, $b) use ($fracs, $rows) {
            if ($fracs[$a] != $fracs[$b]) {
                return $fracs[$b] <=> $fracs[$a];
            }
            return (int)$rows[$a]['client_id'] <=> (int)$rows[$b]['client_id'];
        });

        $extra = array_fill(0, count($rows), 0);
        $remainder = $cost_kop - $sum_floor;
        for ($k = 0; $k < $remainder; $k++) {
            $extra[$order[$k]]++;
        }

        foreach ($rows as $i => $row) {
            $amounts_kop[$i] = $floors[$i] + $extra[$i];
        }
    }

    $clients = array();
    foreach ($rows as $i => $row) {
        $vol = (float)$row['volume_m3'];
        $clients[] = array(
            'client_id' => (int)$row['client_id'],
            'name' => $row['name'],
            'cargo_count' => (int)$row['cargo_count'],
            'weight_kg' => (float)$row['weight_kg'],
            'volume_m3' => $vol,
            'share' => $total_volume > 0 ? $vol / $total_volume : 0.0,
            'amount' => number_format($amounts_kop[$i] / 100, 2, '.', ''),
        );
    }

    return array(
        'trip_id' => (int)$trip['id'],
        'number' => $trip['number'],
        'cost' => number_format($cost, 2, '.', ''),
        'clients' => $clients,
    );
}

/** Период, с которого счета считаются по объёму (YYYY-MM). */
function billing_volume_since()
{
    return '2026-10';
}

function billing_period_valid($period)
{
    return (bool)preg_match('/^\d{4}-\d{2}$/', (string)$period);
}

function billing_period_allowed_for_volume($period)
{
    return billing_period_valid($period) && (string)$period >= billing_volume_since();
}

function billing_money_str($amount)
{
    return number_format((float)$amount, 2, '.', '');
}

function billing_weight_run_blocked_message()
{
    return 'Мы перешли на новый механизм расчётов по объёму груза. Используйте страницу «Счета за месяц».';
}

/** Суммарный объём грузов рейса; NULL считаются 0. */
function trip_total_volume($trip_id)
{
    $trip_id = (int)$trip_id;
    $row = db()->query("SELECT COALESCE(SUM(volume_m3), 0) AS volume_m3
        FROM cargo WHERE trip_id = $trip_id")->fetch();
    return (float)$row['volume_m3'];
}

function trip_has_positive_volume($trip_id)
{
    return trip_total_volume($trip_id) > 0;
}

/**
 * Сумма клиента по рейсу без пересчёта по объёму: invoice_lines, иначе calc_share (вес).
 */
function billing_amount_without_volume_recalc($client_id, $trip_id, $period)
{
    $client_id = (int)$client_id;
    $trip_id = (int)$trip_id;
    $line = db()->query("SELECT l.amount FROM invoice_lines l
        JOIN invoices i ON i.id = l.invoice_id
        WHERE i.client_id = $client_id
          AND i.period = '{$period}'
          AND l.trip_id = $trip_id")->fetch();
    if ($line) {
        return (float)$line['amount'];
    }
    $shares = calc_share($trip_id);
    return isset($shares[$client_id]) ? (float)$shares[$client_id]['amount'] : 0.0;
}

/**
 * Предлагаемые строки счетов за период.
 * Рейсы с объёмом > 0 — trip_split; без объёма — прежняя сумма (lines / вес).
 * Возвращает ['clients' => [client_id => ...], 'volume_gap_trips' => [[id, number], ...]].
 */
function billing_proposed_for_period($period)
{
    $db = db();
    $proposed = array();
    $gap = array();

    foreach (get_clients() as $client) {
        $trips = $db->query("SELECT DISTINCT t.id FROM trips t
            JOIN cargo c ON c.trip_id = t.id
            WHERE c.client_id = {$client['id']}
              AND t.departure_date LIKE '{$period}%'
              AND t.status <> 'cancelled'
            ORDER BY t.departure_date, t.id")->fetchAll(PDO::FETCH_COLUMN);
        if (!$trips) {
            continue;
        }

        $lines = array();
        $total = 0.0;
        foreach ($trips as $trip_id) {
            $trip_id = (int)$trip_id;
            if (!trip_has_positive_volume($trip_id)) {
                $trip = $db->query("SELECT id, number FROM trips WHERE id = $trip_id")->fetch();
                if ($trip) {
                    $gap[(int)$trip['id']] = $trip['number'];
                }
                $amount = billing_amount_without_volume_recalc($client['id'], $trip_id, $period);
                $lines[] = array('trip_id' => $trip_id, 'amount' => $amount);
                $total += $amount;
                continue;
            }

            $split = trip_split($trip_id);
            if ($split === null) {
                continue;
            }
            $amount = null;
            foreach ($split['clients'] as $row) {
                if ((int)$row['client_id'] === (int)$client['id']) {
                    $amount = (float)$row['amount'];
                    break;
                }
            }
            if ($amount === null) {
                continue;
            }
            $lines[] = array('trip_id' => $trip_id, 'amount' => $amount);
            $total += $amount;
        }

        $proposed[(int)$client['id']] = array(
            'name' => $client['name'],
            'lines' => $lines,
            'total' => round($total, 2),
        );
    }

    $volume_gap_trips = array();
    ksort($gap);
    foreach ($gap as $id => $number) {
        $volume_gap_trips[] = array('id' => (int)$id, 'number' => $number);
    }

    return array(
        'clients' => $proposed,
        'volume_gap_trips' => $volume_gap_trips,
    );
}

/**
 * Предпросмотр пересчёта счетов за период по объёму. БД не меняет.
 * Период до billing_volume_since() → null.
 * Строки: клиенты с рейсами периода и/или существующим счётом (NULL volume не скрывает).
 */
function billing_preview($period)
{
    if (!billing_period_allowed_for_volume($period)) {
        return null;
    }

    $db = db();
    $pack = billing_proposed_for_period($period);
    $proposed = $pack['clients'];
    $by_client = array();

    foreach ($proposed as $client_id => $row) {
        $by_client[$client_id] = array(
            'client_id' => (int)$client_id,
            'name' => $row['name'],
            'after' => (float)$row['total'],
            'invoice' => null,
        );
    }

    $invoices = $db->query("SELECT i.*, cl.name AS client_name
        FROM invoices i
        JOIN clients cl ON cl.id = i.client_id
        WHERE i.period = '{$period}'
        ORDER BY cl.name")->fetchAll();

    foreach ($invoices as $invoice) {
        $client_id = (int)$invoice['client_id'];
        if (!isset($by_client[$client_id])) {
            $by_client[$client_id] = array(
                'client_id' => $client_id,
                'name' => $invoice['client_name'],
                'after' => 0.0,
                'invoice' => $invoice,
            );
        } else {
            $by_client[$client_id]['invoice'] = $invoice;
        }
    }

    $clients = array();
    $total_before = 0.0;
    $total_after = 0.0;

    foreach ($by_client as $row) {
        $invoice = $row['invoice'];
        $before = $invoice ? (float)$invoice['total'] : 0.0;
        $after = (float)$row['after'];
        $diff = round($after - $before, 2);

        $clients[] = array(
            'client_id' => (int)$row['client_id'],
            'name' => $row['name'],
            'invoice_id' => $invoice ? (int)$invoice['id'] : null,
            'status' => $invoice ? $invoice['status'] : null,
            'status_name' => $invoice ? invoice_status_name($invoice['status']) : '',
            'sent_at' => $invoice ? format_dt($invoice['sent_at']) : '',
            'exported_at' => $invoice ? format_dt($invoice['exported_at']) : '',
            'before' => billing_money_str($before),
            'after' => billing_money_str($after),
            'diff' => billing_money_str($diff),
        );
        $total_before += $before;
        $total_after += $after;
    }

    usort($clients, function ($a, $b) {
        return strcmp($a['name'], $b['name']);
    });

    $total_diff = round($total_after - $total_before, 2);

    return array(
        'period' => $period,
        'clients' => $clients,
        'total_before' => billing_money_str($total_before),
        'total_after' => billing_money_str($total_after),
        'total_diff' => billing_money_str($total_diff),
        'volume_gap' => array('trips' => $pack['volume_gap_trips']),
    );
}

/**
 * Применить пересчёт счетов за период по объёму.
 * Период до billing_volume_since() → null.
 */
function billing_apply($period)
{
    if (!billing_period_allowed_for_volume($period)) {
        return null;
    }

    $db = db();
    $pack = billing_proposed_for_period($period);
    $proposed = $pack['clients'];
    $created = 0;
    $updated = 0;
    $unchanged = 0;

    $db->beginTransaction();
    foreach ($proposed as $client_id => $row) {
        $invoice = $db->query("SELECT * FROM invoices
            WHERE client_id = $client_id AND period = '{$period}'")->fetch();

        $same = false;
        if ($invoice) {
            $existing = $db->query("SELECT trip_id, amount FROM invoice_lines
                WHERE invoice_id = {$invoice['id']} ORDER BY trip_id")->fetchAll();
            $expected = $row['lines'];
            usort($expected, function ($a, $b) {
                return $a['trip_id'] <=> $b['trip_id'];
            });
            $same = abs((float)$invoice['total'] - (float)$row['total']) < 1e-9
                && count($existing) === count($expected);
            if ($same) {
                foreach ($expected as $i => $line) {
                    if ((int)$existing[$i]['trip_id'] !== (int)$line['trip_id']
                        || abs((float)$existing[$i]['amount'] - (float)$line['amount']) > 1e-9) {
                        $same = false;
                        break;
                    }
                }
            }
        }

        if ($invoice && $same) {
            $unchanged++;
            continue;
        }

        if ($invoice) {
            $invoice_id = (int)$invoice['id'];
            $db->exec("DELETE FROM invoice_lines WHERE invoice_id = $invoice_id");
            $updated++;
        } else {
            $db->exec("INSERT INTO invoices (client_id, period, status, total, created_at)
                VALUES ($client_id, '{$period}', 'draft', 0, datetime('now', 'localtime'))");
            $invoice_id = (int)$db->lastInsertId();
            $created++;
        }

        foreach ($row['lines'] as $line) {
            $amount = (float)$line['amount'];
            $trip_id = (int)$line['trip_id'];
            $db->exec("INSERT INTO invoice_lines (invoice_id, trip_id, amount)
                VALUES ($invoice_id, $trip_id, $amount)");
        }
        $total = (float)$row['total'];
        $db->exec("UPDATE invoices SET total = $total WHERE id = $invoice_id");
    }
    $db->commit();

    return array(
        'period' => $period,
        'created' => $created,
        'updated' => $updated,
        'unchanged' => $unchanged,
    );
}

/**
 * Сформировать счета клиентов за месяц (по весу). Устаревший путь — UI/billing_run отключён.
 *
 * Для каждого клиента берутся рейсы месяца (по дате отправления, кроме отменённых) и его доля в каждом из них.
 * Если счёт за месяц уже есть, его строки пересчитываются заново.
 */
function billing_run_period($period)
{
    $db = db();
    $created = 0;
    $updated = 0;

    $db->beginTransaction();
    foreach (get_clients() as $client) {
        $trips = $db->query("SELECT DISTINCT t.id FROM trips t
            JOIN cargo c ON c.trip_id = t.id
            WHERE c.client_id = {$client['id']}
              AND t.departure_date LIKE '{$period}%'
              AND t.status <> 'cancelled'
            ORDER BY t.departure_date")->fetchAll(PDO::FETCH_COLUMN);
        if (!$trips) {
            continue;
        }

        $invoice = $db->query("SELECT * FROM invoices WHERE client_id = {$client['id']} AND period = '{$period}'")->fetch();
        if ($invoice) {
            $invoice_id = $invoice['id'];
            $db->exec("DELETE FROM invoice_lines WHERE invoice_id = $invoice_id");
            $updated++;
        } else {
            $db->exec("INSERT INTO invoices (client_id, period, status, total, created_at)
                VALUES ({$client['id']}, '{$period}', 'draft', 0, datetime('now', 'localtime'))");
            $invoice_id = $db->lastInsertId();
            $created++;
        }

        $total = 0;
        foreach ($trips as $trip_id) {
            $shares = calc_share($trip_id);
            $amount = $shares[$client['id']]['amount'];
            $db->exec("INSERT INTO invoice_lines (invoice_id, trip_id, amount) VALUES ($invoice_id, $trip_id, $amount)");
            $total += $amount;
        }
        $db->exec("UPDATE invoices SET total = $total WHERE id = $invoice_id");
    }
    $db->commit();

    return array('created' => $created, 'updated' => $updated);
}
