<?php
// scripts/generate_ticket_codes.php
// Run once after adding the ticket_code column to populate existing tickets
require_once __DIR__ . '/../config/db.php';

function generateCode() {
    return str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

$updated = 0;
$stmt = $pdo->query("SELECT id FROM tickets WHERE ticket_code IS NULL OR ticket_code = ''");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as $r) {
    $id = (int)$r['id'];
    // generate unique code
    $tries = 0;
    do {
        $code = generateCode();
        $check = $pdo->prepare("SELECT id FROM tickets WHERE ticket_code = ? LIMIT 1");
        $check->execute([$code]);
        $exists = $check->fetch();
        $tries++;
        if ($tries > 10) {
            // extremely unlikely, try again after small pause
            usleep(100000);
            $tries = 0;
        }
    } while ($exists);

    $u = $pdo->prepare("UPDATE tickets SET ticket_code = ? WHERE id = ?");
    $u->execute([$code, $id]);
    $updated++;
}

echo "Populated ticket_code for {$updated} tickets\n";