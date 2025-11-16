<div class="container py-4">
    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <?php if (isset($msg) && $msg): ?>
                <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
            <?php endif; ?>
            
            <?php if (isset($err) && $err): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
            <?php endif; ?>

            <div class="card p-3 mb-3">
                <h5>Créer un utilisateur</h5>
                <form method="post">
                    <input type="hidden" name="create_user" value="1">
                    <div class="mb-2">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text"><?= defined('USERNAME_PREFIX') ? htmlspecialchars(USERNAME_PREFIX) : 'rvn_' ?></span>
                            <input 
                                name="username" 
                                class="form-control form-control-sm" 
                                placeholder="Nom utilisateur" 
                                required
                            >
                        </div>
                    </div>
                    <div class="mb-2">
                        <input 
                            id="newpass" 
                            name="password" 
                            type="password" 
                            class="form-control form-control-sm" 
                            placeholder="Mot de passe" 
                            required 
                            oninput="scorePassword(this.value,'newpass-strength')"
                        >
                        <div class="pw-strength mt-1">
                            <div id="newpass-strength" class="pw-bar pw-0"></div>
                        </div>
                        <div class="tiny text-muted">Force du mot de passe</div>
                    </div>
                    <div class="mb-2">
                        <select name="role" class="form-select form-select-sm">
                            <option value="user">user</option>
                            <option value="admin">admin</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Créer</button>
                </form>
            </div>
        </div>

        <div class="col-12 col-lg-8 json-viewer-wrapper flex-grow-1 p-0">
            <div class="json-viewer-header d-flex justify-content-between align-items-center flex-shrink-0">
                <small class="text-muted">Utilisateurs existants</small>
            </div>
            <div id="admin-users-table">
                <div class="table-responsive">
                    <form method="post" id="usersForm">
                        <table class="table table-dark table-striped table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Nom</th>
                                    <th>Rôle</th>
                                    <th>2FA</th>
                                    <th>Statut</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($users)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted">Aucun utilisateur</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($users as $u): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($u['id'] ?? '') ?></td>
                                            <td>
                                                <input 
                                                    type="text" 
                                                    name="username_<?= intval($u['id']) ?>" 
                                                    value="<?= htmlspecialchars($u['username'] ?? '') ?>" 
                                                    class="form-control form-control-sm" 
                                                    data-original-username="<?= htmlspecialchars($u['username'] ?? '') ?>" 
                                                    data-user-id="<?= intval($u['id']) ?>" 
                                                    oninput="checkUserChanges(<?= intval($u['id']) ?>)"
                                                >
                                            </td>
                                            <td>
                                                <select 
                                                    name="role_<?= intval($u['id']) ?>" 
                                                    class="form-select form-select-sm" 
                                                    data-original-role="<?= htmlspecialchars($u['role'] ?? '') ?>" 
                                                    data-user-id="<?= intval($u['id']) ?>" 
                                                    onchange="checkUserChanges(<?= intval($u['id']) ?>)"
                                                >
                                                    <option value="user" <?= ($u['role'] ?? '') === 'user' ? 'selected' : '' ?>>
                                                        user
                                                    </option>
                                                    <option value="admin" <?= ($u['role'] ?? '') === 'admin' ? 'selected' : '' ?>>
                                                        admin
                                                    </option>
                                                </select>
                                            </td>
                                            <td class="tiny text-center">
                                                <?= !empty($u['require_2fa']) ? '✅' : '—' ?>
                                            </td>
                                            <td class="tiny text-center">
                                                <?php if (!empty($u['banned']) && $u['banned'] == 1): ?>
                                                    <span class="badge bg-danger">Banni</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Actif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="d-flex flex-column flex-md-row gap-2 align-items-start justify-content-between">
                                                    <div style="max-width:100%; min-width:200px; flex-grow: 1;">
                                                        <div class="input-group input-group-sm">
                                                            <input 
                                                                name="new_password_<?= intval($u['id']) ?>" 
                                                                placeholder="Nouveau mot de passe" 
                                                                class="form-control form-control-sm" 
                                                                type="password" 
                                                                data-user-id="<?= intval($u['id']) ?>" 
                                                                oninput="scorePassword(this.value,'strength-<?= intval($u['id']) ?>'); togglePasswordStrength(<?= intval($u['id']) ?>, this.value); checkUserChanges(<?= intval($u['id']) ?>);"
                                                            >
                                                            <button 
                                                                class="btn btn-sm btn-warning" 
                                                                name="change_password_user" 
                                                                value="<?= intval($u['id']) ?>" 
                                                                onclick="document.getElementById('usersForm').action='';"
                                                            >
                                                                OK
                                                            </button>
                                                        </div>
                                                        <div class="pw-strength mt-1" id="pw-strength-<?= intval($u['id']) ?>" style="display:none;">
                                                            <div id="strength-<?= intval($u['id']) ?>" class="pw-bar pw-0"></div>
                                                        </div>
                                                    </div>

                                                    <div class="d-flex gap-2 flex-wrap ms-auto">
                                                        <button 
                                                            class="btn btn-sm btn-outline-secondary save-btn-<?= intval($u['id']) ?>" 
                                                            type="submit" 
                                                            name="update_user" 
                                                            value="<?= intval($u['id']) ?>" 
                                                            title="Sauvegarder" 
                                                            style="display:none;"
                                                        >
                                                            <i class="bi bi-floppy"></i>
                                                        </button>

                                                        <?php if (isset($user['id']) && $u['id'] != $user['id']): ?>
                                                            <?php if (empty($u['banned']) || $u['banned'] == 0): ?>
                                                                <form method="post" style="display:inline" onsubmit="return confirm('Bannir cet utilisateur ? Il sera immédiatement déconnecté.');">
                                                                    <button 
                                                                        class="btn btn-sm btn-warning" 
                                                                        name="ban_user" 
                                                                        value="<?= intval($u['id']) ?>" 
                                                                        title="Bannir"
                                                                    >
                                                                        <i class="bi bi-ban"></i>
                                                                    </button>
                                                                </form>
                                                            <?php else: ?>
                                                                <form method="post" style="display:inline">
                                                                    <button 
                                                                        class="btn btn-sm btn-success" 
                                                                        name="unban_user" 
                                                                        value="<?= intval($u['id']) ?>" 
                                                                        title="Débannir"
                                                                    >
                                                                        <i class="bi bi-check-circle"></i>
                                                                    </button>
                                                                </form>
                                                            <?php endif; ?>
                                                            <button 
                                                                class="btn btn-sm btn-danger" 
                                                                name="delete_user" 
                                                                value="<?= intval($u['id']) ?>" 
                                                                onclick="return confirm('Supprimer utilisateur ?')" 
                                                                title="Supprimer"
                                                            >
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>

                                                <?php if (isset($user['id']) && $u['id'] == $user['id']): ?>
                                                    <div class="mt-2 tiny d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2" data-user-id="<?= intval($u['id']) ?>" data-2fa-secret-block>
                                                        <div>
                                                            <?php if (empty($u['totp_secret'])): ?>
                                                                <form method="post" style="display:inline">
                                                                    <input type="hidden" name="user_id" value="<?= intval($u['id']) ?>">
                                                                    <button class="btn btn-sm btn-outline-secondary" name="init_2fa">
                                                                        Générer 2FA
                                                                    </button>
                                                                </form>
                                                            <?php else: ?>
                                                                <span class="d-block d-sm-inline">
                                                                    Secret : <code class="text-break"><?= htmlspecialchars($u['totp_secret']) ?></code>
                                                                </span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="d-flex flex-wrap gap-2">
                                                            <?php if (!empty($u['totp_secret'])): ?>
                                                                <?php if (!empty($u['require_2fa'])): ?>
                                                                    <form method="post" style="display:inline">
                                                                        <input type="hidden" name="user_id" value="<?= intval($u['id']) ?>">
                                                                        <button 
                                                                            class="btn btn-sm btn-danger" 
                                                                            name="disable_2fa" 
                                                                            onclick="return confirm('Désactiver 2FA ?')"
                                                                        >
                                                                            Désactiver
                                                                        </button>
                                                                    </form>
                                                                <?php else: ?>
                                                                    <form method="post" class="d-flex gap-2 flex-wrap" style="display:inline-flex;">
                                                                        <input type="hidden" name="user_id" value="<?= intval($u['id']) ?>">
                                                                        <input 
                                                                            name="totp_code" 
                                                                            placeholder="TOTP" 
                                                                            class="form-control form-control-sm" 
                                                                            style="width:90px;"
                                                                        >
                                                                        <button class="btn btn-sm btn-success" name="enable_2fa">
                                                                            Activer
                                                                        </button>
                                                                    </form>
                                                                <?php endif; ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row g-3 mt-3">
        <div class="col-12">
            <div id="admin-actions" class="card p-3">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="mb-0">Actions rapides</h5>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="index.php?p=raf" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-envelope-paper"></i> Envoyer une invite
                        </a>
                        <a href="index.php?p=dashboard" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-speedometer2"></i> Dashboard
                        </a>
                        <form method="post" onsubmit="return confirm('Supprimer tous les logs ?');" class="d-inline">
                            <button type="submit" class="btn btn-sm btn-outline-danger" name="clear_logs" value="1">
                                <i class="bi bi-trash"></i> Vider journal
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row g-3 mt-3">
        <div class="col-12">
            <div id="admin-audit-log" class="card p-3">
                <h5>Journal d'audit (dernières actions)</h5>
                <small class="tiny">Les actions sensibles sont tracées ici.</small>
                <div class="mt-3" style="max-height: 400px; overflow-y: auto;">
                    <?php if (empty($logs)): ?>
                        <p class="text-muted small">Aucun log disponible.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-dark table-striped mb-0">
                                <thead>
                                    <tr>
                                        <th class="small">Date/Heure</th>
                                        <th class="small">Acteur</th>
                                        <th class="small">Utilisateur</th>
                                        <th class="small">Action</th>
                                        <th class="small">Détails</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($logs as $l): ?>
                                        <tr>
                                            <td class="small text-nowrap"><?= htmlspecialchars($l['created_at'] ?? '') ?></td>
                                            <td class="small"><?= htmlspecialchars($l['actor_username'] ?? ($l['actor_id'] ?? '—')) ?></td>
                                            <td class="small"><?= htmlspecialchars($l['user_username'] ?? ($l['user_id'] ?? '—')) ?></td>
                                            <td class="small"><code><?= htmlspecialchars($l['action'] ?? '—') ?></code></td>
                                            <td class="small"><?= htmlspecialchars($l['details'] ?? '') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
