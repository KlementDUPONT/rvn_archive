<?php
// invite.php
// Page pour générer un lien d'invitation (parrainage)
require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/auth.php';
require_login($pdo);
require_admin($pdo);
require_2fa($pdo); // Bloquer l'accès si le 2FA n'est pas activé
$user = current_user($pdo);

$msg = '';
$err = '';
$inviteLink = '';

// Générer une invitation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_invite'])) {
    // Générer un token sécurisé
    $token = bin2hex(random_bytes(32));
    
    // Expiration dans 7 jours par défaut
    $expiresIn = isset($_POST['expires_in']) ? (int)$_POST['expires_in'] : 7;
    $expiresAt = date('Y-m-d H:i:s', time() + ($expiresIn * 24 * 60 * 60));
    
    // Insérer l'invitation en base
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO invitations (token, created_by, expires_at) VALUES (?, ?, ?)"
        );
        $stmt->execute([$token, $user['id'], $expiresAt]);
        
        // Générer le lien d'invitation
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        $basePath = dirname($_SERVER['SCRIPT_NAME']);
        $basePath = rtrim($basePath, '/') ?: '';
        $inviteLink = "{$protocol}://{$host}{$basePath}/register.php?token={$token}";
        
        $msg = "Lien d'invitation généré avec succès !";
    } catch (Exception $e) {
        $err = "Erreur lors de la génération de l'invitation : " . htmlspecialchars($e->getMessage());
    }
}

// Récupérer les invitations actives
$invitations = $pdo->query(
    "SELECT i.*, u1.username as created_by_name, u2.username as used_by_name 
     FROM invitations i
     LEFT JOIN users u1 ON i.created_by = u1.id
     LEFT JOIN users u2 ON i.used_by = u2.id
     ORDER BY i.created_at DESC
     LIMIT 50"
)->fetchAll();

?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Invitations — ᴿⱽᴺ Archive</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<?php include __DIR__ . '/templates/topbar.php'; ?>

<div class="container py-4">
    <div class="row">
        <div class="col-12 col-lg-8 mx-auto">
            <div class="card p-3 mb-3">
                <h5>Générer une invitation</h5>
                <?php if ($msg): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
                <?php endif; ?>
                <?php if ($err): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
                <?php endif; ?>
                
                <form method="post">
                    <input type="hidden" name="generate_invite" value="1">
                    <div class="mb-3">
                        <label class="form-label">Durée de validité (jours)</label>
                        <select name="expires_in" class="form-select">
                            <option value="1">1 jour</option>
                            <option value="3">3 jours</option>
                            <option value="7" selected>7 jours</option>
                            <option value="14">14 jours</option>
                            <option value="30">30 jours</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Générer le lien d'invitation</button>
                </form>
                
                <?php if ($inviteLink): ?>
                    <div class="mt-3 p-3 bg-dark rounded">
                        <label class="form-label small text-muted">Lien d'invitation :</label>
                        <div class="input-group">
                            <input type="text" class="form-control" value="<?= htmlspecialchars($inviteLink) ?>" id="inviteLink" readonly>
                            <button class="btn btn-outline-secondary" type="button" onclick="copyInviteLink()">
                                <i class="bi bi-clipboard"></i> Copier
                            </button>
                        </div>
                        <small class="text-muted d-block mt-2">
                            Partagez ce lien avec la personne que vous souhaitez inviter. 
                            Elle pourra créer un compte en utilisant ce lien.
                        </small>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="card p-3">
                <h5>Invitations récentes</h5>
                <div class="table-responsive">
                    <table class="table table-dark table-striped table-sm">
                        <thead>
                            <tr>
                                <th>Token</th>
                                <th>Créé par</th>
                                <th>Créé le</th>
                                <th>Expire le</th>
                                <th>Utilisé par</th>
                                <th>Statut</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($invitations)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted">Aucune invitation</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($invitations as $inv): ?>
                                    <tr>
                                        <td><code class="small"><?= htmlspecialchars(substr($inv['token'], 0, 16)) ?>...</code></td>
                                        <td><?= htmlspecialchars($inv['created_by_name'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($inv['created_at']) ?></td>
                                        <td><?= htmlspecialchars($inv['expires_at']) ?></td>
                                        <td><?= htmlspecialchars($inv['used_by_name'] ?? '—') ?></td>
                                        <td>
                                            <?php
                                            $now = time();
                                            $expires = strtotime($inv['expires_at']);
                                            if ($inv['used_at']): ?>
                                                <span class="badge bg-success">Utilisé</span>
                                            <?php elseif ($expires < $now): ?>
                                                <span class="badge bg-danger">Expiré</span>
                                            <?php else: ?>
                                                <span class="badge bg-primary">Actif</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="mt-3">
                <a href="admin_panel.php" class="btn btn-outline-secondary">← Retour à l'admin</a>
            </div>
        </div>
    </div>
</div>

<script>
function copyInviteLink() {
    const input = document.getElementById('inviteLink');
    input.select();
    input.setSelectionRange(0, 99999); // Pour mobile
    document.execCommand('copy');
    
    // Feedback visuel
    const btn = event.target.closest('button');
    const originalHTML = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-check"></i> Copié';
    btn.classList.add('btn-success');
    btn.classList.remove('btn-outline-secondary');
    
    setTimeout(() => {
        btn.innerHTML = originalHTML;
        btn.classList.remove('btn-success');
        btn.classList.add('btn-outline-secondary');
    }, 2000);
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

