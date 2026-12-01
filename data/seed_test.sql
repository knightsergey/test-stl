-- Данные для тестов. Пересоздать базу: php bin/reset-test-db.php

BEGIN;

INSERT INTO clients (id, name, inn) VALUES (1, 'ООО «Хрустим»', '7700000001');
INSERT INTO clients (id, name, inn) VALUES (2, 'ООО «Родник»', '7700000002');
INSERT INTO clients (id, name, inn) VALUES (3, 'ООО «Тест В»', '7700000003');

-- Рейс для CalcShareTest (деление по весу): 300 / 700 кг, cost 10000; также входит в billing 2026-10
INSERT INTO trips (id, number, departure_date, vehicle_plate, capacity_kg, cost, status)
VALUES (1, 'TST-0001', '2026-10-01 10:00', 'А000АА777', 5000, 10000.0, 'delivered');

INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (1, 1, 1, 'Груз А', 300.0, 1.0, 1);
INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (2, 1, 2, 'Груз Б', 700.0, 2.0, 2);

-- Рейс для trip_split по объёму (как МСК-1111): 8 и 2 м³, cost 48750.50
INSERT INTO trips (id, number, departure_date, vehicle_plate, capacity_kg, cost, status)
VALUES (2, 'МСК-1111', '2026-10-24 15:30', 'А418КМ777', 5000, 48750.5, 'delivered');

INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (3, 2, 1, 'Чипсы', 70.0, 4.5, 3);
INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (4, 2, 1, 'Чипсы', 50.0, 3.5, NULL);
INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (5, 2, 2, 'Вода питьевая', 2000.0, 2.0, 2);

-- Рейс с остатком копеек при равных долях: cost 100.00, три клиента по 1 м³
INSERT INTO trips (id, number, departure_date, vehicle_plate, capacity_kg, cost, status)
VALUES (3, 'TST-REM', '2026-10-25 12:00', 'В001ВВ777', 5000, 100.0, 'delivered');

INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (6, 3, 1, 'А', 100.0, 1.0, 1);
INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (7, 3, 2, 'Б', 100.0, 1.0, 1);
INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (8, 3, 3, 'В', 100.0, 1.0, 1);

-- Счёт по весу за сентябрь (старая страница, октябрь — последний допустимый месяц списка)
INSERT INTO invoices (id, client_id, period, status, total, created_at, sent_at, exported_at)
VALUES (1, 1, '2026-09', 'sent', 1000.0, '2026-10-01 09:00', '2026-10-02 10:00', NULL);

-- Счета за октябрь с «before» ≠ сумме по объёму (для preview diff)
INSERT INTO invoices (id, client_id, period, status, total, created_at, sent_at, exported_at)
VALUES (2, 1, '2026-10', 'draft', 3000.0, '2026-11-01 09:00', NULL, NULL);
INSERT INTO invoice_lines (id, invoice_id, trip_id, amount) VALUES (1, 2, 1, 3000.0);

INSERT INTO invoices (id, client_id, period, status, total, created_at, sent_at, exported_at)
VALUES (3, 2, '2026-10', 'draft', 7000.0, '2026-11-01 09:00', NULL, NULL);
INSERT INTO invoice_lines (id, invoice_id, trip_id, amount) VALUES (2, 3, 1, 7000.0);

-- Клиент 3 в октябре без счёта (before 0)

-- Рейс только с volume_m3 NULL: amount по объёму 0, но счёт клиента остаётся в preview
INSERT INTO clients (id, name, inn) VALUES (4, 'ООО «Без объёма»', '7700000004');
INSERT INTO trips (id, number, departure_date, vehicle_plate, capacity_kg, cost, status)
VALUES (4, 'TST-NULL', '2026-10-26 09:00', 'С000СС777', 5000, 5000.0, 'delivered');
INSERT INTO cargo (id, trip_id, client_id, description, weight_kg, volume_m3, pallets)
VALUES (9, 4, 4, 'Груз без м³', 500.0, NULL, 1);
INSERT INTO invoices (id, client_id, period, status, total, created_at, sent_at, exported_at)
VALUES (4, 4, '2026-10', 'sent', 5000.0, '2026-11-01 09:00', '2026-11-02 12:00', NULL);
INSERT INTO invoice_lines (id, invoice_id, trip_id, amount) VALUES (3, 4, 4, 5000.0);

COMMIT;
