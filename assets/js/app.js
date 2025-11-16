// Simple password strength estimator
function scorePassword(pw, id) {
  let score = 0;
  if (!pw) {
    score = 0;
  } else {
    if (pw.length >= 8) score++;
    if (pw.length >= 12) score++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
    if (/[0-9]/.test(pw)) score++;
    if (/[^A-Za-z0-9]/.test(pw)) score++;
  }
  
  // Normalize to 0..3
  if (score <= 1) score = 0;
  else if (score <= 3) score = 1;
  else if (score == 4) score = 2;
  else score = 3;
  
  const el = document.getElementById(id);
  if (!el) return;
  el.className = 'pw-bar pw-' + score;
}

// Toggle password strength bar visibility
function togglePasswordStrength(userId, passwordValue) {
  const strengthBar = document.getElementById(`pw-strength-${userId}`);
  if (strengthBar) {
    if (passwordValue && passwordValue.trim().length > 0) {
      strengthBar.style.display = '';
    } else {
      strengthBar.style.display = 'none';
    }
  }
}

// Check if user data has been modified and show/hide save button
function checkUserChanges(userId) {
  const usernameInput = document.querySelector(`input[name="username_${userId}"]`);
  const roleSelect = document.querySelector(`select[name="role_${userId}"]`);
  const passwordInput = document.querySelector(`input[name="new_password_${userId}"]`);
  const saveBtn = document.querySelector(`.save-btn-${userId}`);
  
  if (!usernameInput || !roleSelect || !saveBtn) return;
  
  const originalUsername = usernameInput.getAttribute('data-original-username');
  const originalRole = roleSelect.getAttribute('data-original-role');
  const currentUsername = usernameInput.value.trim();
  const currentRole = roleSelect.value;
  const hasPassword = passwordInput && passwordInput.value.trim().length > 0;
  
  // Show button if username, role, or password has changed
  const hasChanges = (currentUsername !== originalUsername) || 
                     (currentRole !== originalRole) || 
                     hasPassword;
  
  if (hasChanges) {
    saveBtn.style.display = '';
  } else {
    saveBtn.style.display = 'none';
  }
}

function toggleViewMode() {
  const jsonView = document.getElementById('json-view');
  const htmlView = document.getElementById('html-view');
  const switchView = document.getElementById('switch-view-mode');
  
  if (jsonView && htmlView && switchView) {
    if (switchView.checked) {
      // Switch activé = Vue HTML
      jsonView.style.setProperty('display', 'none', 'important');
      htmlView.style.setProperty('display', 'flex', 'important');
    } else {
      // Switch désactivé = Vue JSON
      htmlView.style.setProperty('display', 'none', 'important');
      jsonView.style.setProperty('display', 'flex', 'important');
    }
  }
}

function showJsonView() {
  const switchView = document.getElementById('switch-view-mode');
  if (switchView) {
    switchView.checked = false;
    toggleViewMode();
  }
}

function showHtmlView() {
  const switchView = document.getElementById('switch-view-mode');
  if (switchView) {
    switchView.checked = true;
    toggleViewMode();
  }
  
  // Initialiser les toggles après affichage de la vue HTML
  setTimeout(function() {
    document.querySelectorAll('.result-header').forEach(header => {
      if (!header.hasAttribute('data-initialized')) {
        header.setAttribute('data-initialized', 'true');
        header.addEventListener('click', function() {
          const body = this.nextElementSibling;
          const icon = this.querySelector('.icon-toggle');
          if (body && body.classList.contains('result-body')) {
            body.classList.toggle('active');
            if (icon) icon.classList.toggle('rotated');
          }
        });
      }
    });
  }, 100);
}

function toggleResult(header) {
  const body = header.nextElementSibling;
  const icon = header.querySelector('.icon-toggle');
  if (body && body.classList.contains('result-body')) {
    body.classList.toggle('active');
    if (icon) icon.classList.toggle('rotated');
  }
}

// Variables globales
var currentArchiveId = null;
var currentDecryptedData = null;
var sortOrder = 'DESC'; // 'ASC' ou 'DESC'
var allArchives = []; // Stocker toutes les archives pour le tri

// Trier les archives
function sortArchives(archives, order) {
  var sorted = archives.slice(); // Copie du tableau
  sorted.sort(function(a, b) {
    // Trier par titre (ignorer la casse)
    var titleA = (a.title || '').toLowerCase();
    var titleB = (b.title || '').toLowerCase();
    
    var comparison = 0;
    if (titleA > titleB) {
      comparison = 1;
    } else if (titleA < titleB) {
      comparison = -1;
    }
    
    // Si les titres sont identiques, trier par date
    if (comparison === 0) {
      var dateA = new Date(a.created_at || 0);
      var dateB = new Date(b.created_at || 0);
      comparison = dateA - dateB;
    }
    
    // Inverser si ordre décroissant
    if (order === 'DESC') {
      comparison = -comparison;
    }
    
    return comparison;
  });
  return sorted;
}

