<?php
// Fungsi bersama untuk integrasi Billplz (Nuvapix)
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

function bp_cfg(): array {
    static $cfg = null;
    if ($cfg === null) $cfg = require __DIR__ . '/billplz-config.php';
    return $cfg;
}

function bp_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $d = bp_cfg()['db'];
        $pdo = new PDO($d['dsn'], $d['user'], $d['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

/**
 * Caj transaksi Billplz yang dipindahkan kepada pelanggan.
 * Pelanggan pilih kaedah bayaran di halaman Billplz, jadi caj dikira supaya
 * cukup untuk kaedah paling mahal:
 *   - FPX: caj tetap (fixed, sen)
 *   - Kad/e-wallet: peratus daripada JUMLAH bil (termasuk caj itu sendiri)
 * Kadar pelan Billplz Basic: FPX RM1.25, kad MYR 1.8%, e-wallet 1.5%.
 * Boleh tukar dalam billplz-config.php: 'fee' => ['fixed' => 125, 'percent' => 1.8].
 * Mesti sama dengan paymentFee dalam config.js (untuk paparan harga).
 */
function bp_fee(int $amount): int {
    $f       = (bp_cfg()['fee'] ?? []) + ['fixed' => 125, 'percent' => 1.8];
    $byFixed = $amount + (int) $f['fixed'];
    $byPct   = (int) ceil($amount / (1 - ((float) $f['percent']) / 100));
    return max($byFixed, $byPct) - $amount;
}

function bp_api_base(): string {
    return bp_cfg()['sandbox']
        ? 'https://www.billplz-sandbox.com/api/v3'
        : 'https://www.billplz.com/api/v3';
}

function bp_json($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/** Panggil API Billplz. Pulangkan [httpCode, arrayRespons]. */
function bp_request(string $method, string $path, array $fields = []): array {
    $ch = curl_init(bp_api_base() . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => bp_cfg()['api_key'] . ':',
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 20,
    ]);
    if ($fields) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string) $body, true) ?: []];
}

/**
 * Sahkan X-Signature Billplz.
 * Setiap pasangan dijadikan "kuncinilai", disusun menaik, dicantum dengan "|",
 * kemudian HMAC-SHA256 dengan XSignature Key.
 * $data: untuk callback = $_POST; untuk redirect = $_GET['billplz'] dengan $prefix = 'billplz'.
 */
function bp_verify_signature(array $data, string $prefix = ''): bool {
    if (empty($data['x_signature'])) return false;
    $given = $data['x_signature'];
    unset($data['x_signature']);
    $parts = [];
    foreach ($data as $k => $v) $parts[] = $prefix . $k . $v;
    sort($parts, SORT_STRING);
    $calc = hash_hmac('sha256', implode('|', $parts), bp_cfg()['x_signature']);
    return hash_equals($calc, (string) $given);
}

/**
 * Tandakan bil sebagai dibayar dan aktifkan plan pengguna.
 * Selamat dipanggil berkali-kali (callback + redirect): plan hanya dinaikkan sekali.
 */
function bp_mark_paid(string $billId): bool {
    $c   = bp_cfg();
    $pdo = bp_db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM billplz_payments WHERE bill_id = ? FOR UPDATE");
        $st->execute([$billId]);
        $pay = $st->fetch();
        if (!$pay || $pay['status'] === 'paid') { $pdo->commit(); return (bool) $pay; }

        $plan = $c['plans'][$pay['plan_key']] ?? null;
        if (!$plan) { $pdo->rollBack(); return false; }

        $t = $c['users_table'];
        $st = $pdo->prepare("SELECT `{$c['col_plan']}` AS plan, `{$c['col_plan_expires']}` AS exp
                             FROM `$t` WHERE `{$c['col_id']}` = ? FOR UPDATE");
        $st->execute([$pay['user_id']]);
        $u = $st->fetch();
        if (!$u) { $pdo->rollBack(); return false; }

        // Sambung dari tarikh tamat sedia ada jika plan sama dan masih aktif
        $start = new DateTime();
        if ($u['plan'] === $plan['plan'] && $u['exp'] && new DateTime($u['exp']) > $start) {
            $start = new DateTime($u['exp']);
        }
        $start->modify('+' . (int) $plan['days'] . ' days');

        $pdo->prepare("UPDATE `$t` SET `{$c['col_plan']}` = ?, `{$c['col_plan_expires']}` = ?
                       WHERE `{$c['col_id']}` = ?")
            ->execute([$plan['plan'], $start->format('Y-m-d H:i:s'), $pay['user_id']]);
        $pdo->prepare("UPDATE billplz_payments SET status = 'paid', paid_at = NOW() WHERE bill_id = ?")
            ->execute([$billId]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Billplz mark_paid: ' . $e->getMessage());
        return false;
    }
}
