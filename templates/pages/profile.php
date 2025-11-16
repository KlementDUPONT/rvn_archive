<?php if (isset($has_2fa) && !$has_2fa): ?>
    <?= render_2fa_required_overlay(true) ?>
<?php endif; ?>

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-8 col-xl-6">
            <?php if (isset($msg) && $msg): ?>
                <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
            <?php endif; ?>
            
            <?php if (isset($err) && $err): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
            <?php endif; ?>
            
            <div class="card p-4 mb-3">
                <h4 class="mb-4">
                    <i class="bi bi-person-circle"></i> Mon profil
                </h4>
                
                <div class="mb-4">
                    <h6>Informations du compte</h6>
                    <div class="mb-2">
                        <span class="text-muted small">Nom d'utilisateur :</span>
                        <strong><?= htmlspecialchars($me['username'] ?? '') ?></strong>
                    </div>
                    <div class="mb-2">
                        <span class="text-muted small">Rôle :</span>
                        <span class="badge bg-<?= ($me['role'] ?? '') === 'admin' ? 'primary' : 'secondary' ?>">
                            <?= htmlspecialchars($me['role'] ?? 'user') ?>
                        </span>
                    </div>
                    <div class="mb-2">
                        <span class="text-muted small">Compte créé le :</span>
                        <?= htmlspecialchars($me['created_at'] ?? '—') ?>
                    </div>
                    <div class="mb-2">
                        <span class="text-muted small">Statut 2FA :</span>
                        <?php if (!empty($me['require_2fa'])): ?>
                            <span class="badge bg-success">Activé</span>
                        <?php else: ?>
                            <span class="badge bg-warning">Non activé</span>
                        <?php endif; ?>
                    </div>
                </div>

                <hr>
                
                <h6>Changer mon mot de passe</h6>
                <form method="post" class="mb-4">
                    <input type="hidden" name="change_my_password" value="1">
                    <div class="mb-2">
                        <input 
                            name="old_password" 
                            type="password" 
                            class="form-control" 
                            placeholder="Ancien mot de passe" 
                            required
                        >
                    </div>
                    <div class="mb-2">
                        <input 
                            id="mypw" 
                            name="new_password" 
                            type="password" 
                            class="form-control" 
                            placeholder="Nouveau mot de passe" 
                            required 
                            oninput="scorePassword(this.value,'mypw-strength')"
                        >
                    </div>
                    <div class="pw-strength mt-1">
                        <div id="mypw-strength" class="pw-bar pw-0"></div>
                    </div>
                    <div class="mb-2">
                        <input 
                            name="new_password2" 
                            type="password" 
                            class="form-control" 
                            placeholder="Confirmer le nouveau mot de passe" 
                            required
                        >
                    </div>
                    <button class="btn btn-success">Changer mon mot de passe</button>
                </form>

                <hr>
                
                <h6>Configurer 2FA</h6>
                <?php if (empty($me['totp_secret'])): ?>
                    <form method="post" class="d-inline">
                        <input type="hidden" name="user_id" value="<?= htmlspecialchars($user['id'] ?? '') ?>">
                        <button class="btn btn-outline-secondary btn-sm" name="init_2fa">
                            Générer secret 2FA
                        </button>
                    </form>
                    <div class="tiny mt-2">
                        Génère un secret que tu pourras scanner depuis une app Authenticator.
                    </div>
                <?php else: ?>
                    <?php 
                    $otpauth = otpauth_url($me['username'], $me['totp_secret']); 
                    $qr = qr_image_url($otpauth); 
                    ?>
                    <div class="d-flex flex-column flex-sm-row gap-3 align-items-start align-items-sm-center">
                        <div class="qr flex-shrink-0">
                            <img src="<?= htmlspecialchars($qr) ?>" alt="QR" class="img-fluid">
                        </div>
                        <div class="flex-grow-1">
                            <div class="tiny mb-2">
                                Secret 2FA : <code><?= htmlspecialchars($me['totp_secret']) ?></code>
                            </div>
                            <?php if (empty($me['require_2fa'])): ?>
                                <form method="post" class="mt-2">
                                    <input type="hidden" name="user_id" value="<?= htmlspecialchars($user['id'] ?? '') ?>">
                                    <div class="mb-2">
                                        <input 
                                            name="totp_code" 
                                            class="form-control form-control-sm" 
                                            placeholder="Code TOTP (6 chiffres)" 
                                            required
                                        >
                                    </div>
                                    <button class="btn btn-success btn-sm" name="enable_2fa">
                                        Activer 2FA
                                    </button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="mt-2">
                                    <input type="hidden" name="user_id" value="<?= htmlspecialchars($user['id'] ?? '') ?>">
                                    <button 
                                        class="btn btn-danger btn-sm" 
                                        name="disable_2fa" 
                                        onclick="return confirm('Désactiver 2FA ?')"
                                    >
                                        Désactiver 2FA
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="text-center">
                <a href="index.php?p=dashboard" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Retour au dashboard
                </a>
                <?php if (isset($user['role']) && $user['role'] === 'admin'): ?>
                    <a href="index.php?p=admin" class="btn btn-outline-primary">
                        <i class="bi bi-gear"></i> Panneau d'administration
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
