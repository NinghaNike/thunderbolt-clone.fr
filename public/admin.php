<?php
session_start();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config/mail.php';


// Text shown to the customer in the first timeline entry
const SHIPMENT_CONFIRMED_TEXT = 'Expédition confirmée';

// Your public website address (used in the links inside the emails you send to customers)
const SITE_URL = 'https://thunderboltcarriers.com';

// ---------- Logout ----------
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// ---------- Protect the page ----------
if (!isset($_SESSION['admin']) || $_SESSION['admin'] !== true) {
    header('Location: login.php');
    exit;
}

// ---------- CSRF token ----------
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// French display labels for status values (DB values remain in English)
function status_label($s) {
    $map = [
        'New'            => 'Nouveau',
        'Quoted'         => 'Devisé',
        'Accepted'       => 'Accepté',
        'Rejected'       => 'Refusé',
        'Pending'        => 'En attente',
        'In Transit'     => 'En transit',
        'Out for Delivery'=> 'En cours de livraison',
        'Delivered'      => 'Livré'
    ];
    return $map[$s] ?? $s;
}

// Builds a link that opens YOUR email app with the message already written
function mailto_link($to, $subject, $body) {
    return 'mailto:' . rawurlencode($to) . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($body);
}

function flash($type, $text, $tab = 'quotes', $q = 0) {
    $_SESSION['flash'] = ['type' => $type, 'text' => $text];
    header('Location: admin.php?tab=' . $tab . ($q ? '&q=' . (int)$q : ''));
    exit;
}

// Next automatic tracking number: TB-2026-0001, TB-2026-0002 ...
function next_tracking($conn) {
    $prefix = 'TB-' . date('Y') . '-';
    $like   = $prefix . '%';
    $stmt = $conn->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(tracking_number, '-', -1) AS UNSIGNED)) FROM consignments WHERE tracking_number LIKE ?");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $stmt->bind_result($max);
    $stmt->fetch();
    $stmt->close();
    return $prefix . str_pad((string)((int)$max + 1), 4, '0', STR_PAD_LEFT);
}