// Afficher les archives dans le conteneur
function renderArchivesList(archives) {
  var container = document.getElementById('archive-list-container');
  if (!container) return;
  
  container.innerHTML = '';
  
  if (archives.length === 0) {
    container.innerHTML = '<div class="text-muted small p-2">Aucune archive pour le moment.</div>';
    return;
  }
  
  for (var i = 0; i < archives.length; i++) {
    var archive = archives[i];
    var searchableText = (archive.title || '—') + ' ' + (archive.created_at || '');
    var item = document.createElement('a');
    item.href = '#';
    item.className = 'list-group-item list-group-item-action archive-item';
    item.setAttribute('data-search', searchableText.toLowerCase());
    item.setAttribute('data-id', archive.id);
    item.innerHTML = '<div class="d-flex flex-column flex-sm-row justify-content-between gap-1">' +
      '<div class="text-break">' + escapeHtml(archive.title || '—') + '</div>' +
      '<small class="text-muted text-nowrap">' + escapeHtml(archive.created_at || '') + '</small>' +
      '</div>';
    
    item.addEventListener('click', function(e) {
      e.preventDefault();
      var archiveId = parseInt(this.getAttribute('data-id'));
      loadArchiveDetail(archiveId);
      // Mettre à jour l'état actif
      var allItems = container.querySelectorAll('.archive-item');
      for (var j = 0; j < allItems.length; j++) {
        allItems[j].classList.remove('active');
      }
      this.classList.add('active');
      // Mettre à jour l'URL sans recharger la page
      if (window.history && window.history.pushState) {
        window.history.pushState({id: archiveId}, '', 'index.php?p=dashboard&id=' + archiveId);
      }
    });
    
    // Ajouter le gestionnaire de clic droit (avec compatibilité)
    (function(arch) {
      if (item.addEventListener) {
        item.addEventListener('contextmenu', function(e) {
          if (e.preventDefault) e.preventDefault();
          showContextMenu(e, arch.id, arch.title);
        }, false);
      } else if (item.attachEvent) {
        // Fallback pour IE8 et antérieurs
        item.attachEvent('oncontextmenu', function(e) {
          e = e || window.event;
          if (e.preventDefault) {
            e.preventDefault();
          } else {
            e.returnValue = false;
          }
          showContextMenu(e, arch.id, arch.title);
        });
      }
    })(archive);
    
    container.appendChild(item);
  }
  
  // Vérifier si un ID est dans l'URL
  var urlParams = new URLSearchParams(window.location.search);
  var archiveId = urlParams.get('id');
  
  // Charger la première archive par défaut ou celle de l'URL
  if (archives.length > 0) {
    var idToLoad = archiveId ? parseInt(archiveId) : archives[0].id;
    var archiveExists = false;
    for (var k = 0; k < archives.length; k++) {
      if (archives[k].id == idToLoad) {
        archiveExists = true;
        break;
      }
    }
    if (archiveExists) {
      loadArchiveDetail(idToLoad);
      var itemToActivate = container.querySelector('.archive-item[data-id="' + idToLoad + '"]');
      if (itemToActivate) itemToActivate.classList.add('active');
    } else {
      loadArchiveDetail(archives[0].id);
      var firstItem = container.querySelector('.archive-item');
      if (firstItem) firstItem.classList.add('active');
    }
  }
  
  // Initialiser la recherche (seulement si pas déjà initialisée)
  if (typeof initSearch === 'function') {
    initSearch();
  }
}

