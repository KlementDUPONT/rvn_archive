<div class="container py-4">
    <div class="row">
        <div class="col-12 col-lg-8 mx-auto">
            <div class="card p-3 mb-3">
                <h5>Générer une invitation</h5>
                
                <?php if (isset($msg) && $msg): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
                <?php endif; ?>
                
                <?php if (isset($err) && $err): ?>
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
                
                <?php if (isset($inviteLink) && $inviteLink): ?>
                    <div class="mt-3 p-3 bg-dark rounded">
                        <label class="form-label small text-muted">Lien d'invitation :</label>
                        <div class="input-group">
                            <input 
                                type="text" 
                                class="form-control" 
                                value="<?= htmlspecialchars($inviteLink) ?>" 
                                id="inviteLink" 
                                readonly
                            >
                            <button 
                                class="btn btn-outline-secondary" 
                                type="button" 
                                onclick="copyInviteLink()"
                            >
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
                                        <td>
                                            <code class="small"><?= htmlspecialchars(substr($inv['token'] ?? '', 0, 16)) ?>...</code>
                                        </td>
                                        <td><?= htmlspecialchars($inv['created_by_name'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($inv['created_at'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($inv['expires_at'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($inv['used_by_name'] ?? '—') ?></td>
                                        <td>
                                            <?php
                                            $now = time();
                                            $expires = strtotime($inv['expires_at'] ?? '');
                                            if (!empty($inv['used_at'])): 
                                            ?>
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
                <a href="index.php?p=admin" class="btn btn-outline-secondary">
                    ← Retour à l'admin
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function copyInviteLink() {
    const input = document.getElementById('inviteLink');
    if (!input) return;
    
    input.select();
    input.setSelectionRange(0, 99999);
    document.execCommand('copy');
    
    const btn = event.target.closest('button');
    if (!btn) return;
    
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
