$(function () {
    var $table = $('#trip-split');
    var tripId = $table.data('trip-id');
    var $tbody = $table.find('tbody');

    $.getJSON('api/trip_split.php', { trip_id: tripId })
        .done(function (data) {
            $tbody.empty();
            if (!data.clients || !data.clients.length) {
                $tbody.append('<tr><td colspan="6" class="empty">Нет данных</td></tr>');
                return;
            }
            var sum = 0;
            $.each(data.clients, function (i, c) {
                sum += Number(c.amount);
                $tbody.append(
                    '<tr>' +
                    '<td>' + esc(c.name) + '</td>' +
                    '<td class="r">' + c.cargo_count + '</td>' +
                    '<td class="r">' + num(c.weight_kg || 0) + '</td>' +
                    '<td class="r">' + num(c.volume_m3 || 0, 1) + '</td>' +
                    '<td class="r">' + num((c.share || 0) * 100, 1) + '</td>' +
                    '<td class="r">' + money(c.amount) + '</td>' +
                    '</tr>'
                );
            });
            $tbody.append(
                '<tr class="total">' +
                '<td colspan="5">Итого</td>' +
                '<td class="r">' + money(sum) + '</td>' +
                '</tr>'
            );
        })
        .fail(function () {
            $tbody.empty().append('<tr><td colspan="6" class="empty">Не удалось загрузить распределение</td></tr>');
        });
});
