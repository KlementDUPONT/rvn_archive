<?php
// Forcer l'encodage UTF-8
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__.'/core/db.php';
require_once __DIR__.'/core/auth.php';
require_once __DIR__.'/includes/helpers.php';
require_login($pdo);
require_2fa($pdo); // Bloquer l'accès si le 2FA n'est pas activé
$user = current_user($pdo);
// Les données seront chargées via AJAX

// Vérifier si le 2FA est activé (les admins sont exemptés)
$has_2fa = ($user['role'] === 'admin') || (!empty($user['has_2fa']) && $user['has_2fa'] === true);
?><!doctype html>
<html lang="fr" data-bs-theme="dark">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ᴿⱽᴺ Archive — Dashboard</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link rel="stylesheet" href="assets/css/app.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-tomorrow.min.css" rel="stylesheet">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
</head>
<body data-user-role="<?=htmlspecialchars($user['role'])?>">
<?php include __DIR__.'/templates/partials/navigation.php'; ?>
<?php 
require_once __DIR__ . '/includes/helpers.php';
if (!$has_2fa): 
  echo render_2fa_required_overlay(false);
endif; 
?>
<div class="container-fluid flex-grow-1 d-flex flex-column dashboard-container" id="main-content" <?php if (!$has_2fa): ?>style="display: none;"<?php endif; ?>>
  <!-- Bouton de test temporaire -->
  <div class="alert alert-warning alert-dismissible fade show m-2" role="alert" style="position: fixed; top: 60px; right: 10px; z-index: 9999; max-width: 300px;">
    <button type="button" class="btn btn-sm btn-warning" id="testProfileModal2">🧪 Test Profile Modal</button>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
  <div class="row flex-grow-1 dashboard-row">
    <div class="d-flex flex-column dashboard-col-left" id="dashboard-col-left">
      <!-- Liste des archives -->
      <div class="card p-3 d-flex flex-column flex-grow-1 archive-list-card">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 flex-shrink-0">
          <h5 class="mb-0">Archives <span class="badge badge-sm archive-count-badge" id="archive-count" style="font-size: 0.65rem; padding: 0.15rem 0.4rem;">0</span></h5>
          <div class="d-flex gap-2">
            <button class="btn btn-sm btn-outline-primary" id="sort-archives-btn" onclick="toggleSortArchives()" title="Trier les archives">
              <i class="bi bi-sort-alpha-down" id="sort-icon"></i>
            </button>
            <?php if ($user['role'] === 'admin'): ?>
            <a class="btn btn-sm btn-outline-primary" href="admin_panel.php">Admin</a>
            <?php endif; ?>
          </div>
        </div>
        <hr class="flex-shrink-0">
        <div class="mb-3 flex-shrink-0">
          <input type="text" id="archiveSearch" class="form-control form-control-sm" placeholder="Rechercher une archive..." autocomplete="off">
        </div>
        <div class="list-group list-group-flush archive-list archive-list-scrollable flex-grow-1 archive-list-container" id="archive-list-container">
          <div id="archive-list-loading" class="text-muted small p-2">Chargement...</div>
          <div id="noResults" class="text-muted small p-2" style="display:none;">Aucune archive trouvée.</div>
        </div>
        </div>

      <!-- Formulaire d'import -->
      <div class="card p-3 flex-shrink-0">
        <a href="create_archive.php" class="btn btn-outline-primary btn-sm w-100 mb-3">
            ➕ Nouvelle fiche
        </a>
        <h6 class="mb-3">Importer (JSON/CSV/TXT)</h6>
        <form method="post" enctype="multipart/form-data" action="includes/import.php">
          <div class="mb-2"><input type="file" name="file" accept=".json,.csv,.txt" required class="form-control form-control-sm"></div>
          <div class="mb-2"><input name="title" placeholder="Titre (ex: export 2025-11-12)" class="form-control form-control-sm"></div>
          <div class="mb-2 d-flex flex-column flex-sm-row gap-2">
            <label class="form-check"><input class="form-check-input" type="checkbox" name="sanitize" checked> Masquer sens.</label>
            <label class="form-check"><input class="form-check-input" type="checkbox" name="encrypt" checked> Chiffrer stockage</label>
          </div>
          <div><button class="btn btn-outline-success btn-sm w-100">Prévisualiser l'import</button></div>
        </form>
      </div>

      <!-- Actions rapides -->
      <div class="card p-3 flex-shrink-0">
        <h6 class="mb-3">Actions rapides</h6>
        <div class="d-grid gap-2">
          <a class="btn btn-outline-secondary btn-sm" href="includes/export.php?format=json">Exporter tout (JSON)</a>
          <a class="btn btn-outline-secondary btn-sm" href="includes/export.php?format=csv">Exporter tout (CSV)</a>
        </div>
      </div>
    </div>

    <!-- Handle de redimensionnement -->
    <div class="dashboard-resizer" id="dashboard-resizer"></div>

    <div class="d-flex flex-column dashboard-col-right" id="dashboard-col-right">
      <div class="card p-3 d-flex flex-column flex-grow-1 archive-detail-container" id="archive-detail-container">
        <div id="archive-detail-empty" class="text-muted text-center p-5">
          <p>Sélectionnez une archive pour voir les détails</p>
        </div>
        <div id="archive-detail-content" class="d-flex flex-column archive-detail-content" style="display: none;">
          <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-3 flex-shrink-0">
            <h4 class="mb-2 mb-md-0" id="archive-detail-title">Détail d'archive</h4>
            <div class="small text-muted" id="archive-detail-date">Créé: —</div>
          </div>
          <hr class="flex-shrink-0">
          <h6 class="flex-shrink-0">Notes Interne</h6>
          <pre class="small bg-transparent border-0 p-0 flex-shrink-0 archive-internal-notes" id="archive-internal-notes">—</pre>
          <hr class="flex-shrink-0">
          <div class="mb-2 d-flex align-items-center justify-content-end gap-3 flex-shrink-0">
            <span class="small text-muted">Vue JSON</span>
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" role="switch" id="switch-view-mode" onchange="toggleViewMode()">
              <label class="form-check-label" for="switch-view-mode" style="cursor: pointer;">
                Vue HTML
              </label>
            </div>
          </div>
          
          <!-- Vue JSON -->
          <div class="json-viewer-wrapper d-flex flex-column flex-grow-1" id="json-view" style="display: flex; min-height: 0; flex: 1 1 auto;border-top-left-radius: 5px;border-top-right-radius: 5px;border-bottom-left-radius: 5px;border-bottom-right-radius: 5px;">
            <div class="json-viewer-header d-flex justify-content-between align-items-center flex-shrink-0">
              <small class="text-muted">Format JSON</small>
            </div>
            <div class="json-viewer-container">
              <pre class="json-code"><code class="language-json" id="json-content">{}</code></pre>
            </div>
          </div>
          
          <!-- Vue HTML Bootstrap -->
          <div class="html-viewer-wrapper d-flex flex-column flex-grow-1" id="html-view" style="display:none; min-height: 0; flex: 1 1 auto;border-top-left-radius: 5px;border-top-right-radius: 5px;">
            <div class="json-viewer-header d-flex justify-content-between align-items-center flex-shrink-0">
              <small class="text-muted">Format HTML Bootstrap</small>
            </div>
            <div class="html-viewer-container oathnet-style">
              <div id="html-content">
                <!-- Le contenu sera chargé via AJAX -->
              </div>
            </div>
          </div>
          <div class="mt-3 d-flex gap-2 archive-actions" id="archive-actions" style="display: none;">
            <a class="btn btn-sm btn-outline-primary" href="#" id="btn-edit-archive">Modifier / Annoter</a>
            <div class="d-flex gap-2 archive-actions-center">
              <a class="btn btn-sm btn-outline-secondary" href="#" id="btn-export-json">Exporter JSON</a>
              <a class="btn btn-sm btn-outline-secondary" href="#" id="btn-export-csv">CSV</a>
            </div>
            <form method="post" onsubmit="return confirm('Supprimer cette archive ?');" action="delete_archive.php" id="form-delete-archive" class="ms-auto">
              <input type="hidden" name="id" id="delete-archive-id" value="">
              <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
            </form>
          </div>
        </div>
    </div>
  </div>
