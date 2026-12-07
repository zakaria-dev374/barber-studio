<?php
require_once __DIR__ . '/db.php';

$services = [];
$barbers = [
    ['name' => 'Yassine', 'photo' => 'images/yassine.jpg'],
    ['name' => 'Mehdi',   'photo' => 'images/mehdi.jpg'],
    ['name' => 'Hamza',   'photo' => 'images/hamza.jpg'],
    ['name' => 'Omar',    'photo' => 'images/omar.jpg'],
];
$barberNames = array_column($barbers, 'name');

$successMsg = '';
$errorMsg = '';
$selectedServiceId = isset($_GET['service_id']) ? (int)$_GET['service_id'] : 0;
$paymentMethod = (string)($_POST['payment_method'] ?? 'cash');

$trackPhone = '';
$trackedAppointments = [];
$trackSearched = false;

$statusLabels = [
    'pending' => 'En attente',
    'confirmed' => 'Confirmé',
    'cancelled' => 'Annulé',
];

function resolveStylesheetHref(string $baseDir): string
{
    if (is_file($baseDir . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'style.css')) {
        return 'css/style.css';
    }
    if (is_file(dirname($baseDir) . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'style.css')) {
        return '../css/style.css';
    }
    return 'css/style.css';
}

function resolveBarberPhotoSrc(string $baseDir, string $rawPhoto): string
{
    $clean = trim(str_replace('\\', '/', $rawPhoto));
    if (str_starts_with($clean, 'image/')) {
        $clean = 'images/' . substr($clean, 6);
    }

    $candidates = [
        ['rel' => $clean, 'full' => $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean)],
        ['rel' => '../' . ltrim($clean, '/'), 'full' => dirname($baseDir) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($clean, '/'))],
    ];

    foreach ($candidates as $cand) {
        if ($cand['rel'] !== '' && is_file($cand['full'])) {
            return $cand['rel'];
        }
    }

    return $clean !== '' ? $clean : 'images/default-barber.jpg';
}

function buildBarberFallbackSvg(string $name): string
{
    $firstChar = mb_substr(trim($name), 0, 1, 'UTF-8');
    $initial = $firstChar !== '' ? mb_strtoupper($firstChar, 'UTF-8') : 'B';
    $safeInitial = htmlspecialchars($initial, ENT_QUOTES, 'UTF-8');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200">'
        . '<rect width="200" height="200" fill="#1c222d"/>'
        . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" '
        . 'fill="#f59e0b" font-family="Arial" font-size="48" font-weight="bold">'
        . $safeInitial
        . '</text></svg>';
    return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
}

