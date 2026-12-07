<?php
require_once __DIR__ . '/db.php';

$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['appointment_id'])) {
    $appointmentId = (int)$_POST['appointment_id'];
    $action = (string)$_POST['action'];
    $allowedStatuses = ['pending', 'confirmed', 'cancelled'];

    if ($appointmentId > 0 && in_array($action, $allowedStatuses, true)) {
        try {
            $stmt = $pdo->prepare("UPDATE appointments SET status = :status WHERE id = :id");
            $stmt->execute([
                ':status' => $action,
                ':id' => $appointmentId,
            ]);
            $successMsg = "T-bddl status dyal rendez-vous #$appointmentId l « $action ».";
        } catch (PDOException $e) {
            $errorMsg = "Erreur f mise à jour : " . $e->getMessage();
        }
    }
}

$appointments = [];
try {
    $sql = "SELECT
                a.id,
                a.client_name,
                a.client_phone,
                a.barber_name,
                a.appointment_date,
                a.appointment_time,
                a.status,
                a.notes,
                s.name AS service_name,
                s.price AS service_price
            FROM appointments a
            INNER JOIN services s ON a.service_id = s.id
            ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC";
    $appointments = $pdo->query($sql)->fetchAll();
} catch (PDOException $e) {
    $errorMsg = "Erreur chargement rendez-vous : " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="fr" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Liste des rendez-vous - Barber Shop</title>
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; }
        body { background: #121417; color: #f3f4f6; margin: 0; padding: 30px; }
        .container { max-width: 1050px; margin: auto; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
        h1 { color: #f59e0b; margin: 0; font-size: 1.5rem; }
        .nav-links a {
            display: inline-block; padding: 9px 15px; border-radius: 6px;
            text-decoration: none; font-weight: bold; margin-left: 8px;
        }
        .btn-gold { background: #f59e0b; color: #111827; }
        .btn-dark { background: #1f242d; color: #f3f4f6; border: 1px solid #374151; }
        table { width: 100%; border-collapse: collapse; background: #1b1f24; border-radius: 10px; overflow: hidden; }
        th, td { padding: 12px 14px; text-align: left; border-bottom: 1px solid #2b303a; font-size: 0.92rem; }
        th { background: #222730; color: #f59e0b; }
        tr:last-child td { border-bottom: none; }
        .badge {
            display: inline-block; padding: 4px 9px; border-radius: 999px;
            font-size: 0.8rem; font-weight: bold; text-transform: uppercase;
        }
        .pending { background: rgba(245, 158, 11, 0.2); color: #fcd34d; }
        .confirmed { background: rgba(34, 197, 94, 0.2); color: #86efac; }
        .cancelled { background: rgba(239, 68, 68, 0.2); color: #fca5a5; }
        .actions form { display: inline-block; margin-right: 4px; }
        .actions button {
            padding: 5px 9px; border: none; border-radius: 5px;
            cursor: pointer; font-size: 0.8rem; font-weight: bold;
        }
        .btn-ok { background: #22c55e; color: #052e16; }
        .btn-no { background: #ef4444; color: #fff; }
        .ok { background: rgba(34, 197, 94, 0.15); border: 1px solid #22c55e; color: #bbf7d0; padding: 12px; border-radius: 6px; margin-bottom: 16px; }
        .err { background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fecaca; padding: 12px; border-radius: 6px; margin-bottom: 16px; }
        .empty { background: #1b1f24; padding: 24px; border-radius: 10px; border: 1px dashed #374151; color: #cbd5e1; }
    </style>
</head>
<body>
    <div class="container">
        <div class="top-bar">
            <h1>Rendez-vous enregistrés</h1>
            <div class="nav-links">
                <a href="index.php" class="btn-dark">Services</a>
                <a href="reservation.php" class="btn-gold">+ Nouvelle réservation</a>
            </div>
        </div>

        <?php if ($successMsg !== ''): ?>
            <div class="ok"><?= htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
            <div class="err"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if (empty($appointments)): ?>
            <div class="empty">Mazal ma kaynin 7tta chi rendez-vous f base de données.</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Client</th>
                        <th>Téléphone</th>
                        <th>Service</th>
                        <th>Date</th>
                        <th>Heure</th>
                        <th>Status</th>
                        <th>Notes</th>
                        <th>Coiffeur</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($appointments as $row): ?>
                        <?php $st = in_array((string)($row['status'] ?? ''), ['pending', 'confirmed', 'cancelled'], true) ? (string)$row['status'] : 'pending'; ?>
                        <tr>
                            <td><?= (int)$row['id'] ?></td>
                            <td><?= htmlspecialchars((string)($row['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)($row['client_phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)($row['service_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string)($row['service_price'] ?? ''), ENT_QUOTES, 'UTF-8') ?> DH)</td>
                            <td><?= htmlspecialchars((string)($row['appointment_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(substr((string)($row['appointment_time'] ?? ''), 0, 5), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge <?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td><?= htmlspecialchars((string)($row['notes'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)($row['barber_name'] ?? 'Yassine'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="actions">
                                <form method="POST">
                                    <input type="hidden" name="appointment_id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="action" value="confirmed">
                                    <button type="submit" class="btn-ok">Confirmer</button>
                                </form>
                                <form method="POST">
                                    <input type="hidden" name="appointment_id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="action" value="cancelled">
                                    <button type="submit" class="btn-no">Annuler</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>