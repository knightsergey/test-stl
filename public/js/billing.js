$(function () {
    var $tbody = $('#billing-preview tbody');
    var $result = $('#billing-result');
    var $apply = $('#billing-apply');
    var $warn = $('#billing-volume-warn');
    var lastData = null;

    function renderWarn() {
        if (!lastData || !lastData.volume_gap || !lastData.volume_gap.trips || !lastData.volume_gap.trips.length) {
            $warn.hide().empty();
            return;
        }
        var names = [];
        $.each(lastData.volume_gap.trips, function (i, t) {
            names.push(t.number);
        });
        var period = lastData.period;
        $warn.html(
            'У рейсов ' + esc(names.join(', ')) +
            ' нет объёма (м³). Для них оставлена прежняя сумма без пересчёта по объёму. ' +
            '<a href="index.php?month=' + encodeURIComponent(period) + '">Журнал рейсов</a>'
        ).show();
    }

    function render() {
        var onlyDiff = $('#billing-only-diff').prop('checked');
        $tbody.empty();
        if (!lastData || !lastData.clients) {
            $tbody.append('<tr><td colspan="8" class="empty">Нажмите «Показать»</td></tr>');
            renderWarn();
            return;
        }
        var rows = lastData.clients;
        var visible = [];
        $.each(rows, function (i, c) {
            if (onlyDiff && Number(c.diff) === 0) {
                return;
            }
            visible.push(c);
        });
        if (!visible.length) {
            $tbody.append('<tr><td colspan="8" class="empty">Нет строк</td></tr>');
        } else {
            $.each(visible, function (i, c) {
                var invoiceCell = c.invoice_id
                    ? '<a href="invoice.php?id=' + c.invoice_id + '">№ ' + c.invoice_id + '</a>'
                    : '—';
                $tbody.append(
                    '<tr data-diff="' + esc(c.diff) + '">' +
                    '<td>' + invoiceCell + '</td>' +
                    '<td>' + esc(c.name) + '</td>' +
                    '<td>' + esc(c.status_name || '') + '</td>' +
                    '<td class="r">' + money(c.before) + '</td>' +
                    '<td class="r">' + money(c.after) + '</td>' +
                    '<td class="r">' + money(c.diff) + '</td>' +
                    '<td>' + esc(c.sent_at || '') + '</td>' +
                    '<td>' + esc(c.exported_at || '') + '</td>' +
                    '</tr>'
                );
            });
        }
        $tbody.append(
            '<tr class="total">' +
            '<td colspan="3">Итого</td>' +
            '<td class="r">' + money(lastData.total_before) + '</td>' +
            '<td class="r">' + money(lastData.total_after) + '</td>' +
            '<td class="r">' + money(lastData.total_diff) + '</td>' +
            '<td colspan="2"></td>' +
            '</tr>'
        );
        renderWarn();
    }

    function loadPreview() {
        var period = $('#billing-period').val();
        $result.hide().text('');
        $.getJSON('api/billing_preview.php', { period: period })
            .done(function (data) {
                lastData = data;
                $apply.prop('disabled', !(data.clients && data.clients.length));
                render();
            })
            .fail(function (xhr) {
                lastData = null;
                $apply.prop('disabled', true);
                $warn.hide().empty();
                $tbody.empty().append('<tr><td colspan="8" class="empty">Не удалось загрузить preview</td></tr>');
                var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Ошибка preview';
                $result.show().text(msg);
            });
    }

    $('#billing-show').on('click', loadPreview);
    $('#billing-only-diff').on('change', render);

    $apply.on('click', function () {
        var period = $('#billing-period').val();
        if (!confirm('Применить пересчёт счетов за ' + period + ' по объёму?')) {
            return;
        }
        $.post('api/billing_apply.php', { period: period }, null, 'json')
            .done(function (data) {
                $result.show().text(
                    'Применено за ' + data.period +
                    ': создано ' + data.created +
                    ', обновлено ' + data.updated +
                    ', без изменений ' + data.unchanged
                );
                loadPreview();
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Ошибка apply';
                $result.show().text(msg);
            });
    });
});