try {
    $stmt = $pdo->prepare("SELECT id, name, duration_min, price FROM services ORDER BY id ASC");
    $stmt->execute();
    $services = $stmt->fetchAll();
} catch (PDOException $e) {
    $errorMsg = "Impossible de charger les services pour le moment.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = (string)($_POST['form_type'] ?? 'book');

    if ($formType === 'track') {
        $trackPhone = trim((string)($_POST['track_phone'] ?? ''));
        $trackSearched = true;

        if ($trackPhone === '') {
            $errorMsg = "Veuillez saisir votre numéro de téléphone pour suivre votre rendez-vous.";
        } else {
            try {
                $trackStmt = $pdo->prepare(
                    "SELECT a.id, a.client_name, a.client_phone, a.barber_name, a.appointment_date, a.appointment_time, a.status, s.name AS service_name
                     FROM appointments a
                     INNER JOIN services s ON a.service_id = s.id
                     WHERE a.client_phone = :phone
                     ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC"
                );
                $trackStmt->execute([':phone' => $trackPhone]);
                $trackedAppointments = $trackStmt->fetchAll();
            } catch (PDOException $e) {
                $errorMsg = "Erreur lors de la recherche.";
            }
        }
    } else {
        $clientName = trim((string)($_POST['client_name'] ?? ''));
        $clientPhone = trim((string)($_POST['client_phone'] ?? ''));
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $barberName = trim((string)($_POST['barber_name'] ?? ''));
        $appointmentDateTime = trim((string)($_POST['appointment_datetime'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $paymentMethod = (string)($_POST['payment_method'] ?? 'cash');
        $selectedServiceId = $serviceId;

        $cardHolder = trim((string)($_POST['card_holder'] ?? ''));
        $cardNumber = preg_replace('/\D+/', '', (string)($_POST['card_number'] ?? ''));
        $cardExpiry = trim((string)($_POST['card_expiry'] ?? ''));
        $cardCvv = preg_replace('/\D+/', '', (string)($_POST['card_cvv'] ?? ''));

        if (!in_array($barberName, $barberNames, true)) {
            $barberName = $barberNames[0];
        }

        $appointmentDate = '';
        $appointmentTime = '';
        if ($appointmentDateTime !== '' && str_contains($appointmentDateTime, 'T')) {
            [$appointmentDate, $rawTime] = explode('T', $appointmentDateTime, 2);
            $appointmentTime = strlen($rawTime) === 5 ? $rawTime . ':00' : $rawTime;
        }

        if ($clientName === '' || $clientPhone === '' || $serviceId <= 0 || $barberName === '' || $appointmentDate === '' || $appointmentTime === '') {
            $errorMsg = "Veuillez remplir tous les champs obligatoires.";
        } elseif (!in_array($paymentMethod, ['cash', 'card'], true)) {
            $errorMsg = "Mode de paiement invalide.";
        } elseif ($paymentMethod === 'card' && ($cardHolder === '' || strlen($cardNumber) < 13 || strlen($cardNumber) > 19 || !preg_match('/^(0[1-9]|1[0-2])\/\d{2}$/', $cardExpiry) || strlen($cardCvv) < 3)) {
            $errorMsg = "Veuillez saisir des informations de carte bancaire valides (Titulaire, Numéro, MM/AA, CVV).";
        } else {
            try {
                $checkStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM appointments
                     WHERE barber_name = :barber_name
                       AND appointment_date = :appointment_date
                       AND appointment_time = :appointment_time
                       AND status != 'cancelled'"
                );
                $checkStmt->execute([
                    ':barber_name' => $barberName,
                    ':appointment_date' => $appointmentDate,
                    ':appointment_time' => $appointmentTime,
                ]);

                if ((int)$checkStmt->fetchColumn() > 0) {
                    $errorMsg = "Statut : Créneau indisponible — " . $barberName . " est déjà réservé le " . $appointmentDate . " à " . substr($appointmentTime, 0, 5) . ".";
                } else {
                    $paymentStatus = ($paymentMethod === 'card') ? 'paid' : 'unpaid';
                    $finalNotes = $notes;
                    if ($paymentMethod === 'card') {
                        $last4 = substr($cardNumber, -4);
                        $cardTag = "[Carte •••• " . $last4 . "]";
                        $finalNotes = $finalNotes !== '' ? $finalNotes . " " . $cardTag : $cardTag;
                    }

                    $stmt = $pdo->prepare(
                        "INSERT INTO appointments (client_name, client_phone, service_id, barber_name, appointment_date, appointment_time, payment_method, payment_status, notes)
                         VALUES (:client_name, :client_phone, :service_id, :barber_name, :appointment_date, :appointment_time, :payment_method, :payment_status, :notes)"
                    );
                    $stmt->execute([
                        ':client_name' => $clientName,
                        ':client_phone' => $clientPhone,
                        ':service_id' => $serviceId,
                        ':barber_name' => $barberName,
                        ':appointment_date' => $appointmentDate,
                        ':appointment_time' => $appointmentTime,
                        ':payment_method' => $paymentMethod,
                        ':payment_status' => $paymentStatus,
                        ':notes' => $finalNotes !== '' ? $finalNotes : null,
                    ]);

                    $successMsg = ($paymentMethod === 'card')
                        ? "Statut : Paiement par carte accepté et réservation enregistrée avec " . $barberName . " !"
                        : "Statut : Réservation enregistrée (En attente de confirmation) avec " . $barberName . " !";
                    $paymentMethod = 'cash';
                }
            } catch (PDOException $e) {
                $errorMsg = "Erreur lors de l'enregistrement du rendez-vous.";
            }
        }
    }
}

$stylesheetHref = resolveStylesheetHref(__DIR__);
?>
<!DOCTYPE html>
<html lang="fr" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Réserver un rendez-vous — Barber Studio</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($stylesheetHref, ENT_QUOTES, 'UTF-8') ?>?v=<?= time() ?>">
    <style>
        .pay-options { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin: 8px 0 12px; }
        .pay-option {
            display: flex; align-items: center; gap: 10px;
            padding: 12px 14px; border-radius: 10px;
            border: 1px solid rgba(255,255,255,0.12);
            background: rgba(255,255,255,0.03); cursor: pointer;
        }
        .pay-option input[type="radio"] { width: auto; accent-color: #f59e0b; }
        .card-box {
            margin: 10px 0 14px; padding: 16px; border-radius: 12px;
            background: rgba(245, 158, 11, 0.06);
            border: 1px solid rgba(245, 158, 11, 0.25);
        }
        .card-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="form-box">
            <a href="index.php" class="top-link">← Retour aux services</a>
            <h1 class="form-title">Réserver un <span>rendez-vous</span></h1>
            <p class="subtitle">Indiquez vos coordonnées, votre coiffeur et le moment qui vous convient.</p>

            <?php if ($successMsg !== ''): ?>
                <div class="alert-ok"><?= htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($errorMsg !== ''): ?>
                <div class="alert-err"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <div class="barber-showcase">
                <?php foreach ($barbers as $b): ?>
                    <?php
                    $barberNameItem = (string)$b['name'];
                    $photoSrc = resolveBarberPhotoSrc(__DIR__, (string)$b['photo']);
                    $fallbackDataUri = buildBarberFallbackSvg($barberNameItem);
                    ?>
                    <div class="barber-card">
                        <img
                            src="<?= htmlspecialchars($photoSrc, ENT_QUOTES, 'UTF-8') ?>?v=<?= time() ?>"
                            alt="<?= htmlspecialchars($barberNameItem, ENT_QUOTES, 'UTF-8') ?>"
                            onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackDataUri, ENT_QUOTES, 'UTF-8') ?>';"
                        >
                        <span><?= htmlspecialchars($barberNameItem, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <form method="POST">
                <input type="hidden" name="form_type" value="book">

                <label for="client_name">Nom complet</label>
                <input id="client_name" type="text" name="client_name" placeholder="Ex: Youssef Benali" required>

                <label for="client_phone">Téléphone</label>
                <input id="client_phone" type="text" name="client_phone" placeholder="Ex: 06 12 34 56 78" required>

                <label for="service_id">Service</label>
                <select id="service_id" name="service_id" required>
                    <option value="">-- Choisir un service --</option>
                    <?php foreach ($services as $srv): ?>
                        <?php $id = (int)$srv['id']; ?>
                        <option value="<?= $id ?>" <?= $id === $selectedServiceId ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$srv['name'], ENT_QUOTES, 'UTF-8') ?> — <?= (int)$srv['duration_min'] ?> min (<?= htmlspecialchars((string)$srv['price'], ENT_QUOTES, 'UTF-8') ?> DH)
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="barber_name">Coiffeur (qui assure la prestation)</label>
                <select id="barber_name" name="barber_name" required>
                    <?php foreach ($barberNames as $barber): ?>
                        <option value="<?= htmlspecialchars($barber, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($barber, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="appointment_datetime">Date et heure</label>
                <input id="appointment_datetime" type="datetime-local" name="appointment_datetime" required>

                <label>Mode de paiement</label>
                <div class="pay-options">
                    <label class="pay-option">
                        <input type="radio" name="payment_method" value="cash" <?= $paymentMethod === 'cash' ? 'checked' : '' ?> onchange="toggleCardBox()">
                        <span>Sur place (Espèces)</span>
                    </label>
                    <label class="pay-option">
                        <input type="radio" name="payment_method" value="card" <?= $paymentMethod === 'card' ? 'checked' : '' ?> onchange="toggleCardBox()">
                        <span>Par carte bancaire</span>
                    </label>
                </div>

                <div id="cardBox" class="card-box" style="display: <?= $paymentMethod === 'card' ? 'block' : 'none' ?>;">
                    <label for="card_holder">Titulaire de la carte</label>
                    <input type="text" id="card_holder" name="card_holder" placeholder="YOUSSEF BENALI">

                    <label for="card_number" style="margin-top: 10px;">Numéro de carte</label>
                    <input type="text" id="card_number" name="card_number" maxlength="19" placeholder="4532 •••• •••• 1234" oninput="formatCardNumber(this)">

                    <div class="card-row">
                        <div>
                            <label for="card_expiry">Expiration (MM/AA)</label>
                            <input type="text" id="card_expiry" name="card_expiry" maxlength="5" placeholder="08/28" oninput="formatExpiry(this)">
                        </div>
                        <div>
                            <label for="card_cvv">CVV</label>
                            <input type="password" id="card_cvv" name="card_cvv" maxlength="4" placeholder="123">
                        </div>
                    </div>
                </div>

                <label for="notes">Notes (optionnel)</label>
                <textarea id="notes" name="notes" rows="2" placeholder="Préférence de coupe ou remarque..."></textarea>

                <button type="submit" class="btn btn-gold submit-btn">Confirmer la réservation</button>
            </form>

            <hr style="border: none; border-top: 1px solid var(--border); margin: 28px 0 20px;">

            <h2 class="section-title" style="margin-top: 0;">Suivre mon rendez-vous</h2>
            <form method="POST">
                <input type="hidden" name="form_type" value="track">
                <label for="track_phone">Numéro de téléphone utilisé lors de la réservation</label>
                <input id="track_phone" type="text" name="track_phone" value="<?= htmlspecialchars($trackPhone, ENT_QUOTES, 'UTF-8') ?>" placeholder="Ex: 06 12 34 56 78" required>
                <button type="submit" class="btn btn-ghost submit-btn" style="margin-top: 14px;">Vérifier le statut</button>
            </form>

            <?php if ($trackSearched && $trackPhone !== ''): ?>
                <?php if (empty($trackedAppointments)): ?>
                    <div class="empty-box" style="margin-top: 16px;">Aucun rendez-vous trouvé pour ce numéro.</div>
                <?php else: ?>
                    <div style="margin-top: 16px; display: grid; gap: 10px;">
                        <?php foreach ($trackedAppointments as $app): ?>
                            <?php
                            $st = in_array($app['status'], ['pending', 'confirmed', 'cancelled'], true) ? $app['status'] : 'pending';
                            $stLabel = $statusLabels[$st] ?? 'En attente';
                            ?>
                            <div class="stat-card" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                                <div>
                                    <div><strong><?= htmlspecialchars((string)$app['service_name'], ENT_QUOTES, 'UTF-8') ?></strong> — <?= htmlspecialchars((string)$app['barber_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <div style="color: var(--muted); font-size: 0.84rem;">
                                        <?= htmlspecialchars((string)$app['appointment_date'], ENT_QUOTES, 'UTF-8') ?> à <?= htmlspecialchars(substr((string)$app['appointment_time'], 0, 5), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                </div>
                                <span class="badge <?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($stLabel, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function toggleCardBox() {
            const selected = document.querySelector('input[name="payment_method"]:checked');
            const box = document.getElementById('cardBox');
            if (box) {
                box.style.display = (selected && selected.value === 'card') ? 'block' : 'none';
            }
        }
        function formatCardNumber(input) {
            let digits = input.value.replace(/\D/g, '').slice(0, 16);
            input.value = digits.replace(/(.{4})/g, '$1 ').trim();
        }
        function formatExpiry(input) {
            let digits = input.value.replace(/\D/g, '').slice(0, 4);
            if (digits.length >= 3) {
                input.value = digits.slice(0, 2) + '/' + digits.slice(2);
            } else {
                input.value = digits;
            }
        }
    </script>
</body>
</html>