// Charger la liste des archives
function loadArchivesList() {
  var container = document.getElementById('archive-list-container');
  var loading = document.getElementById('archive-list-loading');
  
  return fetch('api/get_archives.php', {
    credentials: 'same-origin' // Inclure les cookies de session
  })
    .then(function(response) {
      // Vérifier si la réponse est du JSON
      var contentType = response.headers.get('content-type');
      if (!contentType || !contentType.includes('application/json')) {
        return response.text().then(function(text) {
          throw new Error('Réponse non-JSON reçue: ' + text.substring(0, 100));
        });
      }
      
      if (!response.ok) {
        // Essayer de parser le JSON d'erreur
        return response.json().then(function(errorData) {
          var errorMsg = errorData.message || errorData.error || 'Erreur HTTP: ' + response.status;
          throw new Error(errorMsg);
        }).catch(function() {
          throw new Error('Erreur HTTP: ' + response.status);
        });
      }
      return response.json();
    })
    .then(function(archives) {
      if (loading) {
        loading.style.display = 'none';
      }
      
      // Vérifier si c'est une erreur
      if (archives.error) {
        throw new Error(archives.message || archives.error);
      }
      
      // Stocker toutes les archives
      allArchives = archives;
      
      // Mettre à jour le nombre d'archives
      updateArchiveCount(archives.length);
      
      // Trier les archives selon l'ordre actuel
      var sortedArchives = sortArchives(archives, sortOrder);
      
      // Afficher les archives triées
      renderArchivesList(sortedArchives);
      
      // Mettre à jour l'icône de tri
      updateSortIcon();
    })
    .catch(function(error) {
      console.error('Erreur lors du chargement des archives:', error);
      if (loading) {
        loading.textContent = 'Erreur: ' + (error.message || 'Erreur lors du chargement');
        loading.style.color = '#dc3545';
      }
    });
}

// Basculer l'ordre de tri
function toggleSortArchives() {
  sortOrder = sortOrder === 'ASC' ? 'DESC' : 'ASC';
  var sortedArchives = sortArchives(allArchives, sortOrder);
  renderArchivesList(sortedArchives);
  updateSortIcon();
}

// Mettre à jour l'icône de tri
function updateSortIcon() {
  var sortIcon = document.getElementById('sort-icon');
  var sortBtn = document.getElementById('sort-archives-btn');
  if (sortIcon && sortBtn) {
    // Supprimer toutes les classes d'icône
    sortIcon.className = 'bi';
    if (sortOrder === 'ASC') {
      sortIcon.classList.add('bi-sort-alpha-down');
      sortBtn.title = 'Trier par date (croissant)';
    } else {
      sortIcon.classList.add('bi-sort-alpha-up');
      sortBtn.title = 'Trier par date (décroissant)';
    }
  }
}

// Mettre à jour le nombre d'archives
function updateArchiveCount(count) {
  var archiveCount = document.getElementById('archive-count');
  if (archiveCount) {
    archiveCount.textContent = count;
  }
}

// Charger le détail d'une archive
function loadArchiveDetail(id) {
  currentArchiveId = id;
  const emptyDiv = document.getElementById('archive-detail-empty');
  const contentDiv = document.getElementById('archive-detail-content');
  
  emptyDiv.style.display = 'none';
  contentDiv.style.display = 'flex';
  
  // Afficher un indicateur de chargement
  document.getElementById('archive-detail-title').textContent = 'Chargement...';
  document.getElementById('archive-internal-notes').textContent = '—';
  document.getElementById('json-content').textContent = '{}';
  document.getElementById('html-content').innerHTML = '';
  
  fetch(`api/get_archive_detail.php?id=${id}`)
    .then(response => response.json())
    .then(data => {
      if (data.error) {
        console.error('Erreur:', data.error);
        return;
      }
      
      currentDecryptedData = data.decrypted;
      
      // Mettre à jour les informations de base
      document.getElementById('archive-detail-title').textContent = data.title || 'Détail d\'archive';
      document.getElementById('archive-detail-date').textContent = 'Créé: ' + (data.created_at || '—');
      document.getElementById('archive-internal-notes').textContent = data.internal_notes || '—';
      
      // Mettre à jour la vue JSON
      const jsonContent = document.getElementById('json-content');
      jsonContent.textContent = JSON.stringify(data.decrypted, null, 2);
      
      // Re-highlight avec Prism.js
      if (window.Prism) {
        Prism.highlightElement(jsonContent);
      }
      
      // Mettre à jour la vue HTML
      updateHtmlView(data.decrypted);
      
      // Mettre à jour les liens d'action
      const actionsDiv = document.getElementById('archive-actions');
      if (actionsDiv) {
        actionsDiv.style.display = 'flex';
        document.getElementById('btn-edit-archive').href = `edit_archive.php?id=${id}`;
        // Les boutons d'export appellent maintenant des fonctions JavaScript pour exporter les données affichées
        document.getElementById('btn-export-json').onclick = function(e) {
          e.preventDefault();
          exportCurrentDataAsJson();
        };
        document.getElementById('btn-export-csv').onclick = function(e) {
          e.preventDefault();
          exportCurrentDataAsCsv();
        };
        document.getElementById('delete-archive-id').value = id;
      }
      
      // Réinitialiser la vue
      const switchView = document.getElementById('switch-view-mode');
      if (switchView) {
        switchView.checked = false;
        toggleViewMode();
      }
    })
    .catch(error => {
      console.error('Erreur lors du chargement du détail:', error);
      document.getElementById('archive-detail-title').textContent = 'Erreur lors du chargement';
    });
}