</div>

<!-- Menu contextuel (placé directement dans le body pour être flottant) -->
<div id="context-menu" class="context-menu" style="display: none;">
  <div class="context-menu-item" data-action="edit-title">
    <i class="bi bi-pencil"></i> Modifier le titre
  </div>
  <div class="context-menu-item" data-action="edit-notes">
    <i class="bi bi-sticky"></i> Modifier la note
  </div>
  <div class="context-menu-item context-menu-divider"></div>
  <div class="context-menu-item context-menu-danger" data-action="delete">
    <i class="bi bi-trash"></i> Supprimer la fiche
  </div>
</div>

<!-- Modal Profile -->
<div class="modal fade" id="profileModal" tabindex="-1" aria-labelledby="profileModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered">
    <div class="modal-content shadow-lg">
      <div class="modal-header border-0 pb-0">
        <div class="w-100 text-center mb-4">
          <i class="bi bi-person-circle" style="font-size: 4rem; color: #ffc107;"></i>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body pt-0 px-4 pb-4" id="profileModalBody">
        <div class="text-center py-4">
          <div class="spinner-border text-warning" role="status">
            <span class="visually-hidden">Chargement...</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-core.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/autoloader/prism-autoloader.min.js"></script>
<script>
// Masquer le bouton Profile si l'utilisateur est admin
// Supprimer les éléments spécifiques si l'utilisateur n'est pas admin
document.addEventListener('DOMContentLoaded', function() {
    const userRole = document.body.getAttribute('data-user-role');
    
    // Attendre un peu pour s'assurer que tous les event listeners sont attachés
    setTimeout(function() {
        if (userRole === 'admin') {
            const profileButton = document.getElementById('openProfileModal');
            if (profileButton) {
                profileButton.remove();
            }
        }
    }, 200);
    
    if (userRole !== 'admin') {
        // Si l'utilisateur n'est pas admin, supprimer les éléments spécifiques
        
        // Supprimer la div archive-actions
        const archiveActions = document.getElementById('archive-actions');
        if (archiveActions) {
            archiveActions.remove();
        }
        
        // Supprimer la div "Actions rapides" (chercher toutes les cards et trouver celle avec "Actions rapides")
        const allCards = document.querySelectorAll('.card.p-3.flex-shrink-0');
        allCards.forEach(function(card) {
            const h6 = card.querySelector('h6');
            if (h6 && h6.textContent.trim() === 'Actions rapides') {
                card.remove();
            }
        });
        
        // Supprimer la div avec "Nouvelle fiche" et le formulaire d'import
        const allCards2 = document.querySelectorAll('.card.p-3.flex-shrink-0');
        allCards2.forEach(function(card) {
            const nouvelleFiche = card.querySelector('a[href="create_archive.php"]');
            const importForm = card.querySelector('form[action="includes/import.php"]');
            if (nouvelleFiche || importForm) {
                card.remove();
            }
        });
    }
});

