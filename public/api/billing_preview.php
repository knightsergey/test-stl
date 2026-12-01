<?php
require __DIR__ . '/../../lib/bootstrap.php';

$period = isset($_GET['period']) ? $_GET['period'] : '';
if (!billing_period_valid($period) || !billing_period_allowed_for_volume($period)) {
    json_out(array('error' => 'Период недоступен для расчёта по объёму'), 400);
}

json_out(billing_preview($period));
