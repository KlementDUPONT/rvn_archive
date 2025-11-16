<?php
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');

// Mode debug temporaire - activer l'affichage des erreurs
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
ini_set('log_errors', 1);

// Démarrer la sortie de buffer pour capturer toutes les erreurs
ob_start();

// Gestionnaire d'erreurs personnalisé
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    ob_clean();
    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    die(
        "ERREUR PHP [$errno]: " . htmlspecialchars($errstr) 
        . " dans " . htmlspecialchars($errfile) 
        . " à la ligne $errline"
    );
});

// Gestionnaire d'exceptions
set_exception_handler(function ($exception) {
    ob_clean();
    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    die(
        "EXCEPTION: " . htmlspecialchars($exception->getMessage()) 
        . " dans " . htmlspecialchars($exception->getFile()) 
        . " à la ligne " . $exception->getLine() 
        . "<br><pre>" . htmlspecialchars($exception->getTraceAsString()) 
        . "</pre>"
    );
});

try {
    // Toutes les fonctions (read_uploaded, sanitize_for_preview, etc.) sont dans /core/app.php
    require_once __DIR__ . '/../core/app.php';
} catch (Exception $e) {
    ob_clean();
    die(
        "Erreur lors du chargement de app.php: " 
        . htmlspecialchars($e->getMessage())
    );
} catch (Error $e) {
    ob_clean();
    die(
        "Erreur fatale lors du chargement de app.php: " 
        . htmlspecialchars($e->getMessage()) 
        . " à la ligne " . $e->getLine()
    );
}

try {
    require_login(null);
    require_2fa(null); // Bloquer l'accès si le 2FA n'est pas activé
} catch (Exception $e) {
    ob_clean();
    die(
        "Erreur lors de la vérification de connexion: " 
        . htmlspecialchars($e->getMessage())
    );
} catch (Error $e) {
    ob_clean();
    die(
        "Erreur fatale lors de la vérification de connexion: " 
        . htmlspecialchars($e->getMessage()) 
        . " à la ligne " . $e->getLine()
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    
    // Vérifier les erreurs d'upload
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_messages = [
            UPLOAD_ERR_INI_SIZE => 
                'Le fichier dépasse la taille maximale autorisée par le serveur',
            UPLOAD_ERR_FORM_SIZE => 
                'Le fichier dépasse la taille maximale autorisée par le formulaire',
            UPLOAD_ERR_PARTIAL => 
                'Le fichier n\'a été que partiellement téléchargé',
            UPLOAD_ERR_NO_FILE => 
                'Aucun fichier n\'a été téléchargé',
            UPLOAD_ERR_NO_TMP_DIR => 
                'Dossier temporaire manquant',
            UPLOAD_ERR_CANT_WRITE => 
                'Échec de l\'écriture du fichier sur le disque',
            UPLOAD_ERR_EXTENSION => 
                'Une extension PHP a arrêté le téléchargement du fichier'
        ];
        $error_msg = $error_messages[$file['error']] 
            ?? 'Erreur inconnue lors du téléchargement';
        die('Erreur d\'upload: ' . htmlspecialchars($error_msg));
    }
    
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        die('Erreur: Fichier temporaire introuvable');
    }
    
    $title = $_POST['title'] ?? '';
    $do_sanitize = isset($_POST['sanitize']);
    $do_encrypt = isset($_POST['encrypt']);
    
    try {
        $rows = read_uploaded($file['tmp_name'], $file['name']);
        if ($rows === null || (is_array($rows) && empty($rows))) {
            die('Erreur: Fichier vide ou invalide');
        }
    } catch (Exception $e) {
        die(
            'Erreur lors de la lecture du fichier: ' 
            . htmlspecialchars($e->getMessage())
        );
    }
    
    // Préparer la prévisualisation (sanitize)
    try {
        $preview = $do_sanitize ? sanitize_for_preview($rows) : $rows;
    } catch (Exception $e) {
        // Si la sanitization échoue, utiliser les données brutes
        $preview = $rows;
    }
    
    // Stocker la prévisualisation en session pour confirmation
    $_SESSION['import_preview'] = json_encode(
        [
            'title' => $title,
            'rows' => $rows,
            'sanitize' => $do_sanitize,
            'encrypt' => $do_encrypt
        ],
        JSON_UNESCAPED_UNICODE
    );
    
    if ($_SESSION['import_preview'] === false) {
        die(
            'Erreur lors de l\'encodage JSON: ' 
            . htmlspecialchars(json_last_error_msg())
        );
    }
    
    // Afficher la page de prévisualisation
    ?><!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Prévisualisation import — Shiraka</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body>
    <?php
        if (!defined('APP_LOADED')) {
            require_once __DIR__ . '/../core/app.php';
        }
        $user = current_user(null);
        if ($user) {
            include __DIR__ . '/../templates/header.php';
        }
    ?>
    <div class="container py-4">
        <div class="card p-3">
            <h5>Prévisualisation — <?= htmlspecialchars($title ?: $file['name']) ?></h5>
            <p class="small text-muted">
                Les champs sensibles sont masqués sur la prévisualisation.
            </p>
            <pre class="small" style="max-height:50vh; overflow:auto; background:transparent;">
<?= htmlspecialchars(
    json_encode(
        $preview,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    )
) ?>
            </pre>
            <form method="post" action="import_confirm.php">
                <button class="btn btn-success">Importer (appliquer)</button>
                <a class="btn btn-secondary" href="../index.php?p=dashboard">Annuler</a>
            </form>
        </div>
    </div>
</body>
</html><?php
    exit;
}

header('Location: ../index.php?p=dashboard');