// Redimensionnement des colonnes
document.addEventListener('DOMContentLoaded', function() {
    const resizer = document.getElementById('dashboard-resizer');
    const leftCol = document.getElementById('dashboard-col-left');
    const rightCol = document.getElementById('dashboard-col-right');
    const container = document.querySelector('.dashboard-row');
    
    if (!resizer || !leftCol || !rightCol || !container) {
        return;
    }
    
    let isResizing = false;
    let startX = 0;
    let startLeftWidth = 0;
    let animationFrame = null;
    
    // Sauvegarder la largeur dans localStorage
    function saveWidth(width) {
        try {
            localStorage.setItem('dashboard-left-width', width);
        } catch (e) {
            // Ignorer les erreurs de localStorage
        }
    }
    
    // Charger la largeur sauvegardée
    function loadWidth() {
        try {
            const savedWidth = localStorage.getItem('dashboard-left-width');
            if (savedWidth) {
                leftCol.style.flex = '0 0 ' + savedWidth + '%';
            }
        } catch (e) {
            // Ignorer les erreurs de localStorage
        }
    }
    
    // Charger la largeur au démarrage
    loadWidth();
    
    // Fonction de redimensionnement optimisée avec requestAnimationFrame
    function resize(e) {
        if (!isResizing) return;
        
        if (animationFrame) {
            cancelAnimationFrame(animationFrame);
        }
        
        animationFrame = requestAnimationFrame(function() {
            const containerWidth = container.offsetWidth;
            const clientX = e.touches ? e.touches[0].clientX : e.clientX;
            const deltaX = clientX - startX;
            const newLeftWidth = startLeftWidth + deltaX;
            
            // Calculer le pourcentage
            const leftPercent = (newLeftWidth / containerWidth) * 100;
            const minPercent = (200 / containerWidth) * 100; // min-width: 200px
            const maxPercent = 50; // max-width: 50%
            
            // Limiter entre min et max
            const clampedPercent = Math.max(minPercent, Math.min(maxPercent, leftPercent));
            
            // Appliquer la nouvelle largeur sans transition pendant le drag
            leftCol.style.transition = 'none';
            leftCol.style.flex = '0 0 ' + clampedPercent + '%';
        });
        
        e.preventDefault();
    }
    
    // Démarrer le redimensionnement
    resizer.addEventListener('mousedown', function(e) {
        isResizing = true;
        startX = e.clientX;
        startLeftWidth = leftCol.offsetWidth;
        leftCol.style.transition = 'none';
        document.body.style.cursor = 'col-resize';
        document.body.style.userSelect = 'none';
        document.body.style.pointerEvents = 'none';
        leftCol.style.pointerEvents = 'auto';
        rightCol.style.pointerEvents = 'auto';
        e.preventDefault();
    });
    
    // Redimensionner pendant le drag
    document.addEventListener('mousemove', resize);
    
    // Arrêter le redimensionnement
    document.addEventListener('mouseup', function() {
        if (isResizing) {
            isResizing = false;
            if (animationFrame) {
                cancelAnimationFrame(animationFrame);
            }
            leftCol.style.transition = '';
            document.body.style.cursor = '';
            document.body.style.userSelect = '';
            document.body.style.pointerEvents = '';
            leftCol.style.pointerEvents = '';
            rightCol.style.pointerEvents = '';
            
            // Sauvegarder la largeur
            const containerWidth = container.offsetWidth;
            const leftPercent = (leftCol.offsetWidth / containerWidth) * 100;
            saveWidth(leftPercent);
        }
    });
    
    // Gérer le touch pour les appareils tactiles
    resizer.addEventListener('touchstart', function(e) {
        isResizing = true;
        startX = e.touches[0].clientX;
        startLeftWidth = leftCol.offsetWidth;
        leftCol.style.transition = 'none';
        document.body.style.userSelect = 'none';
        e.preventDefault();
    });
    
    document.addEventListener('touchmove', resize);
    
    document.addEventListener('touchend', function() {
        if (isResizing) {
            isResizing = false;
            if (animationFrame) {
                cancelAnimationFrame(animationFrame);
            }
            leftCol.style.transition = '';
            document.body.style.userSelect = '';
            
            const containerWidth = container.offsetWidth;
            const leftPercent = (leftCol.offsetWidth / containerWidth) * 100;
            saveWidth(leftPercent);
        }
    });
});

