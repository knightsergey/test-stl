<?php
require __DIR__ . '/../../lib/bootstrap.php';

$trip_id = isset($_GET['trip_id']) ? (int)$_GET['trip_id'] : 0;
$data = trip_split($trip_id);

if ($data === null) {
    json_out(array('error' => 'Рейс не найден'), 404);
}

json_out($data);
