<?php
// S'assure que la variable $user est disponible.
$user = $user ?? current_user(null);
?>
<header class="navbar navbar-dark bg-dark shadow-sm sticky-top">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center" href="dashboard.php">
            <i class="bi bi-box-seam me-2"></i>
            <span>ᴿⱽᴺ Archive</span>
        </a>

        <?php if ($user): ?>
        <div class="d-flex align-items-center">
            <span class="navbar-text text-muted me-3 d-none d-sm-inline">
                Bonjour, <?= htmlspecialchars($user['username']) ?>
            </span>
            <div class="btn-group">
                <button class="btn btn-sm btn-outline-secondary" id="profile-button" type="button">
                    <i class="bi bi-person"></i> Profil
                </button>
                <a class="btn btn-sm btn-outline-secondary" href="logout.php">
                    <i class="bi bi-box-arrow-right"></i> Déconnexion
                </a>
            </div>
        </div>
        <?php endif; ?>
    </div>
</header>