// Forcer l'activation du 2FA
var has2FA = <?php echo $has_2fa ? 'true' : 'false'; ?>;
if (!has2FA) {
  // Supprimer complètement le contenu principal et la navbar du DOM
  document.addEventListener('DOMContentLoaded', function() {
    var mainContent = document.getElementById('main-content');
    if (mainContent) {
      mainContent.remove();
    }
    
    // Supprimer la navbar
    var navbar = document.querySelector('nav.navbar');
    if (navbar) {
      navbar.remove();
    }
    
    // Empêcher toute interaction avec le contenu
    document.body.style.overflow = 'hidden';
    
    // Bloquer toutes les navigations vers d'autres URLs
    document.addEventListener('click', function(e) {
      var target = e.target;
      // Vérifier si c'est un lien (sauf ceux autorisés)
      while (target && target.tagName !== 'A') {
        target = target.parentElement;
      }
      if (target && target.tagName === 'A') {
        var href = target.getAttribute('href');
        // Autoriser seulement les liens vers admin_panel.php et logout.php
        if (href && !href.includes('admin_panel.php') && !href.includes('logout.php') && !href.startsWith('#')) {
          e.preventDefault();
          e.stopPropagation();
          return false;
        }
      }
    }, true);
    
    // Bloquer les changements d'URL via JavaScript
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
    
    // Vérifier périodiquement si le 2FA a été activé
    var check2FAInterval = setInterval(function() {
      fetch('api/check_2fa_status.php')
        .then(function(response) {
          return response.json();
        })
        .then(function(data) {
          if (data.has_2fa) {
            clearInterval(check2FAInterval);
            location.reload();
          }
        })
        .catch(function(error) {
          console.error('Erreur lors de la vérification du statut 2FA:', error);
        });
    }, 3000); // Vérifier toutes les 3 secondes
  });
}

