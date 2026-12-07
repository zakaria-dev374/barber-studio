<?php
require_once __DIR__ . '/db.php';

$services = [];
$errorMsg = '';

try {
    $stmt = $pdo->prepare("SELECT id, name, duration_min, price, image_path FROM services ORDER BY id ASC");
    $stmt->execute();
    $services = $stmt->fetchAll();
} catch (PDOException $e) {
    $errorMsg = "Impossible de charger les services pour le moment.";
}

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

function encodeRelativeImagePath(string $path): string
{
    $normalized = str_replace('\\', '/', trim($path));
    $parts = explode('/', ltrim($normalized, '/'));
    $encodedParts = array_map(static fn(string $part): string => rawurlencode($part), $parts);
    return implode('/', $encodedParts);
}

function findMatchingImageInFolder(string $baseDir, string $serviceName, string $rawPath): ?string
{
    $searchRoots = [
        ['dir' => $baseDir . DIRECTORY_SEPARATOR . 'images', 'prefix' => 'images/'],
        ['dir' => dirname($baseDir) . DIRECTORY_SEPARATOR . 'images', 'prefix' => '../images/'],
    ];

    $clean = trim(str_replace('\\', '/', $rawPath));
    if (str_starts_with($clean, 'image/')) {
        $clean = 'images/' . substr($clean, 6);
    }

    foreach ($searchRoots as $root) {
        $imagesDir = $root['dir'];
        $urlPrefix = $root['prefix'];

        if (!is_dir($imagesDir)) {
            continue;
        }

        if ($clean !== '') {
            $stripped = preg_replace('#^(\.\./|images/)+#', '', $clean) ?? $clean;
            $directCandidates = [
                $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean),
                $imagesDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $stripped),
            ];

            foreach ($directCandidates as $idx => $fullCandidate) {
                if (is_file($fullCandidate)) {
                    if ($idx === 0 && !str_starts_with($clean, '../')) {
                        return $clean;
                    }
                    return $urlPrefix . ltrim(str_replace('\\', '/', $stripped), '/');
                }
            }
        }

        $files = scandir($imagesDir) ?: [];
        $lowerName = mb_strtolower(trim($serviceName), 'UTF-8');

        $keywords = [];
        if (str_contains($lowerName, 'coupe') && str_contains($lowerName, 'homme')) {
            $keywords[] = 'coupe homme';
            $keywords[] = 'coupe-homme';
            $keywords[] = 'coupe_homme';
        }
        if (str_contains($lowerName, 'taille') || str_contains($lowerName, 'barbe')) {
            $keywords[] = 'taille';
            $keywords[] = 'barbe';
        }
        if (str_contains($lowerName, 'visage') || str_contains($lowerName, 'soin')) {
            $keywords[] = 'visage';
            $keywords[] = 'soin';
        }
        if (str_contains($lowerName, 'massage')) {
            $keywords[] = 'massage';
        }

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $fullFile = $imagesDir . DIRECTORY_SEPARATOR . $file;
            if (!is_file($fullFile)) {
                continue;
            }
            $lowerFile = mb_strtolower($file, 'UTF-8');
            foreach ($keywords as $kw) {
                if (str_contains($lowerFile, $kw)) {
                    return $urlPrefix . $file;
                }
            }
        }
    }

    return null;
}

function buildFallbackSvgDataUri(string $initial): string
{
    $safeInitial = htmlspecialchars($initial, ENT_QUOTES, 'UTF-8');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="240">'
        . '<rect width="400" height="240" fill="#1c222d"/>'
        . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" '
        . 'fill="#f59e0b" font-family="Arial" font-size="56" font-weight="bold">'
        . $safeInitial
        . '</text></svg>';
    return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
}

$stylesheetHref = resolveStylesheetHref(__DIR__);
?>
<!DOCTYPE html>
<html lang="fr" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barber Studio — Services & Réservation</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($stylesheetHref, ENT_QUOTES, 'UTF-8') ?>?v=<?= time() ?>">
</head>
<body>
    <div class="container">
        <header class="topbar">
            <h1>Barber <span>Studio</span></h1>
            <nav class="nav-group">
                <a href="reservation.php" class="btn btn-gold">Prendre rendez-vous</a>
                <a href="../admin/login.php" class="btn btn-ghost">Espace Admin</a>
            </nav>
        </header>

        <p class="subtitle">Choisissez votre prestation et réservez votre créneau en quelques secondes.</p>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert-err"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if (empty($services)): ?>
            <div class="empty-box">Aucun service disponible pour le moment.</div>
        <?php else: ?>
            <div class="grid">
                <?php foreach ($services as $srv): ?>
                    <?php
                    $serviceName = (string)($srv['name'] ?? '');
                    $matchedPath = findMatchingImageInFolder(
                        __DIR__,
                        $serviceName,
                        (string)($srv['image_path'] ?? '')
                    );
                    $firstChar = mb_substr(trim($serviceName), 0, 1, 'UTF-8');
                    $initial = $firstChar !== '' ? mb_strtoupper($firstChar, 'UTF-8') : 'S';
                    $fallbackSrc = buildFallbackSvgDataUri($initial);
                    ?>
                    <article class="card">
                        <div>
                            <?php if ($matchedPath !== null): ?>
                                <img
                                    class="service-photo"
                                    src="<?= htmlspecialchars(encodeRelativeImagePath($matchedPath), ENT_QUOTES, 'UTF-8') ?>?v=<?= time() ?>"
                                    alt="<?= htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8') ?>"
                                >
                            <?php else: ?>
                                <img
                                    class="service-photo"
                                    src="<?= htmlspecialchars($fallbackSrc, ENT_QUOTES, 'UTF-8') ?>"
                                    alt="<?= htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8') ?>"
                                >
                            <?php endif; ?>
                            <h2 class="card-title"><?= htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8') ?></h2>
                            <p class="meta">Durée : <?= (int)$srv['duration_min'] ?> min</p>
                        </div>
                        <div>
                            <div class="price"><?= htmlspecialchars((string)$srv['price'], ENT_QUOTES, 'UTF-8') ?> DH</div>
                            <a href="reservation.php?service_id=<?= (int)$srv['id'] ?>" class="btn btn-gold submit-btn" style="margin-top: 12px;">
                                Réserver ce service
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>