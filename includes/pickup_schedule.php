<?php
// Nullable fields preserve legacy/form bookings that have no requested window.
function ensurePickupScheduleSchema(PDO $pdo): void {
    $columns = $pdo->query('SHOW COLUMNS FROM pickups')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['schedule_date_end' => 'DATE NULL', 'schedule_window_start' => 'TIME NULL', 'schedule_window_end' => 'TIME NULL',
        'pickup_address' => 'VARCHAR(500) NULL', 'pickup_phone' => 'VARCHAR(30) NULL'] as $name => $type) {
        if (!in_array($name, $columns, true)) {
            try { $pdo->exec("ALTER TABLE pickups ADD COLUMN {$name} {$type}"); }
            catch (PDOException $e) {
                if (($e->errorInfo[1] ?? null) !== 1060) throw $e;
            }
        }
    }
}

function pickupWindowLabel(array $pickup): string {
    if (empty($pickup['schedule_window_start']) || empty($pickup['schedule_window_end'])) return 'Time to be arranged';
    return substr($pickup['schedule_window_start'], 0, 5) . '–' . substr($pickup['schedule_window_end'], 0, 5) . ' (Dhaka; preferred)';
}

function pickupDateLabel(array $pickup): string {
    $label = $pickup['schedule_date'];
    if (!empty($pickup['schedule_date_end']) && $pickup['schedule_date_end'] !== $label) $label .= ' – ' . $pickup['schedule_date_end'];
    return $label;
}