// Gestion de la modale Profile
document.addEventListener('DOMContentLoaded', function() {
  // Vérifier que Bootstrap est chargé
  if (typeof bootstrap === 'undefined') {
    console.error('Bootstrap n\'est pas chargé');
    return;
  }
  
  var profileModalElement = document.getElementById('profileModal');
  if (!profileModalElement) {
    console.error('Modal Profile non trouvée');
    return;
  }
  
  var profileModal = new bootstrap.Modal(profileModalElement);
  var profileModalBody = document.getElementById('profileModalBody');
  
  console.log('Modal Profile initialisée');
  
  // Fonction pour charger le contenu du profil
  function loadProfileContent() {
    if (!profileModalBody) return;
    profileModalBody.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Chargement...</span></div></div>';
    
    fetch('api/get_profile_content.php')
      .then(function(response) {
        return response.json();
      })
      .then(function(data) {
        if (data.error) {
          profileModalBody.innerHTML = '<div class="alert alert-danger">' + data.error + '</div>';
        } else {
          profileModalBody.innerHTML = data.html;
          initProfileForms();
        }
      })
      .catch(function(error) {
        console.error('Erreur lors du chargement du profil:', error);
        profileModalBody.innerHTML = '<div class="alert alert-danger">Erreur lors du chargement du profil.</div>';
      });
  }
  
  // Fonction pour initialiser les formulaires du profil
  function initProfileForms() {
    // Fonction scorePassword (si pas déjà définie)
    if (typeof scorePassword === 'undefined') {
      window.scorePassword = function(pw, id) {
        let score = 0;
        if (pw.length >= 8) score++;
        if (pw.length >= 12) score++;
        if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score++;
        if (/[0-9]/.test(pw)) score++;
        if (/[^a-zA-Z0-9]/.test(pw)) score++;
        const bar = document.getElementById(id);
        if (bar) {
          bar.className = 'pw-bar pw-' + Math.min(score, 3);
        }
      };
    }
    
    // Gérer le formulaire de changement de mot de passe
    var changePasswordForm = document.getElementById('changePasswordForm');
    if (changePasswordForm) {
      changePasswordForm.addEventListener('submit', function(e) {
        e.preventDefault();
        var formData = new FormData(this);
        
        fetch('api/profile_action.php', {
          method: 'POST',
          body: formData
        })
        .then(function(response) {
          return response.json();
        })
        .then(function(data) {
          if (data.success) {
            var alert = document.createElement('div');
            alert.className = 'alert alert-success alert-dismissible fade show';
            alert.innerHTML = data.message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
            profileModalBody.insertBefore(alert, profileModalBody.firstChild);
            this.reset();
            setTimeout(function() {
              loadProfileContent();
            }, 1000);
          } else {
            var alert = document.createElement('div');
            alert.className = 'alert alert-danger alert-dismissible fade show';
            alert.innerHTML = data.message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
            profileModalBody.insertBefore(alert, profileModalBody.firstChild);
          }
        }.bind(this))
        .catch(function(error) {
          console.error('Erreur:', error);
          var alert = document.createElement('div');
          alert.className = 'alert alert-danger alert-dismissible fade show';
          alert.innerHTML = 'Erreur lors de la modification du mot de passe.<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
          profileModalBody.insertBefore(alert, profileModalBody.firstChild);
        });
      });
    }
    
    // Gérer le formulaire d'initialisation 2FA
    var init2faForm = document.getElementById('init2faForm');
    if (init2faForm) {
      init2faForm.addEventListener('submit', function(e) {
        e.preventDefault();
        var formData = new FormData(this);
        
        fetch('api/profile_action.php', {
          method: 'POST',
          body: formData
        })
        .then(function(response) {
          return response.json();
        })
        .then(function(data) {
          if (data.success) {
            loadProfileContent();
          } else {
            var alert = document.createElement('div');
            alert.className = 'alert alert-danger alert-dismissible fade show';
            alert.innerHTML = data.message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
            profileModalBody.insertBefore(alert, profileModalBody.firstChild);
          }
        })
        .catch(function(error) {
          console.error('Erreur:', error);
        });
      });
    }
    
    // Gérer le formulaire d'activation 2FA
    var enable2faForm = document.getElementById('enable2faForm');
    if (enable2faForm) {
      enable2faForm.addEventListener('submit', function(e) {
        e.preventDefault();
        var formData = new FormData(this);
        
        fetch('api/profile_action.php', {
          method: 'POST',
          body: formData
        })
        .then(function(response) {
          return response.json();
        })
        .then(function(data) {
          if (data.success) {
            var alert = document.createElement('div');
            alert.className = 'alert alert-success alert-dismissible fade show';
            alert.innerHTML = data.message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
            profileModalBody.insertBefore(alert, profileModalBody.firstChild);
            setTimeout(function() {
              loadProfileContent();
              location.reload(); // Recharger pour mettre à jour le statut 2FA
            }, 1000);
          } else {
            var alert = document.createElement('div');
            alert.className = 'alert alert-danger alert-dismissible fade show';
            alert.innerHTML = data.message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
            profileModalBody.insertBefore(alert, profileModalBody.firstChild);
          }
        })
        .catch(function(error) {
          console.error('Erreur:', error);
        });
    }
    
    // Gérer le formulaire de désactivation 2FA
    var disable2faForm = document.getElementById('disable2faForm');
    if (disable2faForm) {
      disable2faForm.addEventListener('submit', function(e) {
        e.preventDefault();
        if (!confirm('Désactiver 2FA ?')) {
          return;
        }
        var formData = new FormData(this);
        
        fetch('api/profile_action.php', {
          method: 'POST',
          body: formData
        })
        .then(function(response) {
          return response.json();
        })
        .then(function(data) {
          if (data.success) {
            var alert = document.createElement('div');
            alert.className = 'alert alert-success alert-dismissible fade show';
            alert.innerHTML = data.message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
            profileModalBody.insertBefore(alert, profileModalBody.firstChild);
            setTimeout(function() {
              loadProfileContent();
            }, 1000);
          } else {
            var alert = document.createElement('div');
            alert.className = 'alert alert-danger alert-dismissible fade show';
            alert.innerHTML = data.message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
            profileModalBody.insertBefore(alert, profileModalBody.firstChild);
          }
        })
        .catch(function(error) {
          console.error('Erreur:', error);
        });
      });
    }
  }
  
  // Fonction pour ouvrir la modale Profile
  function openProfileModal() {
    console.log('Ouverture de la modale Profile');
    try {
      loadProfileContent();
      profileModal.show();
      console.log('Modale Profile ouverte avec succès');
    } catch (error) {
      console.error('Erreur lors de l\'ouverture de la modale:', error);
      alert('Erreur: ' + error.message);
    }
  }
  
  // Fonction pour configurer les boutons de test
  function setupTestButtons() {
    // Bouton de test dans le topbar
    var testBtn = document.getElementById('testProfileModal');
    if (testBtn) {
      testBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        console.log('Bouton TEST (topbar) cliqué');
        console.log('profileModal existe?', typeof profileModal !== 'undefined');
        console.log('profileModalElement existe?', profileModalElement !== null);
        try {
          openProfileModal();
        } catch (error) {
          console.error('Erreur dans le bouton de test:', error);
          alert('Erreur: ' + error.message);
        }
        return false;
      });
      console.log('Bouton TEST (topbar) configuré');
    } else {
      console.warn('Bouton TEST (topbar) non trouvé');
    }
    
    // Bouton de test dans le dashboard (fixe)
    var testBtn2 = document.getElementById('testProfileModal2');
    if (testBtn2) {
      testBtn2.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        console.log('Bouton TEST (dashboard) cliqué');
        console.log('profileModal existe?', typeof profileModal !== 'undefined');
        console.log('profileModalElement existe?', profileModalElement !== null);
        try {
          openProfileModal();
        } catch (error) {
          console.error('Erreur dans le bouton de test:', error);
          alert('Erreur: ' + error.message);
        }
        return false;
      });
      console.log('Bouton TEST (dashboard) configuré');
    } else {
      console.warn('Bouton TEST (dashboard) non trouvé');
    }
  }
  
  // Configurer les boutons de test
  setupTestButtons();
  
  // Attacher l'événement au bouton Profile - méthode simple et fiable
  function setupProfileButton() {
    var openProfileBtn = document.getElementById('openProfileModal');
    if (openProfileBtn) {
      // Supprimer tous les event listeners existants en clonant le bouton
      var newBtn = openProfileBtn.cloneNode(true);
      openProfileBtn.parentNode.replaceChild(newBtn, openProfileBtn);
      
      // Attacher le nouvel event listener
      newBtn.onclick = function(e) {
        e.preventDefault();
        e.stopPropagation();
        console.log('Bouton Profile cliqué (onclick)');
        openProfileModal();
        return false;
      };
      
      // Aussi avec addEventListener pour plus de compatibilité
      newBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        console.log('Bouton Profile cliqué (addEventListener)');
        openProfileModal();
        return false;
      });
      
      console.log('Bouton Profile configuré avec succès');
      return true;
    }
    return false;
  }
  
  // Utiliser délégation d'événements au niveau du document comme fallback
  document.addEventListener('click', function(e) {
    var target = e.target;
    // Vérifier si le clic est sur le bouton ou à l'intérieur
    if (target.id === 'openProfileModal' || 
        (target.closest && target.closest('#openProfileModal')) ||
        (target.parentElement && target.parentElement.id === 'openProfileModal')) {
      e.preventDefault();
      e.stopPropagation();
      console.log('Bouton Profile cliqué (délégation)', target);
      openProfileModal();
      return false;
    }
  }, true); // Utiliser capture phase pour intercepter avant les autres handlers
  
  // Essayer d'attacher immédiatement
  if (!setupProfileButton()) {
    // Réessayer après un court délai si le bouton n'existe pas encore
    setTimeout(function() {
      if (!setupProfileButton()) {
        console.warn('Bouton Profile non trouvé après délai');
      }
    }, 100);
    
    // Réessayer une dernière fois après un délai plus long
    setTimeout(function() {
      if (!setupProfileButton()) {
        console.error('Bouton Profile non trouvé après plusieurs tentatives');
      }
    }, 500);
  }
  
  // Recharger le contenu quand la modale est réouverte
  profileModalElement.addEventListener('show.bs.modal', function() {
    loadProfileContent();
  });
});
</script>
<script src="assets/js/app.js"></script>
</body></html>