<?php
// Pengguna dibawa balik ke sini selepas halaman bayaran Billplz.
require __DIR__ . '/billplz-lib.php';

$site = rtrim(bp_cfg()['site_url'], '/');
$b    = $_GET['billplz'] ?? [];

if (!is_array($b) || !bp_verify_signature($b, 'billplz')) {
    header('Location: ' . $site . '/?payment=error');
    exit;
}

if (($b['paid'] ?? '') === 'true' && !empty($b['id'])) {
    // Untuk pastikan, semak status sebenar dengan Billplz sebelum aktifkan
    [$code, $bill] = bp_request('GET', '/bills/' . rawurlencode($b['id']));
    if ($code === 200 && !empty($bill['paid']) && ($bill['collection_id'] ?? '') === bp_cfg()['collection_id']) {
        $st = bp_db()->prepare("SELECT amount FROM billplz_payments WHERE bill_id = ?");
        $st->execute([$b['id']]);
        $row = $st->fetch();
        if ($row && (int) $row['amount'] === (int) ($bill['paid_amount'] ?? $bill['amount'])) {
            bp_mark_paid($b['id']);
        }
    }
    header('Location: ' . $site . '/?payment=success');
    exit;
}

header('Location: ' . $site . '/?payment=failed');