// Fonction pour créer un élément d'information
function createOathnetInfoItem(label, value) {
  const encode = (str) => {
    if (typeof str !== 'string') return str;
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
  };
  
  if (value === null) {
    return `<div class="info-item"><span class="info-label">${encode(label)}</span><span class="info-value empty">null</span></div>`;
  }
  if (value === '') {
    return `<div class="info-item"><span class="info-label">${encode(label)}</span><span class="info-value empty">—</span></div>`;
  }
  if (typeof value === 'boolean') {
    value = value ? 'Oui' : 'Non';
  }
  if (typeof value === 'number') {
    return `<div class="info-item"><span class="info-label">${encode(label)}</span><span class="info-value" style="color: #0066cc; font-weight: 600;">${encode(String(value))}</span></div>`;
  }
  if (typeof value === 'string') {
    if (value.match(/^https?:\/\//)) {
      return `<div class="info-item"><span class="info-label">${encode(label)}</span><span class="info-value"><a href="${encode(value)}" target="_blank" style="color: #0066cc; text-decoration: none;">${encode(value)} ↗</a></span></div>`;
    }
    if (value.includes('@') && value.includes('.')) {
      return `<div class="info-item"><span class="info-label">${encode(label)}</span><span class="info-value"><a href="mailto:${encode(value)}" style="color: #0066cc; text-decoration: none;">${encode(value)}</a></span></div>`;
    }
    if (value.length > 100) {
      const formattedValue = value.replace(/\n/g, '<br>');
      return `<div class="info-item"><span class="info-label">${encode(label)}</span><span class="info-value" style="white-space: pre-wrap; word-break: break-word;">${formattedValue}</span></div>`;
    }
    return `<div class="info-item"><span class="info-label">${encode(label)}</span><span class="info-value">${encode(value)}</span></div>`;
  }
  return `<div class="info-item"><span class="info-label">${encode(label)}</span><span class="info-value">${encode(String(value))}</span></div>`;
}

// Fonction récursive pour rendre les données JSON en HTML
function renderOathnetDataRecursive(data, sectionTitle = '', level = 0) {
  if (level > 10) return ''; // Limite de profondeur
  
  let html = '';
  
  if (data === null || data === undefined) {
    return createOathnetInfoItem(sectionTitle || 'Valeur', 'null');
  }
  
  if (typeof data !== 'object') {
    return createOathnetInfoItem(sectionTitle || 'Valeur', data);
  }
  
  if (Array.isArray(data)) {
    if (data.length === 0) {
      return sectionTitle ? `<div class="info-section"><div class="info-section-title">${escapeHtml(sectionTitle)}</div><div class="info-grid">${createOathnetInfoItem('Valeur', 'Vide')}</div></div>` : '';
    }
    
    // Vérifier si tous les éléments sont simples
    const allSimple = data.every(item => item === null || typeof item !== 'object');
    
    if (allSimple) {
      const values = data.filter(v => v !== null && v !== '');
      if (values.length > 0) {
        html += sectionTitle ? `<div class="info-section"><div class="info-section-title">${escapeHtml(sectionTitle)}</div>` : '';
        html += '<div class="info-grid">';
        values.forEach((val, idx) => {
          html += createOathnetInfoItem(sectionTitle ? `${sectionTitle} #${idx + 1}` : `Item #${idx + 1}`, val);
        });
        html += '</div>';
        html += sectionTitle ? '</div>' : '';
      }
    } else {
      html += sectionTitle ? `<div class="info-section"><div class="info-section-title">${escapeHtml(sectionTitle)}</div>` : '';
      data.forEach((item, index) => {
        let itemTitle = '';
        if (item && typeof item === 'object') {
          if (item.id) itemTitle = 'ID: ' + item.id;
          else if (item.email) itemTitle = item.email;
          else if (item.username) itemTitle = item.username;
          else if (item.dbname) itemTitle = item.dbname;
          else itemTitle = '#' + (index + 1);
        } else {
          itemTitle = '#' + (index + 1);
        }
        const finalTitle = sectionTitle ? `${sectionTitle} - ${itemTitle}` : itemTitle;
        html += renderOathnetDataRecursive(item, finalTitle, level + 1);
      });
      html += sectionTitle ? '</div>' : '';
    }
  } else {
    // Objet
    html += sectionTitle ? `<div class="info-section"><div class="info-section-title">${escapeHtml(sectionTitle)}</div>` : '';
    html += '<div class="info-grid">';
    
    const simpleItems = [];
    const complexItems = {};
    
    for (const [key, value] of Object.entries(data)) {
      if (value === null || typeof value !== 'object') {
        simpleItems.push(createOathnetInfoItem(key, value));
      } else if (Array.isArray(value)) {
        const filtered = value.filter(v => v !== null && v !== '');
        if (filtered.length <= 3 && filtered.every(v => typeof v !== 'object')) {
          simpleItems.push(createOathnetInfoItem(key, filtered.join(', ')));
        } else {
          complexItems[key] = value;
        }
      } else {
        complexItems[key] = value;
      }
    }
    
    simpleItems.forEach(item => html += item);
    html += '</div>';
    
    for (const [key, value] of Object.entries(complexItems)) {
      html += renderOathnetDataRecursive(value, key, level + 1);
    }
    
    html += sectionTitle ? '</div>' : '';
  }
  
  return html;
}

// Mettre à jour la vue HTML
function updateHtmlView(decrypted) {
  const htmlContent = document.getElementById('html-content');
  if (!htmlContent) return;
  
  if (!decrypted || typeof decrypted !== 'object') {
    htmlContent.innerHTML = '<div class="no-results">Aucune donnée à afficher</div>';
    return;
  }
  
  // Créer la structure de carte principale
  let html = '<div class="result-card">';
  html += '<div class="result-header" onclick="toggleResult(this)">';
  html += '<div>';
  html += '<h3>Données JSON</h3>';
  html += '<div style="font-size: 11px; color: #666; margin-top: 4px;">';
  html += Object.keys(decrypted).length + ' propriété(s)';
  html += '</div>';
  html += '</div>';
  html += '<div>';
  html += '<span class="badge">JSON</span>';
  html += '<span class="icon-toggle rotated" style="margin-left: 10px; display: inline-block;">▼</span>';
  html += '</div>';
  html += '</div>';
  html += '<div class="result-body active">';
  
  // Statistiques si disponibles
  const stats = [];
  if (decrypted.searchResults && decrypted.searchResults.COUNT !== undefined) {
    stats.push({label: 'Recherches', value: decrypted.searchResults.COUNT});
  }
  if (decrypted.exportInfo) {
    stats.push({label: 'Exports', value: 1});
  }
  
  if (stats.length > 0) {
    html += '<div class="stats-row">';
    stats.forEach(stat => {
      html += '<div class="stat-box">';
      html += '<div class="stat-value">' + escapeHtml(String(stat.value)) + '</div>';
      html += '<div class="stat-label">' + escapeHtml(stat.label) + '</div>';
      html += '</div>';
    });
    html += '</div>';
  }
  
  // Parcourir les données de manière récursive
  for (const [key, value] of Object.entries(decrypted)) {
    html += renderOathnetDataRecursive(value, key, 0);
  }
  
  html += '</div>';
  html += '</div>';
  
  htmlContent.innerHTML = html || '<div class="no-results">Aucune donnée à afficher</div>';
  
  // Initialiser les toggles
  setTimeout(function() {
    document.querySelectorAll('.result-header').forEach(header => {
      if (!header.hasAttribute('data-initialized')) {
        header.setAttribute('data-initialized', 'true');
        header.addEventListener('click', function() {
          const body = this.nextElementSibling;
          const icon = this.querySelector('.icon-toggle');
          if (body && body.classList.contains('result-body')) {
            body.classList.toggle('active');
            if (icon) icon.classList.toggle('rotated');
          }
        });
      }
    });
  }, 100);
}

// Fonction helper pour échapper le HTML
function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML;
}

