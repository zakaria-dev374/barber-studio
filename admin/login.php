<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$adminUser = 'zakaria';
$adminPass = '1234';

if (!empty($_SESSION['is_admin'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $userMatches = hash_equals($adminUser, $username);
    $passMatches = hash_equals($adminPass, $password);

    if ($userMatches && $passMatches) {
        session_regenerate_id(true);
        $_SESSION['is_admin'] = true;
        $_SESSION['admin_user'] = $adminUser;
        header('Location: dashboard.php');
        exit;
    }

    $error = 'Identifiants incorrects.';
}
?>
<!DOCTYPE html>
<html lang="fr" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion Admin — Barber Studio</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="page-center">
    <div class="login-card">
        <h1 class="form-title">Espace <span><?= htmlspecialchars($adminUser, ENT_QUOTES, 'UTF-8') ?></span></h1>
        <p class="subtitle">Connectez-vous pour gérer les services et les rendez-vous.</p>

        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <label for="username">Utilisateur</label>
            <input id="username" type="text" name="username" value="<?= htmlspecialchars($adminUser, ENT_QUOTES, 'UTF-8') ?>" required>

            <label for="password">Mot de passe</label>
            <input id="password" type="password" name="password" required>

            <button type="submit" class="btn btn-gold submit-btn">Se connecter</button>
        </form>

        <a href="../client/index.php" class="back-link">← Retour à l'accueil client</a>
    </div>
</body>
</html>