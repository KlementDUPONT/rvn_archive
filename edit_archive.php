<?php
// edit_archive.php
// Page de modification d'une fiche existante

require_once __DIR__ . '/core/app.php';

require_login(null);
require_2fa(null);
$user = current_user(null);

// Vérifier si le 2FA est activé (les admins sont exemptés)
$has_2fa = ($user['role'] === 'admin') || (!empty($user['has_2fa']) && $user['has_2fa'] === true);

// Récupération de l'ID
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) {
    die("ID manquant.");
}

// Charger la fiche avec payload déchiffré
$archive = Archive::loadWithDecryptedPayload(null, $id);

if (!$archive) {
    die("Fiche introuvable.");
}

// Utiliser les données déjà déchiffrées
$isEncrypted = $archive['is_encrypted'] ?? false;
$decodedPayload = $archive['decoded_payload'] ?? [];

$initialJson = json_encode($decodedPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

// Charger modèles personnalisés
$templates = Archive::getCustomTemplates(null);

// --- Sauvegarde / mise à jour ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['json_data'])) {
    $json = trim($_POST['json_data']);
    $encrypt = isset($_POST['encrypt']);

    // Vérifier JSON valide
    $check = json_decode($json, true);
    if ($check === null && $json !== 'null') {
        $error = "Le JSON est invalide.";
    } else {
        // Utiliser Archive::update() qui gère le chiffrement
        $result = Archive::update(null, $id, $json, $encrypt);
        if ($result) {
            header("Location: index.php?p=dashboard");
            exit;
        } else {
            $error = "Erreur lors de la mise à jour.";
        }
    }
}

?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <title>Modifier fiche — ᴿⱽᴺ Archive</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">

    <style>
        .json-area{ font-family: ui-monospace, monospace; font-size:0.9rem; }
    </style>
</head>

<body>

<?php include __DIR__ . '/templates/topbar.php'; ?>
<?php 
if (!$has_2fa): 
  echo render_2fa_required_overlay(false);
