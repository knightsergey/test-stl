<?php
require __DIR__ . '/../lib/bootstrap.php';

$since = billing_volume_since();
$periods = db()->query("SELECT DISTINCT substr(departure_date, 1, 7) AS period
    FROM trips
    WHERE substr(departure_date, 1, 7) >= '$since'
    ORDER BY period DESC")->fetchAll(PDO::FETCH_COLUMN);

$period = isset($_GET['period']) ? $_GET['period'] : '';
if (!in_array($period, $periods, true) && $periods) {
    $period = $periods[0];
}

page_header('Счета за месяц');
?>
<p><a href="invoices.php">Счета по весу</a></p>
<h1>Счета за месяц</h1>
<p class="msg">Расчёт с <?= h($since) ?> — по объёму груза (м³).</p>

<form class="filter" id="billing-filter">
    Месяц:
    <select name="period" id="billing-period">
        <?php foreach ($periods as $p): ?>
            <option value="<?= h($p) ?>"<?= $p == $period ? ' selected' : '' ?>><?= h($p) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="button" id="billing-show">Показать</button>
    <label>
        <input type="checkbox" id="billing-only-diff">
        Показать только тех, у кого пересчёт изменил стоимость
    </label>
</form>

<div id="billing-result" class="msg" style="display:none"></div>

<table class="grid" id="billing-preview">
    <thead>
    <tr>
        <th>Счёт</th>
        <th>Клиент</th>
        <th>Статус</th>
        <th class="r">Было, ₽</th>
        <th class="r">Стало, ₽</th>
        <th class="r">Разница, ₽</th>
        <th>Отправлен</th>
        <th>Выгружен в 1С</th>
    </tr>
    </thead>
    <tbody>
    <tr><td colspan="8" class="empty">Нажмите «Показать»</td></tr>
    </tbody>
</table>

<p class="actions">
    <button type="button" id="billing-apply" disabled>Применить</button>
</p>

<div id="billing-volume-warn" class="msg msg-warn" style="display:none"></div>
<script src="js/billing.js"></script>
<?php page_footer();
