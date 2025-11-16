<nav class="navbar navbar-dark bg-dark shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php?p=dashboard">ᴿⱽᴺ Archive</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="text-muted small d-none d-sm-inline me-2">Bonjour, <?= htmlspecialchars($user['username']) ?></span>
            <button class="btn btn-sm btn-outline-secondary" id="openProfileModal" type="button">
                <i class="bi bi-person"></i> Profile
            </button>
            <button class="btn btn-sm btn-outline-secondary" type="button" onclick="logout()">
                Déconnexion
            </button>
        </div>
    </div>
</nav>