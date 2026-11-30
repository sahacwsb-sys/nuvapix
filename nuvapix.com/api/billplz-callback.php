<?php
// Billplz POST ke sini (server ke server) bila status bil berubah.
require __DIR__ . '/billplz-lib.php';

$data = $_POST;
if (!bp_verify_signature($data)) {
    http_response_code(403);
    exit('bad signature');
}

$c = bp_cfg();
if (($data['collection_id'] ?? '') !== $c['collection_id']) {
    http_response_code(400);
    exit('wrong collection');
}

if (($data['paid'] ?? '') === 'true') {
    // Pastikan jumlah dibayar sama dengan jumlah yang kita rekod
    $st = bp_db()->prepare("SELECT amount FROM billplz_payments WHERE bill_id = ?");
    $st->execute([$data['id'] ?? '']);
    $row = $st->fetch();
    if ($row && (int) $row['amount'] === (int) ($data['paid_amount'] ?? $data['amount'] ?? 0)) {
        bp_mark_paid($data['id']);
    }
} elseif (!empty($data['id'])) {
    bp_db()->prepare("UPDATE billplz_payments SET status = 'failed' WHERE bill_id = ? AND status = 'pending'")
        ->execute([$data['id']]);
}

http_response_code(200);
echo 'OK';