// ---------- Handle forms ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    $qid = (int)($_POST['quote_id'] ?? 0);
    $isQuoteAct = in_array($act, ['send_quote', 'reject_quote', 'confirm_shipment'], true);
    $backTab = $isQuoteAct ? 'quotes' : 'ships';

    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        flash('error', 'Session expirée. Veuillez réessayer.', $backTab, $qid);
    }

    try {
        // ===== Quotes =====
        if ($isQuoteAct) {
            $stmt = $conn->prepare("SELECT * FROM quotes WHERE id = ?");
            $stmt->bind_param("i", $qid);
            $stmt->execute();
            $quote = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$quote) flash('error', 'Devis introuvable.', 'quotes');
            if ($quote['consignment_tracking']) flash('error', 'Ce devis est déjà devenu une expédition et est verrouillé.', 'quotes', $qid);

            // --- NEW: handle "Close without quoting" ---
            if ($act === 'reject_quote') {
                $st = $conn->prepare("UPDATE quotes SET status = 'Rejected' WHERE id = ?");
                $st->bind_param("i", $qid);
                $st->execute();
                $st->close();
                flash('success', "Demande de devis {$quote['quote_ref']} clôturée.", 'quotes', $qid);
            }

            if ($act === 'send_quote') {

    $price = trim($_POST['quoted_price'] ?? '');
    $note  = trim($_POST['admin_note'] ?? '');

    if ($price === '') {
        flash('error', 'Saisissez le prix du devis.', 'quotes', $qid);
    }

    // Save the quotation in the database.
    $st = $conn->prepare("
        UPDATE quotes
        SET quoted_price = ?, admin_note = ?, status = 'Quoted'
        WHERE id = ?
    ");

    $st->bind_param("ssi", $price, $note, $qid);
    $st->execute();
    $st->close();

    // Update the quotation data for the email.
    $quote['quoted_price'] = $price;
    $quote['admin_note'] = $note;

    // Send the quotation response to the customer.
    try {

        sendQuoteResponseEmail($quote, $price, $note);

        flash(
            'success',
            "Devis {$quote['quote_ref']} enregistré et envoyé par email avec succès.",
            'quotes',
            $qid
        );

    }  catch (Throwable $e) {

    error_log("Quote response email error: " . $e->getMessage());

    flash(
        'error',
        "Devis {$quote['quote_ref']} enregistré, mais l'email a échoué. Raison : " . $e->getMessage(),
        'quotes',
        $qid
    );
}
}


            if ($act === 'confirm_shipment') {
                if ($quote['status'] !== 'Accepted') flash('error', 'Seul un devis accepté peut devenir une expédition.', 'quotes', $qid);
                $receiver = trim($_POST['receiver_name'] ?? '');
                $eta      = trim($_POST['eta'] ?? '') ?: null;
                $custom   = strtoupper(trim($_POST['tracking'] ?? ''));
                if ($receiver === '') flash('error', 'Saisissez le nom du destinataire.', 'quotes', $qid);

                $conn->begin_transaction();
                $tracking = '';
                for ($i = 0; $i < 5; $i++) {
                    $tracking = $custom !== '' ? $custom : next_tracking($conn);
                    try {
                        $ins = $conn->prepare("INSERT INTO consignments (tracking_number, sender_name, receiver_name, origin, destination, weight, estimated_delivery) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $ins->bind_param("sssssss", $tracking, $quote['customer_name'], $receiver, $quote['origin_city'], $quote['destination_city'], $quote['weight'], $eta);
                        $ins->execute();
                        break;
                    } catch (mysqli_sql_exception $ex) {
                        if ($ex->getCode() !== 1062) throw $ex;
                        if ($custom !== '') { $conn->rollback(); flash('error', "Le numéro de suivi $custom existe déjà.", 'quotes', $qid); }
                        $tracking = '';
                    }
                }
                if ($tracking === '') { $conn->rollback(); flash('error', 'Impossible de générer un numéro de suivi. Veuillez réessayer.', 'quotes', $qid); }

                $text = SHIPMENT_CONFIRMED_TEXT;
                $up = $conn->prepare("INSERT INTO consignment_updates (tracking_number, status_text, location) VALUES (?, ?, ?)");
                $up->bind_param("sss", $tracking, $text, $quote['origin_city']);
                $up->execute();

              $lk = $conn->prepare("UPDATE quotes SET consignment_tracking = ? WHERE id = ?");
$lk->bind_param("si", $tracking, $qid);
$lk->execute();
$lk->close();

// Save the shipment permanently.
$conn->commit();

// Prepare customer and shipment information for the email.
$consignment = [
    'customer_name'  => $quote['customer_name'],
    'email'          => $quote['email'],
    'quote_ref'      => $quote['quote_ref'],
    'tracking_number'=> $tracking,
    'origin'         => $quote['origin_city'],
    'destination'    => $quote['destination_city']
];

// Send tracking confirmation email.
try {

    sendShipmentConfirmationEmail($consignment);

    flash(
        'success',
        "Expédition confirmée ! Numéro de suivi : $tracking. Email client envoyé avec succès.",
        'quotes',
        $qid
    );

} catch (Throwable $e) {

    error_log("Shipment confirmation email error: " . $e->getMessage());

    flash(
        'error',
        "Expédition confirmée avec le numéro de suivi $tracking, mais l'email client n'a pas pu être envoyé.",
        'quotes',
        $qid
    );
}
        }

        // ===== Manual consignment (walk-in customers) =====
        if ($act === 'create_consignment') {
            $tracking = strtoupper(trim($_POST['tracking_number'] ?? ''));
            $sender   = trim($_POST['sender_name'] ?? '');
            $receiver = trim($_POST['receiver_name'] ?? '');
            $origin   = trim($_POST['origin'] ?? '');
            $dest     = trim($_POST['destination'] ?? '');
            $weight   = trim($_POST['weight'] ?? '');
            $eta      = trim($_POST['eta'] ?? '') ?: null;
            if ($sender === '' || $receiver === '') flash('error', "L'expéditeur et le destinataire sont obligatoires.", 'ships');
            if ($tracking === '') $tracking = next_tracking($conn);
            try {
                $stmt = $conn->prepare("INSERT INTO consignments (tracking_number, sender_name, receiver_name, origin, destination, weight, estimated_delivery) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssssss", $tracking, $sender, $receiver, $origin, $dest, $weight, $eta);
                $stmt->execute();
            } catch (mysqli_sql_exception $ex) {
                flash('error', $ex->getCode() === 1062 ? "Le numéro de suivi $tracking existe déjà." : "Impossible d'enregistrer l'expédition.", 'ships');
            }
            flash('success', "Expédition $tracking créée.", 'ships');
        }

        // ===== Status update =====
        if ($act === 'add_update') {
            $tracking   = strtoupper(trim($_POST['update_tracking'] ?? ''));
            $new_status = trim($_POST['new_status'] ?? '');
            $new_loc    = trim($_POST['new_location'] ?? '');
            $new_text   = trim($_POST['new_text'] ?? '');
            $allowed    = ['Pending', 'In Transit', 'Out for Delivery', 'Delivered'];
            if ($tracking === '' || $new_text === '' || !in_array($new_status, $allowed, true)) {
                flash('error', 'Choisissez une expédition et décrivez la mise à jour.', 'ships');
            }
            $check = $conn->prepare("SELECT id FROM consignments WHERE tracking_number = ?");
            $check->bind_param("s", $tracking);
            $check->execute();
            $check->store_result();
            if ($check->num_rows === 0) flash('error', 'Numéro de suivi introuvable.', 'ships');
            $check->close();

            $up1 = $conn->prepare("UPDATE consignments SET status = ? WHERE tracking_number = ?");
            $up1->bind_param("ss", $new_status, $tracking);
            $up1->execute();
            $up2 = $conn->prepare("INSERT INTO consignment_updates (tracking_number, status_text, location) VALUES (?, ?, ?)");
            $up2->bind_param("sss", $tracking, $new_text, $new_loc);
            $up2->execute();
            flash('success', "$tracking est maintenant : " . status_label($new_status) . ".", 'ships');
            }
        }
    }
     catch (Throwable $t) {
        try { $conn->rollback(); } catch (Throwable $ignore) {}
        flash('error', "Une erreur est survenue. Rien n'a été modifié.", $backTab, $qid);
    }
}