// Variable pour stocker la fonction de recherche
let searchHandler = null;

// Initialiser la recherche
function initSearch() {
  const searchInput = document.getElementById('archiveSearch');
  const noResults = document.getElementById('noResults');
  
  if (!searchInput) return;
  
  // Supprimer l'ancien event listener s'il existe
  if (searchHandler) {
    searchInput.removeEventListener('input', searchHandler);
  }
  
  // Créer le nouveau handler
  searchHandler = function() {
    const searchTerm = this.value.toLowerCase().trim();
    const archiveItems = document.querySelectorAll('.archive-item');
    let visibleCount = 0;
    
    archiveItems.forEach(function(item) {
      const searchableText = item.getAttribute('data-search') || '';
      const itemText = item.textContent.toLowerCase() || '';
      
      if (searchableText.includes(searchTerm) || itemText.includes(searchTerm)) {
        item.style.display = '';
        visibleCount++;
      } else {
        item.style.display = 'none';
      }
    });
    
    if (noResults) {
      if (searchTerm && visibleCount === 0) {
        noResults.style.display = 'block';
      } else {
        noResults.style.display = 'none';
      }
    }
  };
  
  // Ajouter le nouvel event listener
  searchInput.addEventListener('input', searchHandler);
}

// Variables pour le menu contextuel (compatibilité avec tous les navigateurs)
var contextMenuArchiveId = null;
var contextMenuArchiveTitle = null;

