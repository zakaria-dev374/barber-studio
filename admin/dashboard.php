<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['is_admin'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../client/db.php';

$successMsg = '';
$errorMsg = '';

if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('buildServiceImagePath')) {
    function buildServiceImagePath(string $serviceName, string $rawPath): ?string
    {
        $clean = trim($rawPath);
        if ($clean !== '') {
            if (str_starts_with($clean, 'image/')) {
                $clean = 'images/' . substr($clean, 6);
            }
            return $clean;
        }
        $ascii = function_exists('iconv')
            ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $serviceName)
            : $serviceName;
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', (string)$ascii), '-'));
        return $slug !== '' ? 'images/' . $slug . '.jpg' : null;
    }
}

if (!function_exists('syncServicesToSqlFile')) {
    function syncServicesToSqlFile(PDO $pdo, string $projectRoot): void
    {
        $rows = $pdo->query("SELECT name, duration_min, price, image_path FROM services ORDER BY id ASC")->fetchAll();
        $values = [];
        foreach ($rows as $row) {
            $name = "'" . str_replace("'", "''", (string)$row['name']) . "'";
            $duration = (int)$row['duration_min'];
            $price = number_format((float)$row['price'], 2, '.', '');
            $img = ($row['image_path'] !== null && trim((string)$row['image_path']) !== '')
                ? "'" . str_replace("'", "''", (string)$row['image_path']) . "'"
                : "NULL";
            $values[] = "($name, $duration, $price, $img)";
        }

        $insertBlock = empty($values)
            ? ""
            : "INSERT INTO services (name, duration_min, price, image_path) VALUES\n" . implode(",\n", $values) . ";\n";

        $baseSchema = <<<SQL
CREATE DATABASE IF NOT EXISTS salon_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE salon_db;

CREATE TABLE IF NOT EXISTS services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    duration_min INT NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    image_path VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS appointments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_name VARCHAR(120) NOT NULL,
    client_phone VARCHAR(30) NOT NULL,
    service_id INT NOT NULL,
    appointment_date DATE NOT NULL,
    appointment_time TIME NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    payment_method VARCHAR(30) NOT NULL DEFAULT 'cash',
    payment_status VARCHAR(30) NOT NULL DEFAULT 'unpaid',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_appointments_service
        FOREIGN KEY (service_id) REFERENCES services(id)
        ON DELETE RESTRICT
);

SQL;

        $fullContent = $baseSchema . "\n" . $insertBlock;

        $sqlFiles = glob($projectRoot . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        if (empty($sqlFiles)) {
            $sqlFiles[] = $projectRoot . DIRECTORY_SEPARATOR . 'database.sql';
        }

        foreach ($sqlFiles as $filePath) {
            @file_put_contents($filePath, $fullContent);
        }
    }
}