// ---------- Flash + current view ----------
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$tab = in_array($_GET['tab'] ?? '', ['quotes', 'ships'], true) ? $_GET['tab'] : 'quotes';
$qSel = (int)($_GET['q'] ?? 0);
$filter = $_GET['status'] ?? '';
$quoteStatuses = ['New', 'Quoted', 'Accepted', 'Rejected'];
if (!in_array($filter, $quoteStatuses, true)) $filter = '';

// ---------- Shipment stats ----------
$stats = ['total' => 0, 'Pending' => 0, 'In Transit' => 0, 'Out for Delivery' => 0, 'Delivered' => 0];
$res = $conn->query("SELECT status, COUNT(*) AS c FROM consignments GROUP BY status");
while ($row = $res->fetch_assoc()) {
    $stats['total'] += (int)$row['c'];
    if (isset($stats[$row['status']])) $stats[$row['status']] = (int)$row['c'];
}
$active = $stats['In Transit'] + $stats['Out for Delivery'];
$list = $conn->query("SELECT tracking_number, receiver_name, destination, status, estimated_delivery FROM consignments ORDER BY id DESC LIMIT 12");

// ---------- Quote stats + data ----------
$quotesOk = true;
$qStats = ['New' => 0, 'Quoted' => 0, 'Accepted' => 0, 'Rejected' => 0];
$quotes = null; $quote = null;
try {
    $res = $conn->query("SELECT status, COUNT(*) AS c FROM quotes GROUP BY status");
    while ($row = $res->fetch_assoc()) { if (isset($qStats[$row['status']])) $qStats[$row['status']] = (int)$row['c']; }

    if ($qSel) {
        $st = $conn->prepare("SELECT * FROM quotes WHERE id = ?");
        $st->bind_param("i", $qSel);
        $st->execute();
        $quote = $st->get_result()->fetch_assoc();
        $st->close();
    }
    if ($filter !== '') {
        $st = $conn->prepare("SELECT * FROM quotes WHERE status = ? ORDER BY id DESC LIMIT 50");
        $st->bind_param("s", $filter);
        $st->execute();
        $quotes = $st->get_result();
    } else {
        $quotes = $conn->query("SELECT * FROM quotes ORDER BY FIELD(status,'New','Quoted','Accepted','Rejected'), id DESC LIMIT 50");
    }
} catch (Throwable $t) {
    $quotesOk = false;
}