// Afficher le menu contextuel
function showContextMenu(e, archiveId, archiveTitle) {
  var contextMenu = document.getElementById('context-menu');
  if (!contextMenu) return;
  
  // Compatibilité : vérifier si l'événement existe
  if (!e) return;
  
  contextMenuArchiveId = archiveId;
  contextMenuArchiveTitle = archiveTitle;
  
  // Empêcher le menu contextuel par défaut du navigateur
  if (e.preventDefault) {
    e.preventDefault();
  }
  if (e.stopPropagation) {
    e.stopPropagation();
  }
  
  // Compatibilité : obtenir les coordonnées du clic
  var clientX = e.clientX || (e.touches && e.touches[0] ? e.touches[0].clientX : 0);
  var clientY = e.clientY || (e.touches && e.touches[0] ? e.touches[0].clientY : 0);
  
  // Fallback pour les anciens navigateurs
  if (!clientX && e.pageX) {
    clientX = e.pageX - (window.pageXOffset || document.documentElement.scrollLeft || 0);
  }
  if (!clientY && e.pageY) {
    clientY = e.pageY - (window.pageYOffset || document.documentElement.scrollTop || 0);
  }
  
  // Afficher le menu d'abord pour calculer ses dimensions
  contextMenu.style.display = 'block';
  contextMenu.style.visibility = 'hidden'; // Cacher temporairement pour le calcul
  
  // Obtenir les dimensions du menu (avec fallback)
  var menuRect = contextMenu.getBoundingClientRect ? contextMenu.getBoundingClientRect() : {
    width: contextMenu.offsetWidth || 200,
    height: contextMenu.offsetHeight || 100
  };
  var menuWidth = menuRect.width || contextMenu.offsetWidth || 200;
  var menuHeight = menuRect.height || contextMenu.offsetHeight || 100;
  
  // Obtenir les dimensions de la fenêtre (avec fallback)
  var windowWidth = window.innerWidth || document.documentElement.clientWidth || document.body.clientWidth;
  var windowHeight = window.innerHeight || document.documentElement.clientHeight || document.body.clientHeight;
  
  // Utiliser les coordonnées exactes du clic
  var x = clientX;
  var y = clientY;
  
  // Ajuster si le menu dépasse à droite
  if (x + menuWidth > windowWidth) {
    x = clientX - menuWidth;
  }
  
  // Ajuster si le menu dépasse en bas
  if (y + menuHeight > windowHeight) {
    y = clientY - menuHeight;
  }
  
  // S'assurer que le menu ne dépasse pas à gauche ou en haut
  if (x < 0) x = 0;
  if (y < 0) y = 0;
  
  // Positionner le menu exactement à l'emplacement du clic
  contextMenu.style.left = x + 'px';
  contextMenu.style.top = y + 'px';
  contextMenu.style.visibility = 'visible'; // Afficher maintenant
}

// Cacher le menu contextuel
function hideContextMenu() {
  var contextMenu = document.getElementById('context-menu');
  if (contextMenu) {
    contextMenu.style.display = 'none';
  }
}

// Fonction helper pour trim (compatibilité IE8)
function trimString(str) {
  if (str && str.trim) {
    return str.trim();
  }
  if (str && str.replace) {
    return str.replace(/^\s+|\s+$/g, '');
  }
  return str;
}

// Modifier le titre
function editArchiveTitle(archiveId, currentTitle) {
  var newTitle = prompt('Nouveau titre:', currentTitle || '');
  if (newTitle === null || trimString(newTitle) === '') return;
  
  var formData = new FormData();
  formData.append('id', archiveId);
  formData.append('title', trimString(newTitle));
  
  fetch('api/update_archive.php', {
    method: 'POST',
    body: formData
  })
  .then(function(response) { return response.json(); })
  .then(function(data) {
    if (data.success) {
      loadArchivesList();
      if (currentArchiveId == archiveId) {
        loadArchiveDetail(archiveId);
      }
    } else {
      alert('Erreur: ' + (data.error || 'Impossible de mettre à jour le titre'));
    }
  })
  .catch(function(error) {
    console.error('Erreur:', error);
    alert('Erreur lors de la mise à jour du titre');
  });
}