endif; 
?>
<div class="container py-4" id="main-content" <?php if (!$has_2fa): ?>style="display: none;"<?php endif; ?>>
    <div class="row">
        <div class="col-lg-10 offset-lg-1">

            <div class="card p-3 mb-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="mb-0">Modifier fiche #<?= $archive['id'] ?></h4>
                        <div class="text-muted small">Dernière modification : <?= $archive['updated_at'] ?? "–" ?></div>
                    </div>
                    <a href="index.php?p=dashboard" class="btn btn-outline-secondary btn-sm">Retour</a>
                </div>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <!-- Sélecteur de modèle -->
            <div class="card p-3 mb-3">
                <label class="form-label">Charger un modèle personnalisé :</label>
                <select class="form-select mb-2" id="template_select" onchange="applyTemplate(this.value)">
                    <option value="">— Ne pas charger de modèle —</option>
                    <?php foreach ($templates as $t): ?>
                        <option value="<?= htmlspecialchars($t['json_data']) ?>">
                            <?= htmlspecialchars($t['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button class="btn btn-sm btn-outline-warning" onclick="resetToOriginal()">Réinitialiser au contenu original</button>
            </div>

            <!-- Formulaire principal -->
            <form method="post">

                <ul class="nav nav-tabs mb-3">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-formulaire" type="button">Formulaire</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-json" type="button">JSON</button>
                    </li>
                </ul>

                <div class="tab-content">

                    <!-- FORMULAIRE ÉTENDU -->
                    <div class="tab-pane fade show active" id="tab-formulaire">

                        <!-- Identité -->
                        <h5>Identité</h5>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><label class="form-label">Nom d'utilisateur</label><input id="f_identity_username" class="form-control" oninput="autoFill('identity.username', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Nom affiché</label><input id="f_identity_display" class="form-control" oninput="autoFill('identity.display_name', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Nom complet</label><input id="f_identity_full" class="form-control" oninput="autoFill('identity.full_name', this.value)"></div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><label class="form-label">Naissance</label><input type="date" id="f_identity_birth" class="form-control" oninput="autoFill('identity.birth_date', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Genre</label><input id="f_identity_gender" class="form-control" oninput="autoFill('identity.gender', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Nationalité</label><input id="f_identity_nat" class="form-control" oninput="autoFill('identity.nationality', this.value)"></div>
                        </div>

                        <hr>

                        <!-- Contacts -->
                        <h5>Contacts</h5>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><label class="form-label">Email</label><input id="f_contact_email" class="form-control" oninput="autoFill('contact.email', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Email secondaire</label><input id="f_contact_email2" class="form-control" oninput="autoFill('contact.secondary_email', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Téléphone</label><input id="f_contact_phone" class="form-control" oninput="autoFill('contact.phone', this.value)"></div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><label class="form-label">Discord</label><input id="f_contact_discord" class="form-control" oninput="autoFill('contact.discord', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Telegram</label><input id="f_contact_tele" class="form-control" oninput="autoFill('contact.telegram', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Signal</label><input id="f_contact_signal" class="form-control" oninput="autoFill('contact.signal', this.value)"></div>
                        </div>

                        <hr>

                        <!-- Adresse -->
                        <h5>Adresse & IP</h5>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><label class="form-label">IP principale</label><input id="f_addr_ip" class="form-control" oninput="autoFill('addresses.last_known_ip', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Pays</label><input id="f_addr_country" class="form-control" oninput="autoFill('addresses.geolocation.country', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Ville</label><input id="f_addr_city" class="form-control" oninput="autoFill('addresses.geolocation.city', this.value)"></div>
                        </div>

                        <hr>

                        <!-- Comptes -->
                        <h5>Comptes & Réseaux</h5>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6"><label class="form-label">Compte principal</label><input id="f_acc_main" class="form-control" oninput="autoFill('accounts.main_account', this.value)"></div>
                            <div class="col-md-6"><label class="form-label">Linked accounts</label><input id="f_acc_linked" class="form-control" oninput="autoList('accounts.linked_accounts', this.value)" placeholder="acc1;acc2"></div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><label class="form-label">Twitter</label><input id="f_acc_tw" class="form-control" oninput="autoFill('accounts.social_profiles.twitter', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Instagram</label><input id="f_acc_ig" class="form-control" oninput="autoFill('accounts.social_profiles.instagram', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">TikTok</label><input id="f_acc_tt" class="form-control" oninput="autoFill('accounts.social_profiles.tiktok', this.value)"></div>
                        </div>

                        <hr>

                        <!-- Devices -->
                        <h5>Appareils</h5>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><label class="form-label">Type</label><input id="f_dev_type" class="form-control" oninput="autoFill('devices.device_type', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">OS</label><input id="f_dev_os" class="form-control" oninput="autoFill('devices.operating_system', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Navigateur</label><input id="f_dev_browser" class="form-control" oninput="autoFill('devices.browser', this.value)"></div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6"><label class="form-label">User-Agent</label><input id="f_dev_ua" class="form-control" oninput="autoFill('devices.user_agent', this.value)"></div>
                            <div class="col-md-6"><label class="form-label">Langues (séparées par ,)</label><input id="f_dev_langs" class="form-control" oninput="autoList('devices.languages', this.value, ',')"></div>
                        </div>

                        <hr>

                        <!-- Notes / Metadata -->
                        <h5>Métadonnées</h5>

                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label">Consentement</label>
                                <select id="f_meta_consent" class="form-select" onchange="autoFill('metadata.consent', this.value === '1')">
                                    <option value="0">Non</option>
                                    <option value="1">Oui</option>
                                </select>
                            </div>
                            <div class="col-md-4"><label class="form-label">Source de collecte</label><input id="f_meta_source" class="form-control" oninput="autoFill('metadata.collection_source', this.value)"></div>
                            <div class="col-md-4"><label class="form-label">Date de collecte</label><input id="f_meta_date" type="date" class="form-control" oninput="autoFill('metadata.collection_date', this.value)"></div>
                        </div>

                        <label class="form-label">Tags (séparés par ;)</label>
                        <input id="f_meta_tags" class="form-control" oninput="autoList('metadata.tags', this.value, ';')">

                        <div class="mt-3">
                            <label class="form-label">Notes internes</label>
                            <textarea id="f_notes_internal" rows="4" class="form-control" oninput="autoFill('notes.internal_notes', this.value)"></textarea>
                        </div>

                    </div>

                    <!-- JSON -->
                    <div class="tab-pane fade" id="tab-json">
                        <textarea id="json_data" name="json_data" class="form-control json-area" rows="25"><?= htmlspecialchars($initialJson) ?></textarea>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-3 mt-3">
                    <label class="form-check">
                        <input type="checkbox" name="encrypt" value="1" class="form-check-input" <?php if($isEncrypted) echo "checked"; ?>>
                        <span class="form-check-label">Chiffrer AES-256</span>
                    </label>

                    <button class="btn btn-success ms-auto" type="submit">💾 Mettre à jour la fiche</button>
                </div>

            </form>

        </div>
    </div>
</div>


<script>
// =========== JSON sync helpers ============= //
function getJson() {
    try { return JSON.parse(document.getElementById('json_data').value); }
    catch(e) { return {}; }
}

function setJson(obj) {
    document.getElementById('json_data').value = JSON.stringify(obj, null, 4);
}

function autoFill(path, value) {
    let json = getJson();
    let parts = path.split('.');
    let ref = json;
    for (let i = 0; i < parts.length - 1; i++) {
        if (typeof ref[parts[i]] === "undefined") ref[parts[i]] = {};
        ref = ref[parts[i]];
    }
    ref[parts[parts.length - 1]] = value;
    setJson(json);
}

function autoList(path, value, sep=';') {
    let arr = value.split(sep).map(v => v.trim()).filter(Boolean);
    let json = getJson();
    let parts = path.split('.');
    let ref = json;
    for (let i = 0; i < parts.length - 1; i++) {
        if (!ref[parts[i]]) ref[parts[i]] = {};
        ref = ref[parts[i]];
    }
    ref[parts[parts.length - 1]] = arr;
    setJson(json);
}

// Appliquer un modèle personnalisé
function applyTemplate(jsonStr) {
    if (!jsonStr) return;
    try {
        let json = JSON.parse(jsonStr);
        setJson(json);
    } catch(e) {
        alert("Modèle invalide.");
    }
}

// Reset au JSON d'origine
function resetToOriginal() {
    setJson(<?= json_encode($decodedPayload, JSON_UNESCAPED_UNICODE) ?>);
}

// Remplir automatiquement les champs du formulaire depuis JSON
function hydrateForm() {
    let j = getJson();

    // Safe helper
    function val(path) {
        let parts = path.split('.');
        let ref = j;
        for (let p of parts) {
            if (!ref || typeof ref[p] === "undefined") return "";
            ref = ref[p];
        }
        if (Array.isArray(ref)) return ref.join(";");
        return ref;
    }

    document.getElementById('f_identity_username').value = val('identity.username');
    document.getElementById('f_identity_display').value = val('identity.display_name');
    document.getElementById('f_identity_full').value = val('identity.full_name');
    document.getElementById('f_identity_birth').value = val('identity.birth_date');
    document.getElementById('f_identity_gender').value = val('identity.gender');
    document.getElementById('f_identity_nat').value = val('identity.nationality');

    document.getElementById('f_contact_email').value = val('contact.email');
    document.getElementById('f_contact_email2').value = val('contact.secondary_email');
    document.getElementById('f_contact_phone').value = val('contact.phone');
    document.getElementById('f_contact_discord').value = val('contact.discord');
    document.getElementById('f_contact_tele').value = val('contact.telegram');
    document.getElementById('f_contact_signal').value = val('contact.signal');

    document.getElementById('f_addr_ip').value = val('addresses.last_known_ip');
    document.getElementById('f_addr_country').value = val('addresses.geolocation.country');
    document.getElementById('f_addr_city').value = val('addresses.geolocation.city');

    document.getElementById('f_acc_main').value = val('accounts.main_account');
    document.getElementById('f_acc_linked').value = val('accounts.linked_accounts');
    document.getElementById('f_acc_tw').value = val('accounts.social_profiles.twitter');
    document.getElementById('f_acc_ig').value = val('accounts.social_profiles.instagram');
    document.getElementById('f_acc_tt').value = val('accounts.social_profiles.tiktok');

    document.getElementById('f_dev_type').value = val('devices.device_type');
    document.getElementById('f_dev_os').value = val('devices.operating_system');
    document.getElementById('f_dev_browser').value = val('devices.browser');
    document.getElementById('f_dev_ua').value = val('devices.user_agent');
    document.getElementById('f_dev_langs').value = val('devices.languages').replace(/,/g, ',');

    document.getElementById('f_meta_consent').value = val('metadata.consent') ? "1" : "0";
    document.getElementById('f_meta_source').value = val('metadata.collection_source');
    document.getElementById('f_meta_date').value = val('metadata.collection_date');
    document.getElementById('f_meta_tags').value = val('metadata.tags');

    document.getElementById('f_notes_internal').value = val('notes.internal_notes');
}

window.onload = hydrateForm;
</script>
<script>
// Forcer l'activation du 2FA
var has2FA = <?php echo $has_2fa ? 'true' : 'false'; ?>;
if (!has2FA) {
  document.addEventListener('DOMContentLoaded', function() {
    var mainContent = document.getElementById('main-content');
    if (mainContent) {
      mainContent.remove();
    }
    var navbar = document.querySelector('nav.navbar');
    if (navbar) {
      navbar.remove();
    }
    document.body.style.overflow = 'hidden';
    document.addEventListener('click', function(e) {
      var target = e.target;
      while (target && target.tagName !== 'A') {
        target = target.parentElement;
      }
      if (target && target.tagName === 'A') {
        var href = target.getAttribute('href');
        if (href && !href.includes('admin_panel.php') && !href.includes('logout.php') && !href.startsWith('#')) {
          e.preventDefault();
          e.stopPropagation();
          return false;
        }
      }
    }, true);
    var originalPushState = history.pushState;
    history.pushState = function() {
      if (has2FA) {
        originalPushState.apply(history, arguments);
      }
    };
    var originalReplaceState = history.replaceState;
    history.replaceState = function() {
      if (has2FA) {
        originalReplaceState.apply(history, arguments);
      }
    };
    var check2FAInterval = setInterval(function() {
      fetch('api/check_2fa_status.php')
        .then(function(response) { return response.json(); })
        .then(function(data) {
          if (data.has_2fa) {
            clearInterval(check2FAInterval);
            location.reload();
          }
        })
        .catch(function(error) { console.error('Erreur:', error); });
    }, 3000);
  });
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
