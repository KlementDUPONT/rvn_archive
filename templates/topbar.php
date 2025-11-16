<?php $user = $user ?? current_user(null); ?>
<nav class="navbar navbar-dark bg-dark shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php?p=dashboard">ᴿⱽᴺ Archive</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="text-muted small d-none d-sm-inline me-2">Bonjour, <?=htmlspecialchars($user['username'])?></span>
            <button class="btn btn-sm btn-outline-secondary" id="openProfileModal" type="button">
                <i class="bi bi-person"></i> Profile
            </button>
            <a class="btn btn-sm btn-outline-secondary" href="index.php?p=logout">Déconnexion</a>
        </div>
    </div>
</nav>