// Modifier la note
function editArchiveNotes(archiveId) {
  // Charger les notes actuelles
  fetch('api/get_archive_detail.php?id=' + archiveId)
    .then(function(response) { return response.json(); })
    .then(function(data) {
      if (data.error) {
        alert('Erreur: ' + data.error);
        return;
      }
      
      var currentNotes = data.internal_notes || '';
      var newNotes = prompt('Notes internes:', currentNotes);
      if (newNotes === null) return;
      
      var formData = new FormData();
      formData.append('id', archiveId);
      formData.append('internal_notes', newNotes);
      
      return fetch('api/update_archive.php', {
        method: 'POST',
        body: formData
      });
    })
    .then(function(response) { return response ? response.json() : null; })
    .then(function(data) {
      if (data && data.success) {
        if (currentArchiveId == archiveId) {
          loadArchiveDetail(archiveId);
        }
      } else if (data) {
        alert('Erreur: ' + (data.error || 'Impossible de mettre à jour les notes'));
      }
    })
    .catch(function(error) {
      console.error('Erreur:', error);
      alert('Erreur lors de la mise à jour des notes');
    });
}

// Supprimer l'archive
function deleteArchive(archiveId) {
  if (!confirm('Êtes-vous sûr de vouloir supprimer cette archive ?')) {
    return;
  }
  
  var formData = new FormData();
  formData.append('id', archiveId);
  
  fetch('delete_archive.php', {
    method: 'POST',
    body: formData
  })
  .then(function(response) {
    if (response.ok) {
      // Recharger la liste des archives (cela mettra à jour le compteur automatiquement)
      loadArchivesList();
      // Si l'archive supprimée était celle affichée, réinitialiser la vue
      if (currentArchiveId == archiveId) {
        var emptyDiv = document.getElementById('archive-detail-empty');
        var contentDiv = document.getElementById('archive-detail-content');
        if (emptyDiv) emptyDiv.style.display = 'block';
        if (contentDiv) contentDiv.style.display = 'none';
        currentArchiveId = null;
      }
    } else {
      alert('Erreur lors de la suppression');
    }
  })
  .catch(function(error) {
    console.error('Erreur:', error);
    alert('Erreur lors de la suppression');
  });
}


// Fonctionnalité de recherche pour les archives
document.addEventListener('DOMContentLoaded', function() {
  // Vérifier si on est sur la page dashboard avant de charger les archives
  var archiveContainer = document.getElementById('archive-list-container');
  var isDashboard = archiveContainer !== null;
  
  if (isDashboard) {
    // Initialiser la recherche dès le chargement (même si la liste n'est pas encore chargée)
    initSearch();
    
    // Charger la liste des archives (elle gère déjà l'ID dans l'URL)
    loadArchivesList();
    
    // Initialiser les vues - s'assurer que seule la vue JSON est visible par défaut
    var jsonView = document.getElementById('json-view');
    var htmlView = document.getElementById('html-view');
    var switchView = document.getElementById('switch-view-mode');
    if (jsonView && htmlView) {
      htmlView.style.setProperty('display', 'none', 'important');
      jsonView.style.setProperty('display', 'flex', 'important');
    }
    if (switchView) {
      switchView.checked = false; // Vue JSON par défaut
    }
    
    // Initialiser l'icône de tri
    if (typeof updateSortIcon === 'function') {
      updateSortIcon();
    }
    
    // Gestionnaire pour le menu contextuel (compatibilité avec tous les navigateurs)
    var contextMenu = document.getElementById('context-menu');
    if (contextMenu) {
      // Fonction helper pour matches (compatibilité IE)
      function elementMatches(el, selector) {
        if (el.matches) {
          return el.matches(selector);
        }
        if (el.msMatchesSelector) {
          return el.msMatchesSelector(selector);
        }
        if (el.webkitMatchesSelector) {
          return el.webkitMatchesSelector(selector);
        }
        return false;
      }
      
      // Fonction helper pour closest (compatibilité IE)
      function closestElement(el, selector) {
        if (el.closest) {
          return el.closest(selector);
        }
        while (el && el.nodeType === 1) {
          if (elementMatches(el, selector)) {
            return el;
          }
          el = el.parentElement;
        }
        return null;
      }
      
      // Fonction helper pour classList.contains (compatibilité IE9-)
      function hasClass(el, className) {
        if (el.classList && el.classList.contains) {
          return el.classList.contains(className);
        }
        return el.className && el.className.indexOf(className) !== -1;
      }
      
      // Gérer les clics sur les items du menu
      var handleMenuClick = function(e) {
        e = e || window.event;
        var target = e.target || e.srcElement;
        var item = closestElement(target, '.context-menu-item');
        if (!item || hasClass(item, 'context-menu-divider')) return;
        
        var action = item.getAttribute('data-action');
        if (!contextMenuArchiveId) return;
        
        hideContextMenu();
        
        switch(action) {
          case 'edit-title':
            editArchiveTitle(contextMenuArchiveId, contextMenuArchiveTitle);
            break;
          case 'edit-notes':
            editArchiveNotes(contextMenuArchiveId);
            break;
          case 'delete':
            deleteArchive(contextMenuArchiveId);
            break;
        }
      };
      
      if (contextMenu.addEventListener) {
        contextMenu.addEventListener('click', handleMenuClick, false);
      } else if (contextMenu.attachEvent) {
        contextMenu.attachEvent('onclick', handleMenuClick);
      }
      
      // Fonction helper pour contains (compatibilité IE)
      function elementContains(parent, child) {
        if (parent.contains) {
          return parent.contains(child);
        }
        while (child && child !== parent) {
          child = child.parentNode;
        }
        return child === parent;
      }
      
      // Cacher le menu au clic ailleurs (avec compatibilité)
      var hideOnClick = function(e) {
        e = e || window.event;
        var target = e.target || e.srcElement;
        if (contextMenu && !elementContains(contextMenu, target)) {
          hideContextMenu();
        }
      };
      
      if (document.addEventListener) {
        document.addEventListener('click', hideOnClick, false);
      } else if (document.attachEvent) {
        document.attachEvent('onclick', hideOnClick);
      }
      
      // Cacher le menu avec la touche Escape (avec compatibilité)
      var hideOnEscape = function(e) {
        e = e || window.event;
        var key = e.key || e.keyCode || e.which;
        if (key === 'Escape' || key === 27) {
          hideContextMenu();
        }
      };
      
      if (document.addEventListener) {
        document.addEventListener('keydown', hideOnEscape, false);
      } else if (document.attachEvent) {
        document.attachEvent('onkeydown', hideOnEscape);
      }
    }
  }
});

