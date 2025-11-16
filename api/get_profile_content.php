<?php
// API endpoint pour récupérer le contenu HTML de la page profile
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../core/db.php';
require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

// Vérifier la connexion
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Non authentifié']);
    exit;
}

$user = current_user($pdo);

// Vérifier que l'utilisateur existe
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'Utilisateur non trouvé']);
    exit;
}

// Vérifier que l'utilisateur n'est pas banni
if (isset($user['banned']) && $user['banned'] == 1) {
    http_response_code(403);
    echo json_encode(['error' => 'Compte banni']);
    exit;
}

// Récupérer les informations de l'utilisateur
$me = $pdo->prepare('SELECT id, username, totp_secret, require_2fa, role, created_at FROM users WHERE id = ?');
$me->execute([$user['id']]); 
$me = $me->fetch();

// Générer le HTML du contenu du profil
ob_start();
?>
<div class="profile-content text-center">
  <h2 class="mb-3">Mon profil</h2>
  
  <div class="mb-3">
    <div class="mb-2">
      <span class="text-muted small d-block">Nom d'utilisateur</span>
      <strong><?=htmlspecialchars($me['username'])?></strong>
    </div>
    <div class="mb-2">
      <span class="text-muted small d-block">Rôle</span>
      <span class="badge bg-<?=$me['role'] === 'admin' ? 'primary' : 'secondary'?>"><?=htmlspecialchars($me['role'])?></span>
    </div>
    <div class="mb-2">
      <span class="text-muted small d-block">Compte créé le</span>
      <span class="small"><?=htmlspecialchars($me['created_at'])?></span>
    </div>
    <div class="mb-2">
      <span class="text-muted small d-block">Statut 2FA</span>
      <?php if($me['require_2fa']): ?>
        <span class="badge bg-success">Activé</span>
      <?php else: ?>
        <span class="badge bg-warning">Non activé</span>
      <?php endif; ?>
    </div>
  </div>

  <hr class="my-3">
  
  <div class="mb-3">
    <h6 class="mb-2">Changer mon mot de passe</h6>
    <form method="post" id="changePasswordForm" class="text-start">
      <input type="hidden" name="change_my_password" value="1">
      <div class="mb-2">
        <input name="old_password" type="password" class="form-control form-control-sm" placeholder="Ancien mot de passe" required>
      </div>
      <div class="mb-2">
        <input id="mypw" name="new_password" type="password" class="form-control form-control-sm" placeholder="Nouveau mot de passe" required oninput="scorePassword(this.value,'mypw-strength')">
        <div class="pw-strength mt-1"><div id="mypw-strength" class="pw-bar pw-0"></div></div>
      </div>
      <div class="mb-2">
        <input name="new_password2" type="password" class="form-control form-control-sm" placeholder="Confirmer le nouveau mot de passe" required>
      </div>
      <div class="d-grid">
        <button type="submit" class="btn btn-primary btn-sm">Changer mon mot de passe</button>
      </div>
    </form>
  </div>

  <hr class="my-3">
  
  <div class="mb-3">
    <h6 class="mb-2">Configurer 2FA</h6>
    <?php if(empty($me['totp_secret'])): ?>
      <form method="post" id="init2faForm">
        <input type="hidden" name="user_id" value="<?=htmlspecialchars($user['id'])?>">
        <input type="hidden" name="init_2fa" value="1">
        <div class="d-grid mb-2">
          <button type="submit" class="btn btn-outline-secondary btn-sm">Générer secret 2FA</button>
        </div>
      </form>
      <p class="text-muted small mb-0">Génère un secret que tu pourras scanner depuis une app Authenticator.</p>
    <?php else: ?>
      <?php $otpauth = otpauth_url($me['username'], $me['totp_secret']); $qr = qr_image_url($otpauth); ?>
      <div class="d-flex flex-column align-items-center gap-2">
        <div class="qr" style="width:100px; height:100px;"><img src="<?=htmlspecialchars($qr)?>" alt="QR" class="img-fluid"></div>
        <div class="w-100">
          <p class="text-muted small mb-2">Secret 2FA : <code class="small"><?=htmlspecialchars($me['totp_secret'])?></code></p>
          <?php if(!$me['require_2fa']): ?>
            <form method="post" id="enable2faForm" class="text-start">
              <input type="hidden" name="user_id" value="<?=htmlspecialchars($user['id'])?>">
              <input type="hidden" name="enable_2fa" value="1">
              <div class="mb-2">
                <input name="totp_code" class="form-control form-control-sm" placeholder="Code TOTP (6 chiffres)" required>
              </div>
              <div class="d-grid">
                <button type="submit" class="btn btn-primary btn-sm">Activer 2FA</button>
              </div>
            </form>
          <?php else: ?>
            <form method="post" id="disable2faForm">
              <input type="hidden" name="user_id" value="<?=htmlspecialchars($user['id'])?>">
              <input type="hidden" name="disable_2fa" value="1">
              <div class="d-grid">
                <button type="submit" class="btn btn-outline-secondary btn-sm" onclick="return confirm('Désactiver 2FA ?')">Désactiver 2FA</button>
              </div>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
$html = ob_get_clean();

echo json_encode([
    'html' => $html,
    'user_id' => $user['id']
]);