$projectRoot = dirname(__DIR__);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string)($_POST['action'] ?? '');

    if ($postAction === 'add_service') {
        $serviceName = trim((string)($_POST['service_name'] ?? ''));
        $durationMin = (int)($_POST['duration_min'] ?? 0);
        $price = trim((string)($_POST['price'] ?? ''));
        $rawImagePath = trim((string)($_POST['image_path'] ?? ''));

        if ($serviceName === '' || $durationMin <= 0 || $price === '' || !is_numeric($price) || (float)$price < 0) {
            $errorMsg = "Veuillez saisir un nom, une durée (> 0) et un prix valides.";
        } else {
            $imagePath = buildServiceImagePath($serviceName, $rawImagePath);
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO services (name, duration_min, price, image_path)
                     VALUES (:name, :duration_min, :price, :image_path)"
                );
                $stmt->execute([
                    ':name' => $serviceName,
                    ':duration_min' => $durationMin,
                    ':price' => number_format((float)$price, 2, '.', ''),
                    ':image_path' => $imagePath,
                ]);
                syncServicesToSqlFile($pdo, $projectRoot);
                $successMsg = "Service « " . h($serviceName) . " » ajouté et enregistré dans le fichier SQL.";
            } catch (PDOException $e) {
                $errorMsg = "Erreur lors de l'ajout du service : " . $e->getMessage();
            }
        }
    } elseif ($postAction === 'update_service') {
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $serviceName = trim((string)($_POST['service_name'] ?? ''));
        $durationMin = (int)($_POST['duration_min'] ?? 0);
        $price = trim((string)($_POST['price'] ?? ''));
        $rawImagePath = trim((string)($_POST['image_path'] ?? ''));

        if ($serviceId <= 0 || $serviceName === '' || $durationMin <= 0 || $price === '' || !is_numeric($price) || (float)$price < 0) {
            $errorMsg = "Données de modification du service invalides.";
        } else {
            $imagePath = buildServiceImagePath($serviceName, $rawImagePath);
            try {
                $stmt = $pdo->prepare(
                    "UPDATE services
                     SET name = :name, duration_min = :duration_min, price = :price, image_path = :image_path
                     WHERE id = :id"
                );
                $stmt->execute([
                    ':name' => $serviceName,
                    ':duration_min' => $durationMin,
                    ':price' => number_format((float)$price, 2, '.', ''),
                    ':image_path' => $imagePath,
                    ':id' => $serviceId,
                ]);
                syncServicesToSqlFile($pdo, $projectRoot);
                $successMsg = "Service mis à jour et fichier SQL synchronisé.";
            } catch (PDOException $e) {
                $errorMsg = "Erreur lors de la mise à jour : " . $e->getMessage();
            }
        }
    } elseif ($postAction === 'delete_service') {
        $serviceId = (int)($_POST['service_id'] ?? 0);
        if ($serviceId > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM services WHERE id = :id");
                $stmt->execute([':id' => $serviceId]);
                syncServicesToSqlFile($pdo, $projectRoot);
                $successMsg = "Service supprimé et fichier SQL mis à jour.";
            } catch (PDOException $e) {
                $errorMsg = "Impossible de supprimer ce service (peut-être lié à des rendez-vous) : " . $e->getMessage();
            }
        }
    } elseif ($postAction === 'update_status') {
        $appointmentId = (int)($_POST['appointment_id'] ?? 0);
        $newStatus = (string)($_POST['status'] ?? '');
        $allowedStatuses = ['pending', 'confirmed', 'cancelled'];

        if ($appointmentId > 0 && in_array($newStatus, $allowedStatuses, true)) {
            try {
                $stmt = $pdo->prepare("UPDATE appointments SET status = :status WHERE id = :id");
                $stmt->execute([
                    ':status' => $newStatus,
                    ':id' => $appointmentId,
                ]);
                $successMsg = "Statut du rendez-vous mis à jour.";
            } catch (PDOException $e) {
                $errorMsg = "Erreur lors de la mise à jour du statut : " . $e->getMessage();
            }
        }
    } elseif ($postAction === 'delete_appointment') {
        $appointmentId = (int)($_POST['appointment_id'] ?? 0);
        if ($appointmentId > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM appointments WHERE id = :id");
                $stmt->execute([':id' => $appointmentId]);
                $successMsg = "Rendez-vous supprimé.";
            } catch (PDOException $e) {
                $errorMsg = "Erreur lors de la suppression : " . $e->getMessage();
            }
        }
    }
}

$statusFilter = (string)($_GET['status'] ?? 'all');
$validFilters = ['all', 'pending', 'confirmed', 'cancelled'];
if (!in_array($statusFilter, $validFilters, true)) {
    $statusFilter = 'all';
}

$services = [];
$appointments = [];
$stats = [
    'total' => 0,
    'pending' => 0,
    'confirmed' => 0,
    'cancelled' => 0,
    'services' => 0,
    'revenue' => 0.0,
];

