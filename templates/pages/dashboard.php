<div class="container-fluid flex-grow-1 d-flex flex-column dashboard-container" id="main-content" <?php if (isset($has_2fa) && !$has_2fa): ?>style="display: none;"<?php endif; ?>>
    <div class="row flex-grow-1 dashboard-row">
        <div class="d-flex flex-column dashboard-col-left" id="dashboard-col-left">
            <!-- Liste des archives -->
            <div class="card p-3 d-flex flex-column flex-grow-1 archive-list-card">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 flex-shrink-0">
                    <h5 class="mb-0">
                        Archives
                        <span class="badge badge-sm archive-count-badge" id="archive-count" style="font-size: 0.65rem; padding: 0.15rem 0.4rem;">0</span>
                    </h5>
                    <div class="d-flex gap-2">
                        <button 
                            class="btn btn-sm btn-outline-primary" 
                            id="sort-archives-btn" 
                            onclick="toggleSortArchives()" 
                            title="Trier les archives"
                        >
                            <i class="bi bi-sort-alpha-down" id="sort-icon"></i>
                        </button>
                        <?php if (isset($user['role']) && $user['role'] === 'admin'): ?>
                            <a class="btn btn-sm btn-outline-primary" href="index.php?p=admin">Admin</a>
                        <?php endif; ?>
                    </div>
                </div>
                <hr class="flex-shrink-0">
                <div class="mb-3 flex-shrink-0">
                    <input 
                        type="text" 
                        id="archiveSearch" 
                        class="form-control form-control-sm" 
                        placeholder="Rechercher une archive..." 
                        autocomplete="off"
                    >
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
                    <div class="mb-2">
                        <input 
                            type="file" 
                            name="file" 
                            accept=".json,.csv,.txt" 
                            required 
                            class="form-control form-control-sm"
                        >
                    </div>
                    <div class="mb-2">
                        <input 
                            name="title" 
                            placeholder="Titre (ex: export 2025-11-12)" 
                            class="form-control form-control-sm"
                        >
                    </div>
                    <div class="mb-2 d-flex flex-column flex-sm-row gap-2">
                        <label class="form-check">
                            <input 
                                class="form-check-input" 
                                type="checkbox" 
                                name="sanitize" 
                                checked
                            > 
                            Masquer sens.
                        </label>
                        <label class="form-check">
                            <input 
                                class="form-check-input" 
                                type="checkbox" 
                                name="encrypt" 
                                checked
                            > 
                            Chiffrer stockage
                        </label>
                    </div>
                    <div>
                        <button class="btn btn-outline-success btn-sm w-100">Prévisualiser l'import</button>
                    </div>
                </form>
            </div>

            <!-- Actions rapides -->
            <div class="card p-3 flex-shrink-0">
                <h6 class="mb-3">Actions rapides</h6>
                <div class="d-grid gap-2">
                    <a class="btn btn-outline-secondary btn-sm" href="/includes/export.php?format=json">
                        Exporter tout (JSON)
                    </a>
                    <a class="btn btn-outline-secondary btn-sm" href="/includes/export.php?format=csv">
                        Exporter tout (CSV)
                    </a>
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
                            <input 
                                class="form-check-input" 
                                type="checkbox" 
                                role="switch" 
                                id="switch-view-mode" 
                                onchange="toggleViewMode()"
                            >
                            <label class="form-check-label" for="switch-view-mode" style="cursor: pointer;">
                                Vue HTML
                            </label>
                        </div>
                    </div>

                    <!-- Vue JSON -->
                    <div class="json-viewer-wrapper d-flex flex-column flex-grow-1" id="json-view" style="display: flex; min-height: 0; flex: 1 1 auto; border-top-left-radius: 5px; border-top-right-radius: 5px; border-bottom-left-radius: 5px; border-bottom-right-radius: 5px;">
                        <div class="json-viewer-header d-flex justify-content-between align-items-center flex-shrink-0">
                            <small class="text-muted">Format JSON</small>
                        </div>
                        <div class="json-viewer-container">
                            <pre class="json-code">
                                <code class="language-json" id="json-content">{}</code>
                            </pre>
                        </div>
                    </div>

                    <!-- Vue HTML Bootstrap -->
                    <div class="html-viewer-wrapper d-flex flex-column flex-grow-1" id="html-view" style="display:none; min-height: 0; flex: 1 1 auto; border-top-left-radius: 5px; border-top-right-radius: 5px;">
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
                        <a class="btn btn-sm btn-outline-primary" href="#" id="btn-edit-archive">
                            Modifier / Annoter
                        </a>
                        <div class="d-flex gap-2 archive-actions-center">
                            <button class="btn btn-sm btn-outline-secondary" id="btn-export-json" type="button">
                                Exporter JSON
                            </button>
                            <button class="btn btn-sm btn-outline-secondary" id="btn-export-csv" type="button">
                                CSV
                            </button>
                        </div>
                        <form 
                            method="post" 
                            onsubmit="return confirm('Supprimer cette archive ?');" 
                            action="delete_archive.php" 
                            id="form-delete-archive" 
                            class="ms-auto"
                        >
                            <input type="hidden" name="id" id="delete-archive-id" value="">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                        </form>
                    </div>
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
