<?php
/**
 * Khata (credit book) API — restaurant owner, plan feature 'khata'.
 *   GET  list[&q=]            accounts with balance
 *   GET  entries&id=          one account's statement
 *   POST save                 add / edit an account {id?, name, mobile, credit_limit, note}
 *   POST receive              payment received {id, amount, mode, note}
 *   POST charge               manual credit given (old dues) {id, amount, note}
 *   POST remind               WhatsApp reminder {id}
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
requireClient();
$tid = (int)currentTenantId();
if (!planHasFeature($tid, 'khata')) { jsonError('Khata is not included in your plan. Please upgrade.', 403); }
$action = $_GET['action'] ?? '';

function khAcc(int $tid, int $id): array {
    $a = db_one('SELECT * FROM ' . tbl('khata_accounts') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
    if (!$a) { jsonError('Account not found.', 404); }
    return $a;
}

try {
    if ($action === 'list') {
        $q = trim((string)($_GET['q'] ?? ''));
        $p = [':t' => $tid]; $w = '';
        if ($q !== '') { $w = ' AND (name LIKE :q OR mobile LIKE :q2)'; $p[':q'] = "%$q%"; $p[':q2'] = "%$q%"; }
        $rows = db_all('SELECT a.*, (SELECT MAX(created_at) FROM ' . tbl('khata_entries') . ' e WHERE e.account_id = a.id) AS last_at
                        FROM ' . tbl('khata_accounts') . ' a WHERE tenant_id = :t' . $w . ' ORDER BY balance DESC, name LIMIT 500', $p);
        $due = (float)db_val('SELECT COALESCE(SUM(balance),0) FROM ' . tbl('khata_accounts') . ' WHERE tenant_id = :t AND balance > 0', [':t' => $tid]);
        jsonSuccess('', ['accounts' => $rows, 'total_due' => round($due, 2)]);
    }
    if ($action === 'entries') {
        $a = khAcc($tid, (int)($_GET['id'] ?? 0));
        $e = db_all('SELECT e.*, o.order_no FROM ' . tbl('khata_entries') . ' e LEFT JOIN ' . tbl('orders') . ' o ON o.id = e.order_id
                     WHERE e.account_id = :a AND e.tenant_id = :t ORDER BY e.id DESC LIMIT 500', [':a' => $a['id'], ':t' => $tid]);
        jsonSuccess('', ['account' => $a, 'entries' => $e]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        $mobile = preg_replace('/\D/', '', (string)($_POST['mobile'] ?? ''));
        if ($name === '') { jsonError('Enter the customer name.'); }
        if ($mobile !== '' && strlen($mobile) < 10) { jsonError('Enter a valid mobile number.'); }
        $data = ['name' => $name, 'mobile' => $mobile ?: null, 'credit_limit' => max(0, (float)($_POST['credit_limit'] ?? 0)),
                 'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null];
        if ($mobile !== '') {
            $dup = db_val('SELECT id FROM ' . tbl('khata_accounts') . ' WHERE tenant_id = :t AND mobile = :m AND id <> :i', [':t' => $tid, ':m' => $mobile, ':i' => $id]);
            if ($dup) { jsonError('An account with this mobile already exists.'); }
        }
        if ($id) { khAcc($tid, $id); db_update('khata_accounts', $data, ['id' => $id, 'tenant_id' => $tid]); }
        else { $id = (int)db_insert('khata_accounts', $data + ['tenant_id' => $tid]); }
        jsonSuccess('Saved.', ['id' => $id]);
    }
    if ($action === 'receive' || $action === 'charge') {
        $a = khAcc($tid, (int)($_POST['id'] ?? 0));
        $amt = round((float)($_POST['amount'] ?? 0), 2);
        if ($amt <= 0) { jsonError('Enter the amount.'); }
        $mode = in_array($_POST['mode'] ?? '', ['cash', 'upi', 'card', 'bank'], true) ? $_POST['mode'] : 'cash';
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null;
        khataEntry($tid, (int)$a['id'], $action === 'receive' ? 'credit' : 'debit', $amt, null, $action === 'receive' ? $mode : null, $note);
        // A payment clears that customer's unpaid khata bills, oldest first.
        if ($action === 'receive') {
            $bal = (float)db_val('SELECT balance FROM ' . tbl('khata_accounts') . ' WHERE id = :i', [':i' => $a['id']]);
            if ($bal <= 0.009) {
                db_query('UPDATE ' . tbl('orders') . ' o JOIN ' . tbl('order_meta') . " m ON m.order_id = o.id SET o.payment_status = 'paid'
                          WHERE m.khata_id = :a AND o.tenant_id = :t AND o.payment_status = 'pending'", [':a' => $a['id'], ':t' => $tid]);
            }
        }
        jsonSuccess($action === 'receive' ? 'Payment recorded.' : 'Added to khata.', ['balance' => (float)db_val('SELECT balance FROM ' . tbl('khata_accounts') . ' WHERE id = :i', [':i' => $a['id']])]);
    }
    if ($action === 'remind') {
        $a = khAcc($tid, (int)($_POST['id'] ?? 0));
        if (!$a['mobile']) { jsonError('This customer has no mobile number.'); }
        if ((float)$a['balance'] <= 0) { jsonError('Nothing is due from this customer.'); }
        $t = currentTenant();
        $upi = (string)tset($tid, 'upi_id', '');
        $msg = "🙏 Namaste {$a['name']},\n\nA gentle reminder from *{$t['restaurant_name']}*: your pending amount is *" . money($a['balance']) . "*."
             . ($upi !== '' ? "\n\nPay by UPI: {$upi}" : '') . "\n\nThank you!";
        $sent = planHasFeature($tid, 'whatsapp') ? sendWhatsApp($a['mobile'], $msg, null, $tid, 'khata_reminder') : 0;
        jsonSuccess($sent ? 'Reminder sent on WhatsApp.' : 'Open WhatsApp to send the reminder.', ['wa_link' => waMeUrl($a['mobile'], $msg), 'sent' => (bool)$sent]);
    }
    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/khata.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
