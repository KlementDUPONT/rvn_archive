<?php
require_once __DIR__ . "/core/db.php";
require_once __DIR__ . "/core/auth.php";

require_login($pdo);
require_2fa($pdo); // Bloquer l'accès si le 2FA n'est pas activé
$user = current_user($pdo);

// Traitement du formulaire
$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $oldPass = $_POST["old_password"] ?? "";
    $newPass = $_POST["new_password"] ?? "";
    $newPass2 = $_POST["new_password2"] ?? "";

    // Vérifier les champs
    if (empty($oldPass) || empty($newPass) || empty($newPass2)) {
        $error = "Tous les champs sont obligatoires.";
    }
    elseif ($newPass !== $newPass2) {
        $error = "Les nouveaux mots de passe ne correspondent pas.";
    }
    elseif (strlen($newPass) < 8) {
        $error = "Le nouveau mot de passe doit contenir au moins 8 caractères.";
    }
    else {

        // Vérifier l'ancien mot de passe
        if (!password_verify($oldPass, $user["password"])) {
            $error = "Ancien mot de passe incorrect.";
        } else {

            // Hash du nouveau password
            $hashed = password_hash($newPass, PASSWORD_BCRYPT);

            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed, $user["id"]]);

            // Mise à jour session
            $_SESSION["password_updated"] = true;

            $message = "Mot de passe mis à jour avec succès !";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <title>Changer le mot de passe</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<?php include __DIR__ . "/templates/topbar.php"; ?>

<div class="container py-5">
    <div class="col-lg-6 offset-lg-3">

        <div class="card p-4">
            <h3 class="mb-3">Changer mon mot de passe</h3>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if (!empty($message)): ?>
                <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <form method="post">

                <div class="mb-3">
                    <label class="form-label">Ancien mot de passe</label>
                    <input type="password" class="form-control" name="old_password" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Nouveau mot de passe</label>
                    <input type="password" class="form-control" name="new_password" required>
                    <small class="text-muted">Minimum 8 caractères</small>
                </div>

                <div class="mb-3">
                    <label class="form-label">Confirmer le nouveau mot de passe</label>
                    <input type="password" class="form-control" name="new_password2" required>
                </div>

                <button class="btn btn-success w-100">🔒 Mettre à jour</button>

            </form>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
