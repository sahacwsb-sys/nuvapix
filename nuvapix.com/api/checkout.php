<?php
// POST api/checkout.php   body JSON: {"plan":"basic_monthly"|"pro_monthly"|"pro_yearly"}
// Buat bil Billplz dan pulangkan {"url": "..."} untuk bawa pengguna ke halaman bayaran.
require __DIR__ . '/billplz-lib.php';

require_post(); // POST + pengepala X-Nuvapix (halang CSRF), sama seperti auth.php

$c    = bp_cfg();
// Kunci Billplz belum diisi (masih teks contoh) → jangan cuba hubungi Billplz
if (!preg_match('/^[a-z0-9-]{20,}$/i', (string) $c['api_key']) || preg_match('/^[A-Z_]+$/', (string) $c['api_key'])) {
    error_log('Billplz: api_key belum diisi dalam billplz-config.php');
    bp_json(['error' => 'not_configured'], 503);
}
$user = current_user(); // sesi log masuk Nuvapix (cookie nvx_s)
if (!$user) bp_json(['error' => 'login_required'], 401);
$userId = (int) $user['id'];

$in      = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$planKey = $in['plan'] ?? '';
$plan    = $c['plans'][$planKey] ?? null;
if (!$plan) bp_json(['error' => 'invalid_plan'], 400);

if (empty($user['email'])) bp_json(['error' => 'user_not_found'], 400);

$name = trim($user['name'] ?? '') ?: strstr($user['email'], '@', true);
$site = rtrim($c['site_url'], '/');

// Caj transaksi Billplz ditanggung pelanggan
$fee   = bp_fee((int) $plan['amount']);
$total = (int) $plan['amount'] + $fee;
$desc  = $plan['label'] . ' (termasuk caj transaksi RM' . number_format($fee / 100, 2) . ')';

[$code, $bill] = bp_request('POST', '/bills', [
    'collection_id'     => $c['collection_id'],
    'email'             => $user['email'],
    'name'              => mb_substr($name, 0, 255),
    'amount'            => $total,
    'description'       => mb_substr($desc, 0, 200),
    'callback_url'      => $site . '/api/billplz-callback.php',
    'redirect_url'      => $site . '/api/billplz-return.php',
    'reference_1_label' => 'Plan',
    'reference_1'       => $planKey,
]);

if ($code !== 200 || empty($bill['id']) || empty($bill['url'])) {
    error_log('Billplz create bill failed: HTTP ' . $code . ' ' . json_encode($bill));
    bp_json(['error' => $code === 401 ? 'gateway_auth' : 'gateway_error'], 502);
}

bp_db()->prepare("INSERT INTO billplz_payments (bill_id, user_id, plan_key, amount, status, created_at) VALUES (?, ?, ?, ?, 'pending', ?)")
    ->execute([$bill['id'], $userId, $planKey, $total, now()]); // jumlah termasuk caj, untuk semakan callback

bp_json(['url' => $bill['url']]);
