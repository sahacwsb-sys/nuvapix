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

// Guna pangkalan data & sesi yang sama dengan akaun pengguna (api/lib.php: SQLite + cookie nvx_s)
require_once __DIR__ . '/lib.php';

function bp_db(): PDO {
    static $ready = false;
    $pdo = db();
    if (!$ready) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS billplz_payments (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            bill_id    TEXT    NOT NULL UNIQUE,
            user_id    INTEGER NOT NULL,
            plan_key   TEXT    NOT NULL,
            amount     INTEGER NOT NULL,
            status     TEXT    NOT NULL DEFAULT 'pending',
            created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            paid_at    TEXT
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS billplz_payments_user ON billplz_payments(user_id)');
        $ready = true;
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
    $pdo->exec('BEGIN IMMEDIATE'); // kunci tulis SQLite: callback & redirect tak boleh serentak
    try {
        $st = $pdo->prepare("SELECT * FROM billplz_payments WHERE bill_id = ?");
        $st->execute([$billId]);
        $pay = $st->fetch();
        if (!$pay || $pay['status'] === 'paid') { $pdo->exec('COMMIT'); return (bool) $pay; }

        $plan = $c['plans'][$pay['plan_key']] ?? null;
        if (!$plan) { $pdo->exec('ROLLBACK'); return false; }

        $u = user_by_id((int) $pay['user_id']);
        if (!$u) { $pdo->exec('ROLLBACK'); return false; }

        // Sambung dari tarikh tamat sedia ada jika plan sama dan masih aktif
        $start = new DateTime('today');
        if ($u['plan'] === $plan['plan'] && $u['plan_expires'] && new DateTime($u['plan_expires']) > $start) {
            $start = new DateTime($u['plan_expires']);
        }
        $start->modify('+' . (int) $plan['days'] . ' days');

        $pdo->prepare("UPDATE users SET plan = ?, plan_expires = ? WHERE id = ?")
            ->execute([$plan['plan'], $start->format('Y-m-d'), $pay['user_id']]);
        $pdo->prepare("UPDATE billplz_payments SET status = 'paid', paid_at = ? WHERE bill_id = ?")
            ->execute([now(), $billId]);
        $pdo->exec('COMMIT');
        return true;
    } catch (Throwable $e) {
        try { $pdo->exec('ROLLBACK'); } catch (Throwable $_) {}
        error_log('Billplz mark_paid: ' . $e->getMessage());
        return false;
    }
}