// Redimensionnement du dashboard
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

/**
 * Exporte les données actuellement affichées en JSON
 */
function exportCurrentDataAsJson() {
  if (!currentDecryptedData) {
    alert('Aucune donnée à exporter. Veuillez sélectionner une archive.');
    return;
  }
  
  const title = document.getElementById('archive-detail-title').textContent || 'archive';
  const filename = title.replace(/[^a-z0-9]/gi, '_').toLowerCase() + '.json';
  
  const dataStr = JSON.stringify(currentDecryptedData, null, 2);
  const dataBlob = new Blob([dataStr], { type: 'application/json;charset=utf-8' });
  
  const url = URL.createObjectURL(dataBlob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

/**
 * Exporte les données actuellement affichées en CSV
 */
function exportCurrentDataAsCsv() {
  if (!currentDecryptedData) {
    alert('Aucune donnée à exporter. Veuillez sélectionner une archive.');
    return;
  }
  
  const title = document.getElementById('archive-detail-title').textContent || 'archive';
  const filename = title.replace(/[^a-z0-9]/gi, '_').toLowerCase() + '.csv';
  
  // Convertir l'objet JSON en CSV
  let csv = '';
  
  // Fonction pour aplatir un objet en lignes CSV
  function flattenObject(obj, prefix = '') {
    const rows = [];
    for (const [key, value] of Object.entries(obj)) {
      const newKey = prefix ? prefix + '.' + key : key;
      if (value !== null && typeof value === 'object' && !Array.isArray(value)) {
        rows.push(...flattenObject(value, newKey));
      } else {
        const valueStr = Array.isArray(value) ? JSON.stringify(value) : String(value);
        rows.push([newKey, valueStr.replace(/"/g, '""')]);
      }
    }
    return rows;
  }
  
  const rows = flattenObject(currentDecryptedData);
  
  // Ajouter BOM UTF-8 pour Excel
  csv = '\uFEFF';
  
  // En-têtes
  csv += 'Clé,Valeur\n';
  
  // Données
  rows.forEach(row => {
    csv += '"' + row[0] + '","' + row[1] + '"\n';
  });
  
  const dataBlob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(dataBlob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

/**
 * Déconnecte l'utilisateur en appelant l'API logout
 * @returns {Promise<void>}
 */
async function logout() {
    try {
        const response = await fetch('api/logout.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json'
            }
        });

        const data = await response.json();

        if (response.ok && data.success) {
            // Rediriger vers la page de login
            window.location.href = data.redirect || 'index.php?p=login';
        } else {
            // En cas d'erreur, rediriger quand même vers la page de login
            console.error('Erreur lors de la déconnexion:', data.error || 'Erreur inconnue');
            window.location.href = 'index.php?p=login';
        }
    } catch (error) {
        console.error('Erreur lors de la déconnexion:', error);
        // En cas d'erreur réseau, rediriger quand même vers la page de login
        window.location.href = 'index.php?p=login';
    }
}