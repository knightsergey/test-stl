Feature: Счета за месяц по объёму с октября

  Scenario: Preview за октябрь не пишет в базу
    Given подготовлен период 2026-10 для billing
    When я запрашиваю billing preview за 2026-10
    Then в ответе есть клиенты с before after diff
    And after считается по объёму
    And invoices в базе не изменились

  Scenario: Preview за месяц до октября запрещён
    When я запрашиваю billing preview за 2026-09
    Then получаю ответ 400

  Scenario: Apply за октябрь создаёт и пересчитывает
    Given подготовлен период 2026-10 для billing
    When я применяю billing apply за 2026-10
    Then недостающие счета созданы
    And totals совпадают с trip_split
    And ответ сообщает создано и обновлено

  Scenario: Повторный Apply идемпотентен
    Given счета периода 2026-10 уже применены по объёму
    When я снова применяю billing apply за 2026-10
    Then дублей счетов нет
    And данные счетов не изменились после apply
    And ответ отражает отсутствие изменений

  Scenario: Старый billing_run больше не применяет расчёт
    When вызываю старый billing_run
    Then получаю ошибку о переходе на расчёт по объёму
    And invoices в базе не изменились

  Scenario: Preview отдаёт поля счёта как на странице по весу
    Given подготовлен период 2026-10 для billing
    When я запрашиваю billing preview за 2026-10
    Then у клиентов есть status sent_at exported_at и invoice_id где счёт есть
    And есть before after diff

  Scenario: Клиент со счётом остаётся в preview даже если объём рейса NULL
    Given в периоде есть счёт клиента с грузом без volume_m3
    When я запрашиваю billing preview за 2026-10
    Then этот клиент есть в clients

  Scenario: Рейс без объёма не обнуляет сумму и попадает в предупреждение
    Given в периоде есть счёт клиента с грузом без volume_m3
    When я запрашиваю billing preview за 2026-10
    Then after клиента по этому рейсу сохраняет прежнюю сумму
    And в volume_gap есть номер этого рейса