try {
    $services = $pdo->query("SELECT id, name, duration_min, price, image_path FROM services ORDER BY id ASC")->fetchAll();
    $stats['services'] = count($services);

    $countRows = $pdo->query("SELECT status, COUNT(*) AS cnt FROM appointments GROUP BY status")->fetchAll();
    foreach ($countRows as $row) {
        $st = (string)($row['status'] ?? '');
        $cnt = (int)($row['cnt'] ?? 0);
        $stats['total'] += $cnt;
        if (isset($stats[$st])) {
            $stats[$st] = $cnt;
        }
    }

    $revRow = $pdo->query(
        "SELECT COALESCE(SUM(s.price), 0) AS total_revenue
         FROM appointments a
         INNER JOIN services s ON a.service_id = s.id
         WHERE a.status = 'confirmed'"
    )->fetch();
    $stats['revenue'] = (float)($revRow['total_revenue'] ?? 0);

    $sql = "SELECT a.*, s.name AS service_name, s.price AS service_price
            FROM appointments a
            LEFT JOIN services s ON a.service_id = s.id";
    $params = [];
    if ($statusFilter !== 'all') {
        $sql .= " WHERE a.status = :status";
        $params[':status'] = $statusFilter;
    }
    $sql .= " ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $appointments = $stmt->fetchAll();
} catch (PDOException $e) {
    $errorMsg = "Erreur de chargement des données : " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="fr" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin — Barber Studio</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css?v=<?= time() ?>">
</head>
<body>
    <div class="container container-wide">
        <header class="topbar">
            <h1>Barber <span>Admin</span></h1>
            <nav class="nav-group">
                <a href="../client/index.php" class="btn btn-ghost">Voir le site</a>
                <a href="logout.php" class="btn btn-logout">Déconnexion</a>
            </nav>
        </header>

        <?php if ($successMsg !== ''): ?>
            <div class="alert-ok"><?= $successMsg ?></div>
        <?php endif; ?>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert-err"><?= h($errorMsg) ?></div>
        <?php endif; ?>

        <section class="stats">
            <div class="stat-card">
                <div class="stat-label">Total rendez-vous</div>
                <div class="stat-val"><?= (int)$stats['total'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">En attente</div>
                <div class="stat-val"><?= (int)$stats['pending'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Confirmés</div>
                <div class="stat-val"><?= (int)$stats['confirmed'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Annulés</div>
                <div class="stat-val"><?= (int)$stats['cancelled'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total revenus</div>
                <div class="stat-val"><?= h(number_format($stats['revenue'], 2, '.', ' ')) ?> DH</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Services actifs</div>
                <div class="stat-val"><?= (int)$stats['services'] ?></div>
            </div>
        </section>

        <h2 class="section-title">Ajouter un <span>service</span></h2>
        <div class="panel">
            <form method="post" action="dashboard.php">
                <input type="hidden" name="action" value="add_service">
                <div class="form-grid" style="grid-template-columns: 2fr 1fr 1fr 2fr auto;">
                    <div>
                        <label for="service_name">Nom du service</label>
                        <input type="text" id="service_name" name="service_name" placeholder="Ex: Coupe + Barbe" required>
                    </div>
                    <div>
                        <label for="duration_min">Durée (min)</label>
                        <input type="number" id="duration_min" name="duration_min" min="5" step="5" value="30" required>
                    </div>
                    <div>
                        <label for="price">Prix (DH)</label>
                        <input type="number" id="price" name="price" min="0" step="0.01" placeholder="60" required>
                    </div>
                    <div>
                        <label for="image_path">Photo (optionnel)</label>
                        <input type="text" id="image_path" name="image_path" placeholder="Ex: images/coupe homme.jpg">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-gold">Ajouter</button>
                    </div>
                </div>
            </form>
        </div>

        <h2 class="section-title">Gestion des <span>services</span></h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Aperçu</th>
                        <th>Détails (Nom / Durée / Prix / Photo)</th>
                        <th>Supprimer</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($services)): ?>
                        <tr>
                            <td colspan="4" style="text-align:center; color: var(--muted);">Aucun service enregistré.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($services as $srv): ?>
                            <?php
                            $srvImg = trim((string)($srv['image_path'] ?? ''));
                            if (str_starts_with($srvImg, 'image/')) {
                                $srvImg = 'images/' . substr($srvImg, 6);
                            }
                            $previewSrc = $srvImg !== '' ? '../' . ltrim($srvImg, '/') : '../images/service-' . (int)$srv['id'] . '.jpg';
                            $initial = strtoupper(substr(trim((string)$srv['name']), 0, 1) ?: 'S');
                            ?>
                            <tr>
                                <td>#<?= (int)$srv['id'] ?></td>
                                <td>
                                    <img
                                        src="<?= h($previewSrc) ?>?v=<?= time() ?>"
                                        alt="<?= h($srv['name']) ?>"
                                        style="width:52px; height:42px; object-fit:cover; border-radius:8px; display:block;"
                                        onerror="this.onerror=null;this.src='data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22100%22 height=%2280%22><rect width=%22100%22 height=%2280%22 fill=%22%231c222d%22/><text x=%2250%25%22 y=%2255%25%22 dominant-baseline=%22middle%22 text-anchor=%22middle%22 fill=%22%23f59e0b%22 font-family=%22Arial%22 font-size=%2232%22 font-weight=%22bold%22><?= h($initial) ?></text></svg>';"
                                    >
                                </td>
                                <td>
                                    <form method="post" action="dashboard.php" class="inline-edit">
                                        <input type="hidden" name="action" value="update_service">
                                        <input type="hidden" name="service_id" value="<?= (int)$srv['id'] ?>">
                                        <input type="text" name="service_name" value="<?= h($srv['name']) ?>" required>
                                        <input type="number" name="duration_min" min="5" step="5" value="<?= (int)$srv['duration_min'] ?>" required>
                                        <input type="number" name="price" min="0" step="0.01" value="<?= h((string)$srv['price']) ?>" required>
                                        <input type="text" name="image_path" value="<?= h($srvImg) ?>" placeholder="images/nom.jpg">
                                        <button type="submit" class="btn-sm btn-edit">Enregistrer</button>
                                    </form>
                                </td>
                                <td>
                                    <form method="post" action="dashboard.php" onsubmit="return confirm('Supprimer ce service ?');">
                                        <input type="hidden" name="action" value="delete_service">
                                        <input type="hidden" name="service_id" value="<?= (int)$srv['id'] ?>">
                                        <button type="submit" class="btn-sm btn-del">Supprimer</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <h2 class="section-title">Liste des <span>rendez-vous</span></h2>
        <div class="filters">
            <a href="dashboard.php?status=all" class="chip <?= $statusFilter === 'all' ? 'active' : '' ?>">Tous</a>
            <a href="dashboard.php?status=pending" class="chip <?= $statusFilter === 'pending' ? 'active' : '' ?>">En attente</a>
            <a href="dashboard.php?status=confirmed" class="chip <?= $statusFilter === 'confirmed' ? 'active' : '' ?>">Confirmés</a>
            <a href="dashboard.php?status=cancelled" class="chip <?= $statusFilter === 'cancelled' ? 'active' : '' ?>">Annulés</a>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Client</th>
                        <th>Téléphone</th>
                        <th>Service</th>
                        <th>Coiffeur</th>
                        <th>Date & Heure</th>
                        <th>Notes</th>
                        <th>Paiement</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($appointments)): ?>
                        <tr>
                            <td colspan="10" style="text-align:center; color: var(--muted);">Aucun rendez-vous trouvé.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($appointments as $apt): ?>
                            <?php
                            $st = (string)($apt['status'] ?? 'pending');
                            $barberName = $apt['barber_name'] ?? ($apt['coiffeur'] ?? '—');
                            $noteText = trim((string)($apt['notes'] ?? ($apt['note'] ?? ($apt['remarque'] ?? ''))));
                            $payMethod = $apt['payment_method'] ?? 'cash';
                            $payStatus = $apt['payment_status'] ?? 'unpaid';
                            ?>
                            <tr>
                                <td>#<?= (int)$apt['id'] ?></td>
                                <td><?= h($apt['client_name'] ?? '') ?></td>
                                <td><?= h($apt['client_phone'] ?? '') ?></td>
                                <td><?= h($apt['service_name'] ?? 'Service supprimé') ?></td>
                                <td><?= h((string)$barberName) ?></td>
                                <td>
                                    <?= h($apt['appointment_date'] ?? '') ?>
                                    à <?= h(substr((string)($apt['appointment_time'] ?? ''), 0, 5)) ?>
                                </td>
                                <td style="max-width: 220px; white-space: normal; color: var(--muted);">
                                    <?= $noteText !== '' ? h($noteText) : '—' ?>
                                </td>
                                <td>
                                    <?php if ($payMethod === 'card' || $payStatus === 'paid'): ?>
                                        <span class="badge confirmed">Carte (Payé)</span>
                                    <?php else: ?>
                                        <span class="badge pending">Sur place</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= h($st) ?>"><?= h($st) ?></span>
                                </td>
                                <td>
                                    <div class="actions">
                                        <?php if ($st !== 'confirmed'): ?>
                                            <form method="post" action="dashboard.php?status=<?= h($statusFilter) ?>">
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="appointment_id" value="<?= (int)$apt['id'] ?>">
                                                <input type="hidden" name="status" value="confirmed">
                                                <button type="submit" class="btn-sm btn-ok">Confirmer</button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($st !== 'cancelled'): ?>
                                            <form method="post" action="dashboard.php?status=<?= h($statusFilter) ?>">
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="appointment_id" value="<?= (int)$apt['id'] ?>">
                                                <input type="hidden" name="status" value="cancelled">
                                                <button type="submit" class="btn-sm btn-no">Annuler</button>
                                            </form>
                                        <?php endif; ?>

                                        <form method="post" action="dashboard.php?status=<?= h($statusFilter) ?>" onsubmit="return confirm('Supprimer ce rendez-vous ?');">
                                            <input type="hidden" name="action" value="delete_appointment">
                                            <input type="hidden" name="appointment_id" value="<?= (int)$apt['id'] ?>">
                                            <button type="submit" class="btn-sm btn-del">Supprimer</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>