function badge($s) {
    $map = ['Pending' => 'b-pending', 'In Transit' => 'b-transit', 'Out for Delivery' => 'b-out', 'Delivered' => 'b-done',
            'New' => 'b-pending', 'Quoted' => 'b-transit', 'Accepted' => 'b-done', 'Rejected' => 'b-rejected'];
    return $map[$s] ?? 'b-pending';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administration - Thunderbolt Carriers</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root { --primary:#FFCC00; --cream:#FFFCEE; --dark:#0a0a0a; --body:#484848; --muted:#888888; --line:#eeeeee; --bg:#f4f6f9; }
        * { box-sizing: border-box; }
        body { font-family:'DM Sans',sans-serif; background:var(--bg); margin:0; color:var(--body); font-size:15px; line-height:1.5; }
        h1,h2,h3 { font-family:'Outfit',sans-serif; color:#000; margin:0; }
        a { color:inherit; }

        #preloader { position:fixed; inset:0; background:#fff; display:flex; align-items:center; justify-content:center; z-index:999999; transition:opacity .35s ease, visibility .35s ease; }
        #preloader.loaded { opacity:0; visibility:hidden; }

        .topbar { background:var(--dark); border-bottom:3px solid var(--primary); }
        .topbar-inner { max-width:1150px; margin:0 auto; padding:16px 20px; display:flex; align-items:center; justify-content:space-between; }
        .brand { display:flex; align-items:center; gap:12px; color:#fff; font-family:'Outfit',sans-serif; font-size:20px; font-weight:600; }
        .brand-icon { width:40px; height:40px; border-radius:50%; background:var(--primary); color:#000; display:grid; place-items:center; font-size:17px; }
        .logout { color:#fff; text-decoration:none; font-weight:600; font-size:14px; display:flex; align-items:center; gap:8px; padding:9px 16px; border:1px solid rgba(255,255,255,.25); border-radius:30px; transition:.3s; }
        .logout:hover { background:var(--primary); border-color:var(--primary); color:#000; }

        .wrap { max-width:1150px; margin:0 auto; padding:30px 20px 60px; }

        .stats { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:26px; }
        .stat { background:#fff; border-radius:14px; padding:20px 22px; display:flex; align-items:center; gap:16px; border:1px solid var(--line); }
        .stat-icon { width:46px; height:46px; border-radius:12px; background:var(--cream); color:#000; display:grid; place-items:center; font-size:18px; flex-shrink:0; }
        .stat-icon.dark { background:var(--dark); color:var(--primary); }
        .stat b { display:block; font-family:'Outfit',sans-serif; font-size:28px; line-height:1.1; color:#000; }
        .stat span { font-size:13px; color:var(--muted); }

        .main-tabs { display:flex; gap:8px; margin-bottom:22px; }
        .main-tabs .tab { flex:0 0 auto; padding:12px 22px; background:#fff; border:1px solid var(--line); }
        .main-tabs .tab.on { background:var(--primary); border-color:var(--primary); }
        .count { background:#000; color:var(--primary); border-radius:30px; font-size:12px; padding:1px 9px; margin-left:4px; }

        .grid { display:grid; grid-template-columns:400px 1fr; gap:24px; align-items:start; }
        .panel { background:#fff; border-radius:14px; border:1px solid var(--line); overflow:hidden; margin-bottom:24px; }
        .panel-head { padding:20px 24px 0; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .panel-head h2 { font-size:19px; }
        .panel-body { padding:20px 24px 26px; }

        .tabs { display:flex; gap:6px; padding:8px; background:var(--cream); }
        .tab { flex:1; border:none; background:transparent; padding:11px 10px; border-radius:10px; font:600 14px 'DM Sans',sans-serif; color:var(--body); cursor:pointer; transition:.25s; display:flex; align-items:center; justify-content:center; gap:8px; }
        .tab.on { background:var(--primary); color:#000; }
        .tab:not(.on):hover { background:rgba(255,204,0,.25); }
        .pane { display:none; }
        .pane.on { display:block; }

        label { display:block; font-weight:600; font-size:13px; color:#333; margin-bottom:6px; }
        input, select, textarea { width:100%; padding:11px 13px; border:1px solid #ddd; border-radius:8px; font:400 14px 'DM Sans',sans-serif; margin-bottom:15px; background:#fff; color:#222; transition:border-color .2s, box-shadow .2s; }
        input::placeholder, textarea::placeholder { color:var(--muted); }
        input:focus, select:focus, textarea:focus { outline:none; border-color:var(--primary); box-shadow:0 0 0 3px rgba(255,204,0,.25); }
        textarea { resize:vertical; min-height:70px; }
        .row2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
        .btn { width:100%; padding:14px; border:1px solid #000; background:#000; color:#fff; border-radius:40px; font:700 15px 'DM Sans',sans-serif; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:10px; transition:.3s; text-decoration:none; }
        .btn:hover { background:var(--primary); color:#000; border-color:var(--primary); }
        .btn.light { background:#fff; color:#000; border-color:#ddd; }
        .btn.light:hover { background:var(--primary); border-color:var(--primary); }
        .btn.danger { background:#fff; color:#b00020; border-color:#f0b4bd; }
        .btn.danger:hover { background:#b00020; color:#fff; border-color:#b00020; }
        .btn-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; }

        .alert { padding:12px 16px; border-radius:10px; margin-bottom:20px; font-size:14px; display:flex; gap:10px; align-items:center; }
        .alert-success { background:#d1e7dd; color:#0f5132; border-left:4px solid #0f5132; }
        .alert-error { background:#ffe0e0; color:#b00020; border-left:4px solid #b00020; }

        .table-scroll { overflow-x:auto; }
        table { width:100%; border-collapse:collapse; }
        th { text-align:left; font-size:12px; font-weight:600; color:var(--muted); padding:12px 24px; border-bottom:1px solid var(--line); white-space:nowrap; }
        td { padding:14px 24px; border-bottom:1px solid var(--line); font-size:14px; white-space:nowrap; }
        tr:last-child td { border-bottom:none; }
        tbody tr:hover { background:var(--cream); }
        .trk { font-weight:700; color:#000; }
        .sub { display:block; font-size:12px; color:var(--muted); }
        .badge { display:inline-block; padding:4px 12px; border-radius:30px; font-size:12px; font-weight:700; }
        .b-pending { background:#FFF3CD; color:#856404; }
        .b-transit { background:#CFE2FF; color:#084298; }
        .b-out { background:#FFE0B2; color:#B35C00; }
        .b-done { background:#D1E7DD; color:#0F5132; }
        .b-rejected { background:#FFE0E0; color:#B00020; }
        .pick { border:1px solid #ddd; background:#fff; border-radius:30px; padding:6px 14px; font:600 12px 'DM Sans',sans-serif; cursor:pointer; transition:.25s; text-decoration:none; color:#000; display:inline-block; }
        .pick:hover { background:var(--primary); border-color:var(--primary); }
        .empty { padding:50px 24px; text-align:center; color:var(--muted); }
        .empty i { font-size:30px; color:var(--primary); display:block; margin-bottom:10px; }

        .filter { width:auto; margin:0; padding:8px 12px; }
        .detail { display:grid; grid-template-columns:repeat(3,1fr); gap:18px; margin-bottom:24px; }
        .detail span { display:block; font-size:12px; color:var(--muted); }
        .detail b { display:block; font-weight:600; color:#000; word-break:break-word; }
        .detail a { color:#000; }
        .box { border:1px solid var(--line); border-radius:12px; padding:18px 20px; background:var(--cream); margin-bottom:16px; }
        .box h3 { font-size:16px; margin-bottom:14px; }
        .ok-box { background:#D1E7DD; color:#0f5132; border-color:#b8dcc8; }
        .ok-box a { font-weight:700; }
        .back { font-size:14px; font-weight:600; text-decoration:none; color:var(--body); background:none; border:none; cursor:pointer; padding:0; }
        .back:hover { color:#000; }

        @media (max-width:1000px) { .grid { grid-template-columns:1fr; } .stats { grid-template-columns:repeat(2,1fr); } .detail { grid-template-columns:1fr 1fr; } }
        @media (max-width:520px) { .stats { grid-template-columns:1fr; } .row2, .btn-row, .detail { grid-template-columns:1fr; } .brand span { font-size:17px; } }
        @media (prefers-reduced-motion: reduce) { * { transition:none !important; } }
    </style>
</head>
<body>

<div id="preloader"><img width="200" height="200" src="https://thunderboltcarriers.com/wp-content/uploads/2024/12/preloader.gif" alt="Chargement..."></div>

<header class="topbar">
    <div class="topbar-inner">
        <div class="brand"><div class="brand-icon"><i class="fa-solid fa-bolt"></i></div><span>Thunderbolt Admin</span></div>
        <a class="logout" href="admin.php?logout=1"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
    </div>
</header>

<main class="wrap">

    <section class="stats">
        <div class="stat"><div class="stat-icon dark"><i class="fa-solid fa-inbox"></i></div><div><b><?= $qStats['New'] ?></b><span>Nouvelles demandes de devis</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-file-invoice-dollar"></i></div><div><b><?= $qStats['Quoted'] ?></b><span>En attente du client</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-truck-fast"></i></div><div><b><?= $active ?></b><span>Expéditions en cours</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div><div><b><?= $stats['Delivered'] ?></b><span>Livrées</span></div></div>
    </section>

    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
            <?= e($flash['text']) ?>
        </div>
    <?php endif; ?>

    <div class="main-tabs">
        <button type="button" class="tab <?= $tab === 'quotes' ? 'on' : '' ?>" data-group="main" data-tab="quotes"><i class="fa-solid fa-file-invoice-dollar"></i> Devis <?php if ($qStats['New']): ?><span class="count"><?= $qStats['New'] ?></span><?php endif; ?></button>
        <button type="button" class="tab <?= $tab === 'ships' ? 'on' : '' ?>" data-group="main" data-tab="ships"><i class="fa-solid fa-boxes-stacked"></i> Expéditions</button>
    </div>

    <!-- ===================== QUOTES ===================== -->
    <div class="pane <?= $tab === 'quotes' ? 'on' : '' ?>" data-group="main" data-pane="quotes">

    <?php if (!$quotesOk): ?>
        <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> La table <b>quotes</b> est manquante. Exécutez d'abord le SQL des devis dans phpMyAdmin.</div>

    <?php elseif ($qSel && $quote): ?>
        <?php $locked = (bool)$quote['consignment_tracking']; $qs = $quote['status']; ?>
        <section class="panel">
            <div class="panel-head">
                <h2><?= e($quote['quote_ref']) ?> <span class="badge <?= badge($qs) ?>" style="margin-left:8px;"><?= e(status_label($qs)) ?></span></h2>
                <button type="button" class="back" onclick="history.back()"><i class="fa-solid fa-arrow-left"></i> Retour</button>
            </div>
            <div class="panel-body">

                <div class="detail">
                    <div><span>Client</span><b><?= e($quote['customer_name']) ?></b></div>
                    <div><span>Email</span><b><a href="mailto:<?= e($quote['email']) ?>"><?= e($quote['email']) ?></a></b></div>
                    <div><span>Téléphone</span><b><a href="tel:<?= e($quote['phone']) ?>"><?= e($quote['phone'] ?: '—') ?></a></b></div>
                    <div><span>Type de fret</span><b><?= e($quote['freight_type'] ?: '—') ?></b></div>
                    <div><span>De</span><b><?= e($quote['origin_city'] ?: '—') ?></b></div>
                    <div><span>À</span><b><?= e($quote['destination_city'] ?: '—') ?></b></div>
                    <div><span>Incoterm</span><b><?= e($quote['incoterm'] ?: '—') ?></b></div>
                    <div><span>Hauteur / Poids</span><b><?= e($quote['height'] ?: '—') ?> / <?= e($quote['weight'] ?: '—') ?></b></div>
                    <div><span>Options</span><b><?= e($quote['options'] ?: '—') ?></b></div>
                    <div><span>Demandé le</span><b><?= e(date('d/m/Y H:i', strtotime($quote['created_at']))) ?></b></div>
                    <div><span>Prix du devis</span><b><?= e($quote['quoted_price'] ?: '—') ?></b></div>
                    <div><span>Note au client</span><b><?= e($quote['admin_note'] ?: '—') ?></b></div>
                </div>

                <?php if ($locked): ?>
                    <div class="box ok-box">
                        <b><i class="fa-solid fa-circle-check"></i> Expédition confirmée.</b><br>
                        Numéro de suivi : <b><?= e($quote['consignment_tracking']) ?></b>
                        &middot; le client le voit en saisissant <b><?= e($quote['quote_ref']) ?></b> sur la page de suivi.
                    </div>

                <?php else: ?>

                    <?php if ($qs !== 'Accepted'): ?>
                    <div class="box">
                        <h3>1. Définir le prix</h3>
                        <form method="POST">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="act" value="send_quote">
                            <input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                            <div class="row2">
                                <div><label for="qp">Prix (avec devise)</label><input id="qp" type="text" name="quoted_price" required placeholder="450 USD" value="<?= e($quote['quoted_price']) ?>"></div>
                                <div><label for="qn">Note au client (affichée sur la page de suivi)</label><input id="qn" type="text" name="admin_note" placeholder="Prix valable 7 jours" value="<?= e($quote['admin_note']) ?>"></div>
                            </div>
                            <button class="btn" type="submit"><i class="fa-solid fa-paper-plane"></i> Enregistrer comme « Devisé »</button>
                        </form>
                    </div>
                    <?php endif; ?>

                    <?php if ($qs === 'Quoted'): ?>
                    <div class="box">
                        <h3>2. Attendre le client</h3>
                        <p>Le client a reçu votre devis par email. Il peut l'accepter ou le refuser.</p>
                    </div>
                    <?php elseif ($qs === 'New'): ?>
                    <form method="POST" onsubmit="return confirm('Clôturer cette demande de devis sans établir de devis ?');">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="reject_quote"><input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                        <button class="btn danger" type="submit"><i class="fa-solid fa-xmark"></i> Clôturer sans devis</button>
                    </form>
                    <?php endif; ?>

                    <?php if ($qs === 'Accepted'): ?>
                    <div class="box">
                        <h3>3. Confirmer l'expédition</h3>
                        <form method="POST">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="act" value="confirm_shipment">
                            <input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                            <div class="row2">
                                <div><label for="cr">Nom du destinataire</label><input id="cr" type="text" name="receiver_name" required placeholder="Jane Smith"></div>
                                <div><label for="ce">Livraison estimée</label><input id="ce" type="date" name="eta"></div>
                            </div>
                            <label for="ct">Numéro de suivi (laisser vide pour automatique)</label>
                            <input id="ct" type="text" name="tracking" placeholder="Automatique : TB-<?= date('Y') ?>-0001">
                            <button class="btn" type="submit"><i class="fa-solid fa-truck-fast"></i> Confirmer l'expédition et créer le suivi</button>
                        </form>
                    </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
        </section>

    <?php else: ?>
        <section class="panel">
            <div class="panel-head">
                <h2>Demandes de devis</h2>
                <form method="GET" style="margin:0;">
                    <input type="hidden" name="tab" value="quotes">
                    <select class="filter" name="status" onchange="this.form.submit()">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($quoteStatuses as $s): ?><option value="<?= $s ?>" <?= $filter === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?> (<?= $qStats[$s] ?>)</option><?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="panel-body" style="padding:14px 0 0;">
                <?php if (!$quotes || $quotes->num_rows === 0): ?>
                    <div class="empty"><i class="fa-solid fa-inbox"></i>Aucune demande de devis<?= $filter ? ' avec ce statut' : ' pour le moment' ?>.</div>
                <?php else: ?>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Référence</th><th>Client</th><th>Itinéraire</th><th>Statut</th><th></th></tr></thead>
                        <tbody>
                        <?php while ($r = $quotes->fetch_assoc()): ?>
                            <tr>
                                <td class="trk"><?= e($r['quote_ref']) ?><span class="sub"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></span></td>
                                <td><?= e($r['customer_name']) ?><span class="sub"><?= e($r['phone'] ?: $r['email']) ?></span></td>
                                <td><?= e($r['origin_city']) ?> → <?= e($r['destination_city']) ?><span class="sub"><?= e($r['freight_type']) ?></span></td>
                                <td><span class="badge <?= badge($r['status']) ?>"><?= e(status_label($r['status'])) ?></span></td>
                                <td><a class="pick" href="admin.php?tab=quotes&q=<?= (int)$r['id'] ?><?= $filter ? '&status=' . e($filter) : '' ?>">Ouvrir</a></td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    </div>

    <!-- ===================== SHIPMENTS ===================== -->
    <div class="pane <?= $tab === 'ships' ? 'on' : '' ?>" data-group="main" data-pane="ships">
    <div class="grid">

        <section class="panel">
            <div class="tabs">
                <button type="button" class="tab on" data-group="ship" data-tab="update"><i class="fa-solid fa-pen"></i> Ajouter une mise à jour</button>
            </div>
            <div class="panel-body">

                <form method="POST" class="pane on" data-group="ship" data-pane="update">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="act" value="add_update">

                    <label for="ut">Numéro de suivi</label>
                    <input id="ut" type="text" name="update_tracking" required placeholder="Saisissez ou cliquez sur Mettre à jour dans la liste" autocomplete="off">

                    <label for="us">Nouveau statut</label>
                    <select id="us" name="new_status">
                        <option value="Pending">En attente</option>
                        <option value="In Transit">En transit</option>
                        <option value="Out for Delivery">En cours de livraison</option>
                        <option value="Delivered">Livré</option>
                    </select>

                    <label for="ux">Que s'est-il passé ?</label>
                    <input id="ux" type="text" name="new_text" required placeholder="Arrivé au centre de tri">

                    <label for="ul">Emplacement</label>
                    <input id="ul" type="text" name="new_location" placeholder="Douala, Cameroun">

                    <button class="btn" type="submit"><i class="fa-solid fa-circle-check"></i> Enregistrer la mise à jour</button>
                </form>

            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Expéditions récentes</h2></div>
            <div class="panel-body" style="padding:14px 0 0;">
                <?php if ($stats['total'] === 0): ?>
                    <div class="empty"><i class="fa-solid fa-box-open"></i>Aucune expédition pour le moment. Elles apparaîtront ici lorsque vous confirmerez un devis.</div>
                <?php else: ?>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Suivi</th><th>Destinataire</th><th>Statut</th><th></th></tr></thead>
                        <tbody>
                        <?php while ($r = $list->fetch_assoc()): ?>
                            <tr>
                                <td class="trk"><?= e($r['tracking_number']) ?>
                                    <?php if ($r['estimated_delivery']): ?><span class="sub">ETA <?= e($r['estimated_delivery']) ?></span><?php endif; ?>
                                </td>
                                <td><?= e($r['receiver_name']) ?>
                                    <?php if ($r['destination']): ?><span class="sub"><?= e($r['destination']) ?></span><?php endif; ?>
                                </td>
                                <td><span class="badge <?= badge($r['status']) ?>"><?= e(status_label($r['status'])) ?></span></td>
                                <td><button type="button" class="pick" data-trk="<?= e($r['tracking_number']) ?>" data-status="<?= e($r['status']) ?>">Mettre à jour</button></td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </section>

    </div>
    </div>

</main>

<script>
window.addEventListener('load', function () {
    var p = document.getElementById('preloader');
    if (p) setTimeout(function () { p.classList.add('loaded'); }, 300);
});

(function () {
    function show(group, name) {
        document.querySelectorAll('.tab[data-group="' + group + '"]').forEach(function (t) { t.classList.toggle('on', t.dataset.tab === name); });
        document.querySelectorAll('.pane[data-group="' + group + '"]').forEach(function (p) { p.classList.toggle('on', p.dataset.pane === name); });
    }
    document.querySelectorAll('.tab[data-group]').forEach(function (t) {
        t.addEventListener('click', function () { show(t.dataset.group, t.dataset.tab); });
    });

    // "Update" button in the shipments list: fill the update form
    document.querySelectorAll('.pick[data-trk]').forEach(function (b) {
        b.addEventListener('click', function () {
            show('ship', 'update');
            document.getElementById('ut').value = b.dataset.trk;
            document.getElementById('us').value = b.dataset.status;
            document.getElementById('ux').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });
})();
</script>

</body>
</html>
