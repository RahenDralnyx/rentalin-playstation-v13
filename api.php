<?php
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

if ($action === 'login') {
    $username = trim((string)($input['username'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $q = $pdo->prepare('SELECT user_id, username, password, role FROM users WHERE username = ? AND is_active = 1 LIMIT 1');
    $q->execute([$username]);
    $u = $q->fetch();
    if (!$u || !password_verify($password, $u['password'])) out(['error' => 'Username atau password salah.'], 401);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$u['user_id'];
    $_SESSION['username'] = $u['username'];
    $_SESSION['role'] = $u['role'];
    out(['ok' => true]);
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    out(['ok' => true]);
}

if (empty($_SESSION['user_id'])) out(['error' => 'Sesi login berakhir. Silakan login kembali.'], 401);

// v10: role dan status akun dibaca ulang dari tabel users pada setiap permintaan (owner vs kasir).
$q = $pdo->prepare('SELECT role FROM users WHERE user_id=? AND is_active=1');
$q->execute([(int)$_SESSION['user_id']]);
$role = $q->fetchColumn();
if ($role === false) {
    $_SESSION = [];
    session_destroy();
    out(['error' => 'Akun tidak aktif. Silakan login kembali.'], 401);
}
$_SESSION['role'] = $role;

function out($d, $c = 200) {
    http_response_code($c);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

function snackExpr() {
    return 'COALESCE(SUM(rs.quantity * rs.unit_price),0)';
}

// v10: helper aturan bisnis
function requireOwner() {
    if (($_SESSION['role'] ?? '') !== 'owner') out(['error' => 'Hanya owner yang dapat mengakses fitur ini.'], 403);
}

function setting(PDO $pdo, string $name, $default = null) {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach ($pdo->query('SELECT setting_name,setting_value FROM business_settings') as $s)
            $cache[$s['setting_name']] = $s['setting_value'];
    }
    return array_key_exists($name, $cache) ? $cache[$name] : $default;
}

function settingOn(PDO $pdo, string $name, bool $default = true): bool {
    $v = setting($pdo, $name);
    if ($v === null) return $default;
    return in_array(strtolower(trim((string)$v)), ['true', '1', 'yes', 'ya', 'on'], true);
}

function lateFee(PDO $pdo, float $plannedHours, int $elapsedMinutes): array {
    $over = $elapsedMinutes - (int)round($plannedHours * 60);
    $hours = $over > 0 ? (int)ceil($over / 60) : 0;
    return [$hours, round($hours * max(0, (float)setting($pdo, 'late_fee_per_hour', 0)), 2)];
}

function billing(float $base, float $percent, float $late): array {
    $b = round($base + $late, 2);
    $d = round($b * $percent / 100, 2);
    return [$b, $d, max(0, round($b - $d, 2))];
}

function syncTotals(PDO $pdo, int $rid) {
    $pdo->prepare('UPDATE rentals SET snack_total=(SELECT COALESCE(SUM(rs.subtotal),0) FROM rental_snacks rs WHERE rs.rental_id=rentals.rental_id),total_billing=rental_fee+snack_total WHERE rental_id=?')->execute([$rid]);
}

function psType(string $name): string {
    $n = strtoupper($name);
    if (strpos($n, 'VIP') !== false) return 'PS5 VIP';
    if (strpos($n, 'PS5') !== false || strpos($n, 'PS 5') !== false) return 'PS5';
    if (strpos($n, 'PS4') !== false || strpos($n, 'PS 4') !== false) return 'PS4';
    return 'Other';
}

function isDuplicate(Throwable $e) {
    return $e instanceof PDOException && (string)$e->getCode() === '23000';
}

function openingError(PDO $pdo, string $start, string $end) {
    $open = (string)setting($pdo, 'opening_time', '00:00');
    $close = (string)setting($pdo, 'closing_time', '24:00');
    if ($open === '00:00' && $close === '24:00') return null;
    $s = new DateTime($start);
    $e = new DateTime($end);
    $o = new DateTime($s->format('Y-m-d') . ' ' . $open);
    $c = $close === '24:00'
        ? (new DateTime($s->format('Y-m-d')))->modify('+1 day')
        : new DateTime($s->format('Y-m-d') . ' ' . $close);
    if ($c <= $o) $c->modify('+1 day');
    if ($s < $o || $s >= $c) return "Di luar jam operasional ($open–$close).";
    if ($e > $c) return "Durasi melewati jam tutup ($close).";
    return null;
}

function autoUpgradeTier(PDO $pdo, int $cid) {
    if (!settingOn($pdo, 'membership_enabled')) return null;
    $q = $pdo->prepare('SELECT m.member_id,t.min_total_hours FROM members m JOIN membership_tiers t ON t.tier_id=m.tier_id WHERE m.customer_id=? AND m.is_active=1 FOR UPDATE');
    $q->execute([$cid]);
    $m = $q->fetch();
    if (!$m) return null;
    $q = $pdo->prepare("SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE,start_time,end_time)),0)/60 FROM rentals WHERE customer_id=? AND rental_status='finished'");
    $q->execute([$cid]);
    $hours = (float)$q->fetchColumn();
    $q = $pdo->prepare('SELECT tier_id,tier_name,min_total_hours FROM membership_tiers WHERE min_total_hours<=? ORDER BY min_total_hours DESC LIMIT 1');
    $q->execute([$hours]);
    $t = $q->fetch();
    if ($t && (float)$t['min_total_hours'] > (float)$m['min_total_hours']) {
        $pdo->prepare('UPDATE members SET tier_id=? WHERE member_id=?')->execute([$t['tier_id'], $m['member_id']]);
        return $t['tier_name'];
    }
    return null;
}

function findCustomer(PDO $pdo, string $name) {
    $q = $pdo->prepare("SELECT c.customer_id,c.customer_name FROM customers c LEFT JOIN members m ON m.customer_id=c.customer_id AND m.is_active=1 WHERE LOWER(TRIM(c.customer_name))=LOWER(TRIM(?)) ORDER BY (m.member_id IS NOT NULL) DESC,c.customer_id DESC LIMIT 1");
    $q->execute([$name]);
    return $q->fetch();
}

try {
    switch ($action) {
        case 'users':
            requireOwner();
            $rows = $pdo->query('SELECT user_id,username FROM users ORDER BY user_id')->fetchAll();
            out(['rows' => $rows]);

        case 'create_user':
            requireOwner();
            $username = trim((string)($input['username'] ?? ''));
            $password = (string)($input['password'] ?? '');
            if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username) || strlen($password) < 6) out(['error' => 'Username 3–50 karakter (huruf/angka/._-) dan password minimal 6 karakter.'], 422);
            try {
                $q = $pdo->prepare("INSERT INTO users(username,password,full_name,role,is_active) VALUES(?,?,?,'cashier',1)");
                $q->execute([$username, password_hash($password, PASSWORD_DEFAULT), $username]);
            } catch (PDOException $e) {
                if ((string)$e->getCode() === '23000') out(['error' => 'Username sudah digunakan.'], 409);
                throw $e;
            }
            out(['ok' => true, 'user_id' => (int)$pdo->lastInsertId()]);

        case 'dashboard':
            $active = $pdo->query("SELECT r.rental_id,r.customer_id,c.customer_name,r.ps_id,p.ps_name,p.hourly_rate,r.start_time,r.planned_hours,r.rental_fee,r.base_rental_fee,r.discount_percent,r.discount_amount,TIMESTAMPDIFF(MINUTE,r.start_time,NOW()) elapsed_minutes,COALESCE((SELECT SUM(rs.quantity*rs.unit_price) FROM rental_snacks rs WHERE rs.rental_id=r.rental_id),0) snack_total,COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.rental_id=r.rental_id),0) paid FROM rentals r JOIN customers c ON c.customer_id=r.customer_id JOIN playstations p ON p.ps_id=r.ps_id WHERE r.rental_status='active' ORDER BY r.start_time")->fetchAll();
            foreach ($active as &$a) {
                [$lateHours, $late] = lateFee($pdo, (float)$a['planned_hours'], (int)$a['elapsed_minutes']);
                [$a['base_rental_fee'], $a['discount_amount'], $a['rental_fee']] = billing((float)$a['base_rental_fee'], (float)$a['discount_percent'], $late);
                $a['late_hours'] = $lateHours;
                $a['late_fee'] = $late;
            }
            unset($a);
            $today = $pdo->query("SELECT COALESCE(SUM(rental_fee),0) rental_income,COUNT(*) sessions FROM rentals WHERE rental_status='finished' AND DATE(end_time)=CURDATE()")->fetch();
            $month = $pdo->query("SELECT COALESCE(SUM(rental_fee),0) rental_income,COUNT(*) sessions FROM rentals WHERE rental_status='finished' AND YEAR(end_time)=YEAR(CURDATE()) AND MONTH(end_time)=MONTH(CURDATE())")->fetch();
            $snacks = (float)$pdo->query("SELECT COALESCE(SUM(quantity*unit_price),0) FROM rental_snacks WHERE DATE(created_at)=CURDATE()")->fetchColumn();
            $stations = $pdo->query("SELECT p.*,CASE WHEN EXISTS(SELECT 1 FROM rentals r WHERE r.ps_id=p.ps_id AND r.rental_status='active') THEN 'rented' ELSE p.status END display_status,(SELECT r.rental_id FROM rentals r WHERE r.ps_id=p.ps_id AND r.rental_status='active' LIMIT 1) rental_id FROM playstations p ORDER BY p.ps_id")->fetchAll();
            $daily = $pdo->query("SELECT DATE(end_time) label,SUM(rental_fee) total FROM rentals WHERE rental_status='finished' AND end_time>=CURDATE()-INTERVAL 6 DAY GROUP BY DATE(end_time) ORDER BY label")->fetchAll();
            $monthly = $pdo->query("SELECT DATE_FORMAT(end_time,'%Y-%m') label,SUM(rental_fee) total FROM rentals WHERE rental_status='finished' AND end_time>=DATE_SUB(CURDATE(),INTERVAL 5 MONTH) GROUP BY DATE_FORMAT(end_time,'%Y-%m') ORDER BY label")->fetchAll();
            out([
                'active' => $active,
                'today' => $today,
                'month' => $month,
                'snacks_today' => $snacks,
                'stations' => $stations,
                'daily' => $daily,
                'monthly' => $monthly
            ]);

        case 'lists':
            $members = $pdo->query("SELECT m.member_id,m.customer_id,c.customer_name AS member_name,c.phone_number AS phone,t.tier_id,t.tier_code,t.tier_name,t.discount_percent,m.is_active FROM members m JOIN customers c ON c.customer_id=m.customer_id JOIN membership_tiers t ON t.tier_id=m.tier_id WHERE m.is_active=1 ORDER BY c.customer_name")->fetchAll();
            $tiers = $pdo->query("SELECT tier_id,tier_code,tier_name,min_total_hours,discount_percent FROM membership_tiers ORDER BY min_total_hours,tier_id")->fetchAll();
            out([
                'stations' => $pdo->query("SELECT p.*,CASE WHEN EXISTS(SELECT 1 FROM rentals r WHERE r.ps_id=p.ps_id AND r.rental_status='active') THEN 'rented' ELSE p.status END status FROM playstations p ORDER BY p.ps_id")->fetchAll(),
                'products' => $pdo->query("SELECT product_id,product_name,price AS selling_price,stock,is_active,created_at FROM products WHERE is_active=1 ORDER BY product_name")->fetchAll(),
                'members' => $members,
                'tiers' => $tiers
            ]);

        case 'start':
            $name = trim($input['customer_name'] ?? '');
            $ps = (int)($input['ps_id'] ?? 0);
            $hours = (int)($input['hours'] ?? 0);
            $minutes = (int)($input['minutes'] ?? 0);
            $duration = $hours * 60 + $minutes;
            if ($name === '' || $ps < 1 || $hours < 0 || $minutes < 0 || $minutes > 59 || $duration < 1 || $duration > 1440) out(['error' => 'Nama pelanggan, unit, dan durasi 1 menit–24 jam wajib benar.'], 422);
            $pdo->beginTransaction();
            $q = $pdo->prepare("SELECT ps_id,hourly_rate,status FROM playstations WHERE ps_id=? FOR UPDATE");
            $q->execute([$ps]);
            $station = $q->fetch();
            $now = (string)$pdo->query("SELECT NOW()")->fetchColumn();
            $end = (new DateTime($now))->modify("+$duration minutes")->format('Y-m-d H:i:s');
            if ($err = openingError($pdo, $now, $end)) {
                $pdo->rollBack();
                out(['error' => $err], 422);
            }
            // v10 (BR12): tolak bila jadwal [mulai_baru, selesai_baru) tumpang tindih dengan rental lain di unit yang sama; rental active dianggap masih berjalan.
            $q = $pdo->prepare("SELECT rental_id FROM rentals WHERE ps_id=? AND rental_status<>'cancelled' AND start_time<? AND COALESCE(end_time,'9999-12-31 23:59:59')>? FOR UPDATE");
            $q->execute([$ps, $end, $now]);
            if (!$station || $station['status'] !== 'available' || $q->fetch()) {
                $pdo->rollBack();
                out(['error' => 'Unit tidak tersedia atau sedang digunakan.'], 409);
            }
            $customer = findCustomer($pdo, $name);
            if ($customer) {
                $cid = (int)$customer['customer_id'];
                $name = $customer['customer_name'];
            } else {
                $q = $pdo->prepare("INSERT INTO customers(customer_name) VALUES(?)");
                $q->execute([$name]);
                $cid = (int)$pdo->lastInsertId();
            }
            $member = false;
            if (settingOn($pdo, 'membership_enabled')) {
                $q = $pdo->prepare("SELECT m.member_id,t.tier_id,t.discount_percent FROM members m JOIN membership_tiers t ON t.tier_id=m.tier_id WHERE m.customer_id=? AND m.is_active=1 LIMIT 1");
                $q->execute([$cid]);
                $member = $q->fetch();
            }
            $discount = $member ? min(100, max(0, (float)$member['discount_percent'])) : 0;
            $base = round(($duration / 60) * (float)$station['hourly_rate'], 2);
            $discountAmount = round($base * $discount / 100, 2);
            $fee = max(0, $base - $discountAmount);
            $planned = $duration / 60;
            try {
                $q = $pdo->prepare("INSERT INTO rentals(customer_id,ps_id,membership_tier_id,start_time,planned_hours,discount_percent,discount_amount,base_rental_fee,rental_fee,snack_total,total_billing) VALUES(?,?,?,?,?,?,?,?,?,0,?)");
                $q->execute([$cid, $ps, $member ? (int)$member['tier_id'] : null, $now, $planned, $discount, $discountAmount, $base, $fee, $fee]);
            } catch (PDOException $e) {
                if (isDuplicate($e)) {
                    $pdo->rollBack();
                    out(['error' => 'Unit sudah memiliki rental dengan waktu mulai yang sama.'], 409);
                }
                throw $e;
            }
            $rid = (int)$pdo->lastInsertId();
            $pdo->commit();
            out([
                'ok' => true,
                'rental_id' => $rid,
                'is_member' => (bool)$member,
                'discount_percent' => $discount,
                'base_fee' => $base,
                'discount_amount' => $discountAmount,
                'rental_fee' => $fee
            ]);

        case 'add_station':
            $name = trim($input['ps_name'] ?? '');
            $rate = max(0, (float)($input['hourly_rate'] ?? 0));
            if ($rate <= 0) $rate = max(0, (float)setting($pdo, 'default_hourly_rate', 0));
            $type = trim((string)($input['ps_type'] ?? ''));
            if (!in_array($type, ['PS4', 'PS5', 'PS5 VIP'], true)) $type = psType($name);
            if ($name === '' || mb_strlen($name) > 30 || $rate <= 0) out(['error' => 'Nama unit (maksimal 30 karakter) dan tarif harus valid.'], 422);
            try {
                $q = $pdo->prepare("INSERT INTO playstations(ps_name,ps_type,hourly_rate,status) VALUES(?,?,?,'available')");
                $q->execute([$name, $type, $rate]);
            } catch (PDOException $e) {
                if (isDuplicate($e)) out(['error' => 'Nama unit sudah digunakan.'], 409);
                throw $e;
            }
            out(['ok' => true, 'ps_id' => (int)$pdo->lastInsertId()]);

        case 'update_station':
            $id = (int)($input['ps_id'] ?? 0);
            $name = trim($input['ps_name'] ?? '');
            $rate = max(0, (float)($input['hourly_rate'] ?? 0));
            if (!$id || $name === '' || mb_strlen($name) > 30 || $rate <= 0) out(['error' => 'Nama unit dan tarif harus valid.'], 422);
            try {
                $q = $pdo->prepare("UPDATE playstations SET ps_name=?,hourly_rate=? WHERE ps_id=?");
                $q->execute([$name, $rate, $id]);
            } catch (PDOException $e) {
                if (isDuplicate($e)) out(['error' => 'Nama unit sudah digunakan.'], 409);
                throw $e;
            }
            out(['ok' => true]);

        case 'add_snack':
            if (!settingOn($pdo, 'snack_sales_enabled')) out(['error' => 'Penjualan snack sedang dinonaktifkan.'], 403);
            $rid = (int)($input['rental_id'] ?? 0);
            $pid = (int)($input['product_id'] ?? 0);
            $qty = (int)($input['quantity'] ?? 1);
            if (!$rid || !$pid || $qty < 1) out(['error' => 'Data pesanan tidak valid.'], 422);
            $pdo->beginTransaction();
            $q = $pdo->prepare("SELECT price,stock FROM products WHERE product_id=? AND is_active=1 FOR UPDATE");
            $q->execute([$pid]);
            $p = $q->fetch();
            $q = $pdo->prepare("SELECT rental_status FROM rentals WHERE rental_id=? FOR UPDATE");
            $q->execute([$rid]);
            if (!$p || $q->fetchColumn() !== 'active') {
                $pdo->rollBack();
                out(['error' => 'Produk atau rental tidak valid.'], 404);
            }
            if ((int)$p['stock'] < $qty) {
                $pdo->rollBack();
                out(['error' => 'Stok produk tidak mencukupi.'], 409);
            }
            // v10: subtotal (NOT NULL) diisi; bila produk sudah ada di rental (BR2) qty ditambah, unit_price lama dipertahankan (BR7), subtotal dihitung ulang.
            $q = $pdo->prepare("INSERT INTO rental_snacks(rental_id,product_id,quantity,unit_price,subtotal) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity),subtotal=quantity*unit_price");
            $q->execute([$rid, $pid, $qty, $p['price'], round($qty * (float)$p['price'], 2)]);
            $pdo->prepare("UPDATE products SET stock=stock-? WHERE product_id=?")->execute([$qty, $pid]);
            syncTotals($pdo, $rid);
            $pdo->commit();
            out(['ok' => true]);

        case 'finish':
            $rid = (int)($input['rental_id'] ?? 0);
            $received = max(0, (float)($input['received'] ?? 0));
            $pdo->beginTransaction();
            $q = $pdo->prepare("SELECT r.*,NOW() now_time,TIMESTAMPDIFF(MINUTE,r.start_time,NOW()) elapsed_minutes FROM rentals r WHERE r.rental_id=? AND r.rental_status='active' FOR UPDATE");
            $q->execute([$rid]);
            $r = $q->fetch();
            if (!$r) {
                $pdo->rollBack();
                out(['error' => 'Rental tidak ditemukan atau sudah selesai.'], 404);
            }
            $q = $pdo->prepare("SELECT COALESCE(SUM(quantity*unit_price),0) FROM rental_snacks WHERE rental_id=?");
            $q->execute([$rid]);
            $snack = (float)$q->fetchColumn();
            // v10: tagihan dihitung ulang saat selesai; denda keterlambatan (late_fee_per_hour per jam yang dimulai melewati jam rencana) masuk ke base_rental_fee lalu diskon diterapkan.
            [$lateHours, $late] = lateFee($pdo, (float)$r['planned_hours'], (int)$r['elapsed_minutes']);
            [$base, $discountAmount, $fee] = billing((float)$r['base_rental_fee'], (float)$r['discount_percent'], $late);
            $total = round($fee + $snack, 2);
            $q = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE rental_id=?");
            $q->execute([$rid]);
            $already = (float)$q->fetchColumn();
            $due = max(0, round($total - $already, 2));
            $pay = min($received, $due);
            $change = max(0, round($received - $due, 2));
            if ($pay > 0) $pdo->prepare("INSERT INTO payments(rental_id,amount,payment_type,note) VALUES(?,?,'settlement','Pembayaran saat rental selesai')")->execute([$rid, $pay]);
            $note = (string)($r['note'] ?? '');
            if ($late > 0) $note = trim($note . ($note !== '' ? "\n" : '') . "Denda keterlambatan {$lateHours} jam: Rp" . number_format($late, 0, ',', '.'));
            $pdo->prepare("UPDATE rentals SET rental_status='finished',end_time=?,base_rental_fee=?,discount_amount=?,rental_fee=?,snack_total=?,total_billing=?,note=? WHERE rental_id=?")->execute([$r['now_time'], $base, $discountAmount, $fee, $snack, $total, $note === '' ? null : $note, $rid]);
            $upgraded = autoUpgradeTier($pdo, (int)$r['customer_id']);
            $pdo->commit();
            out([
                'ok' => true,
                'total' => $total,
                'late_fee' => $late,
                'previous_paid' => $already,
                'paid_now' => $pay,
                'change' => $change,
                'remaining' => max(0, round($due - $pay, 2)),
                'tier_upgraded' => $upgraded
            ]);

        case 'add_payment':
            $rid = (int)($input['rental_id'] ?? 0);
            $amount = max(0, (float)($input['amount'] ?? 0));
            $type = $input['payment_type'] ?? 'down_payment';
            if (!$rid || $amount <= 0 || !in_array($type, ['down_payment', 'settlement', 'snack', 'other'], true)) out(['error' => 'Pembayaran tidak valid.'], 422);
            $q = $pdo->prepare("SELECT rental_status FROM rentals WHERE rental_id=?");
            $q->execute([$rid]);
            $st = $q->fetchColumn();
            if ($st === false || $st === 'cancelled') out(['error' => 'Rental tidak ditemukan atau dibatalkan.'], 404);
            $pdo->prepare("INSERT INTO payments(rental_id,amount,payment_type,note) VALUES(?,?,?,?)")->execute([$rid, $amount, $type, trim((string)($input['note'] ?? '')) ?: null]);
            out(['ok' => true]);

        case 'history':
            $from = $_GET['from'] ?? date('Y-m-01');
            $to = $_GET['to'] ?? date('Y-m-d');
            $q = $pdo->prepare("SELECT r.rental_id,c.customer_name,p.ps_name,r.start_time,r.end_time,ROUND(r.planned_hours*60) planned_minutes,r.rental_fee,r.base_rental_fee,r.discount_percent,r.discount_amount,CASE WHEN r.membership_tier_id IS NULL THEN NULL ELSE c.customer_name END member_name,(SELECT COALESCE(SUM(rs.quantity*rs.unit_price),0) FROM rental_snacks rs WHERE rs.rental_id=r.rental_id) snack_total,(SELECT COALESCE(SUM(pay.amount),0) FROM payments pay WHERE pay.rental_id=r.rental_id) paid FROM rentals r JOIN customers c ON c.customer_id=r.customer_id JOIN playstations p ON p.ps_id=r.ps_id WHERE r.rental_status='finished' AND DATE(r.end_time) BETWEEN ? AND ? ORDER BY r.end_time DESC");
            $q->execute([$from, $to]);
            out(['rows' => $q->fetchAll(), 'from' => $from, 'to' => $to]);

        case 'add_member':
            $name = trim($input['member_name'] ?? '');
            $phone = trim($input['phone'] ?? '');
            $tierCode = strtoupper(trim($input['tier_code'] ?? 'BRZ'));
            if ($name === '') out(['error' => 'Nama member wajib diisi.'], 422);
            $pdo->beginTransaction();
            $q = $pdo->prepare("SELECT tier_id FROM membership_tiers WHERE tier_code=? LIMIT 1");
            $q->execute([$tierCode]);
            $tierId = (int)$q->fetchColumn();
            if (!$tierId) {
                $pdo->rollBack();
                out(['error' => 'Tier member tidak valid.'], 422);
            }
            $found = findCustomer($pdo, $name);
            $cid = $found ? (int)$found['customer_id'] : 0;
            if (!$cid) {
                $q = $pdo->prepare("INSERT INTO customers(customer_name,phone_number) VALUES(?,?)");
                $q->execute([$name, $phone ?: null]);
                $cid = (int)$pdo->lastInsertId();
            } else {
                $pdo->prepare("UPDATE customers SET phone_number=COALESCE(?,phone_number) WHERE customer_id=?")->execute([$phone ?: null, $cid]);
            }
            $q = $pdo->prepare("INSERT INTO members(customer_id,tier_id,is_active) VALUES(?,?,1) ON DUPLICATE KEY UPDATE tier_id=VALUES(tier_id),is_active=1");
            $q->execute([$cid, $tierId]);
            $pdo->commit();
            out(['ok' => true]);

        case 'update_member_tier':
            $memberId = (int)($input['member_id'] ?? 0);
            $tierCode = strtoupper(trim($input['tier_code'] ?? ''));
            $q = $pdo->prepare("SELECT tier_id FROM membership_tiers WHERE tier_code=? LIMIT 1");
            $q->execute([$tierCode]);
            $tierId = (int)$q->fetchColumn();
            if (!$memberId || !$tierId) out(['error' => 'Member atau tier tidak valid.'], 422);
            $q = $pdo->prepare("UPDATE members SET tier_id=? WHERE member_id=? AND is_active=1");
            $q->execute([$tierId, $memberId]);
            out(['ok' => true]);

        case 'update_product':
            $id = (int)($input['product_id'] ?? 0);
            $name = trim($input['product_name'] ?? '');
            $price = max(0, (float)($input['selling_price'] ?? 0));
            $stock = (int)($input['stock'] ?? -1);
            if (!$id || $name === '' || $price <= 0 || $stock < 0) out(['error' => 'Nama, harga, dan stok harus valid.'], 422);
            try {
                $q = $pdo->prepare("UPDATE products SET product_name=?,price=?,stock=? WHERE product_id=?");
                $q->execute([$name, $price, $stock, $id]);
            } catch (PDOException $e) {
                if (isDuplicate($e)) out(['error' => 'Nama produk sudah digunakan.'], 409);
                throw $e;
            }
            out(['ok' => true]);

        case 'report':
            requireOwner();
            $from = $_GET['from'] ?? date('Y-m-01');
            $to = $_GET['to'] ?? date('Y-m-t');
            $q = $pdo->prepare("SELECT COALESCE(SUM(rental_fee),0) rental_income,COUNT(*) sessions FROM rentals WHERE rental_status='finished' AND DATE(end_time) BETWEEN ? AND ?");
            $q->execute([$from, $to]);
            $rent = $q->fetch();
            $q = $pdo->prepare("SELECT COALESCE(SUM(quantity*unit_price),0) FROM rental_snacks WHERE DATE(created_at) BETWEEN ? AND ?");
            $q->execute([$from, $to]);
            $snacks = (float)$q->fetchColumn();
            $q = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE DATE(expense_date) BETWEEN ? AND ?");
            $q->execute([$from, $to]);
            $expense = (float)$q->fetchColumn();
            $capital = (float)(setting($pdo, 'initial_capital') ?: 0);
            $q = $pdo->prepare("SELECT expense_id,expense_date,expense_name AS description,amount,note AS category FROM expenses WHERE DATE(expense_date) BETWEEN ? AND ? ORDER BY expense_date DESC");
            $q->execute([$from, $to]);
            out([
                'from' => $from,
                'to' => $to,
                'rental_income' => (float)$rent['rental_income'],
                'sessions' => (int)$rent['sessions'],
                'snack_income' => $snacks,
                'expenses' => $expense,
                'initial_capital' => $capital,
                'net_profit' => (float)$rent['rental_income'] + $snacks - $expense,
                'cash_after_capital' => $capital + (float)$rent['rental_income'] + $snacks - $expense,
                'expense_rows' => $q->fetchAll()
            ]);

        case 'add_expense':
            requireOwner();
            $date = $input['expense_date'] ?? date('Y-m-d');
            $desc = trim($input['description'] ?? '');
            $amount = max(0, (float)($input['amount'] ?? 0));
            $category = trim($input['category'] ?? 'Operasional');
            if ($desc === '' || $amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) out(['error' => 'Tanggal, keterangan, dan nominal wajib diisi.'], 422);
            // v10: pengeluaran dicatat atas nama user yang sedang login (relasi USER mencatat EXPENSE).
            $uid = (int)$_SESSION['user_id'];
            $q = $pdo->prepare("INSERT INTO expenses(user_id,expense_name,amount,expense_date,note) VALUES(?,?,?,?,?)");
            $q->execute([$uid, $desc, $amount, $date, $category]);
            out(['ok' => true]);

        case 'add_product':
            $name = trim($input['product_name'] ?? '');
            $price = max(0, (float)($input['selling_price'] ?? 0));
            $stock = (int)($input['stock'] ?? 0);
            if ($name === '' || $price <= 0 || $stock < 0) out(['error' => 'Data produk tidak valid.'], 422);
            $q = $pdo->prepare("INSERT INTO products(product_name,price,stock) VALUES(?,?,?) ON DUPLICATE KEY UPDATE price=VALUES(price),stock=VALUES(stock),is_active=1");
            $q->execute([$name, $price, $stock]);
            out(['ok' => true]);

        default:
            out(['error' => 'Aksi tidak dikenal.'], 404);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    out(['error' => 'Terjadi kesalahan server/database: ' . $e->getMessage()], 500);
}
