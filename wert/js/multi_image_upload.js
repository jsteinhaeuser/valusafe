/**
 * multi_image_upload.js
 * Multi-Image Upload, Galerie, Lightbox, Drag & Drop Sort
 */

// Texte in der Sprache des Benutzers (components/js_texte.php, seit 4.3.34);
// der zweite Wert ist der deutsche Rueckfall.
const _miuT = (k, f, ...a) => (window.vsT ? window.vsT(k, f, ...a)
    : a.reduce((s, v) => s.replace('%s', v), f));
const _miuE = (s) => (window.vsEsc ? window.vsEsc(s) : String(s));

class MultiImageUpload {
    constructor(itemId, csrfToken, options = {}) {
        this.itemId = itemId;
        this.csrfToken = csrfToken;
        this.maxImages = options.maxImages || 10;
        // Groesste Datei, die der Server annimmt (Bytes, 0 = nicht pruefen)
        this.maxFileSize = options.maxFileSize || 0;
        this.images = [];
        this.lightboxIndex = 0;
        this.dragSrcIndex = null;
        
        this.container = document.getElementById('multi-image-container');
        if (!this.container) return;
        
        this.render();
        this.loadImages();
    }
    
    // =============================================
    // RENDER: Grundstruktur
    // =============================================
    render() {
        this.container.innerHTML = `
            <!-- Bild-Anzahl -->
            <div class="image-count-badge" id="imageCountBadge">
                📷 ${_miuT('js_img_count', '%s von %s Bildern', '<span id="imageCount">0</span>', this.maxImages)}
            </div>
            
            <!-- Galerie -->
            <div class="image-gallery" id="imageGallery">
                <div class="image-gallery-empty" id="imageGalleryEmpty">
                    ${_miuE(_miuT('js_img_none', 'Noch keine Bilder vorhanden'))}
                </div>
            </div>
            
            <!-- Upload Zone -->
            <div class="multi-upload-zone" id="multiUploadZone">
                <div class="multi-upload-zone-icon" aria-hidden="true">📸</div>
                <div class="multi-upload-zone-text">${_miuE(_miuT('js_img_upload', 'Bilder hochladen'))}</div>
                <div class="multi-upload-zone-hint">
                    ${_miuE(_miuT('js_img_hint', 'Mehrere Bilder auswählen oder hierher ziehen'))}<br>
                    ${_miuE(_miuT('js_img_limits', 'JPG, PNG, WebP, GIF'))}
                </div>
                <!-- Input ist außerhalb der Zone um Bubbling zu verhindern -->
            </div>
            
            <!-- Versteckter File-Input: außerhalb der Zone, kein Bubbling -->
            <input type="file" id="multiFileInput" aria-label="${_miuE(_miuT('js_img_select', 'Bilder auswählen'))}"
                   accept="image/*" multiple
                   style="display:none;">
            
            <!-- Kamera-Button (nur Mobile) -->
            <div class="camera-options" id="multiCameraOptions" style="display:none;">
                <button type="button" onclick="multiImageUpload.openCamera()">📷 ${_miuE(_miuT('js_img_camera', 'Foto aufnehmen'))}</button>
                <button type="button" onclick="document.getElementById('multiFileInput').click()">🖼️ ${_miuE(_miuT('js_img_gallery', 'Aus Galerie'))}</button>
            </div>
            
            <!-- Progress -->
            <div class="upload-progress-container" id="uploadProgress">
                <div class="upload-progress-bar">
                    <div class="upload-progress-fill" id="uploadProgressFill"></div>
                </div>
                <div class="upload-progress-text" id="uploadProgressText" role="status">${_miuE(_miuT('js_img_uploading', 'Lade hoch …'))}</div>
            </div>
            
            <!-- Errors -->
            <div class="upload-errors" id="uploadErrors"></div>
            
        `;
        
        // Lightbox AUSSERHALB aller Forms an body anhängen
        // Entferne zuerst eventuelle alte Instanz aus dem Container
        const existingInContainer = this.container.querySelector('#lightboxOverlay');
        if (existingInContainer) existingInContainer.remove();

        if (!document.getElementById('lightboxOverlay')) {
            const lb = document.createElement('div');
            lb.className = 'lightbox-overlay';
            lb.id = 'lightboxOverlay';
            lb.setAttribute('role', 'dialog');          // Dialog fuer Screenreader (4.9.5)
            lb.setAttribute('aria-modal', 'true');
            lb.innerHTML = `
                <div class="lightbox-content">
                    <button type="button" class="lightbox-close" onclick="multiImageUpload.closeLightbox()" aria-label="${_miuE(_miuT('js_close', 'Schließen'))}">✕</button>
                    <button type="button" class="lightbox-nav lightbox-prev" onclick="event.preventDefault();event.stopPropagation();multiImageUpload.lightboxPrev();" aria-label="${_miuE(_miuT('js_prev', 'Vorheriges Bild'))}">‹</button>
                    <img id="lightboxImg" src="" alt="">
                    <button type="button" class="lightbox-nav lightbox-next" onclick="event.preventDefault();event.stopPropagation();multiImageUpload.lightboxNext();" aria-label="${_miuE(_miuT('js_next', 'Nächstes Bild'))}">›</button>
                    <div class="lightbox-counter" id="lightboxCounter"></div>
                </div>`;
            document.body.appendChild(lb);
        }
        
        this.bindEvents();
    }
    
    // =============================================
    // EVENTS
    // =============================================
    bindEvents() {
        // File Input
        const fileInput = document.getElementById('multiFileInput');
        fileInput.addEventListener('change', (e) => {
            this.handleFiles(e.target.files);
            e.target.value = ''; // Reset für erneuten Upload
        });
        
        // Drag & Drop auf Upload Zone
        const uploadZone = document.getElementById('multiUploadZone');
        uploadZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadZone.classList.add('drag-over');
        });
        uploadZone.addEventListener('dragleave', () => {
            uploadZone.classList.remove('drag-over');
        });
        uploadZone.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadZone.classList.remove('drag-over');
            this.handleFiles(e.dataTransfer.files);
        });
        
        // Lightbox schließen bei Klick außerhalb
        document.getElementById('lightboxOverlay').addEventListener('click', (e) => {
            if (e.target === document.getElementById('lightboxOverlay')) {
                this.closeLightbox();
            }
        });
        
        // Keyboard Navigation
        document.addEventListener('keydown', (e) => {
            if (!document.getElementById('lightboxOverlay').classList.contains('active')) return;
            if (e.key === 'Escape') this.closeLightbox();
            if (e.key === 'ArrowLeft') this.lightboxPrev();
            if (e.key === 'ArrowRight') this.lightboxNext();
            // Tab bleibt in der Grossansicht (WCAG 2.4.3, 4.9.5)
            if (e.key === 'Tab') {
                const lb = document.getElementById('lightboxOverlay');
                const f = [...lb.querySelectorAll('button')].filter(b => b.offsetParent !== null);
                if (!f.length) return;
                const a = f[0], z = f[f.length - 1], akt = document.activeElement;
                if (!lb.contains(akt)) { e.preventDefault(); a.focus(); }
                else if (e.shiftKey && akt === a) { e.preventDefault(); z.focus(); }
                else if (!e.shiftKey && akt === z) { e.preventDefault(); a.focus(); }
            }
        });
        
        // Kamera-Button nur auf Mobile anzeigen
        const isMobile = /iPhone|iPad|iPod|Android/i.test(navigator.userAgent);
        if (isMobile) {
            const cameraOptions = document.getElementById('multiCameraOptions');
            if (cameraOptions) cameraOptions.style.display = 'flex';
            // Upload Zone Click auf Mobile öffnet Kamera direkt
            uploadZone.addEventListener('click', (e) => {
                if (e.target.tagName === 'INPUT') return;
                this.openCamera();
            });
        } else {
            uploadZone.addEventListener('click', (e) => {
                if (e.target.tagName === 'INPUT') return;
                document.getElementById('multiFileInput').click();
            });
        }
    }
    
    // Kamera öffnen (Mobile)
    openCamera() {
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = 'image/*';
        input.capture = 'environment'; // Rückkamera
        input.onchange = (e) => {
            if (e.target.files.length > 0) {
                this.handleFiles(e.target.files);
            }
        };
        input.click();
    }
    
    // =============================================
    // LOAD: Bilder laden
    // =============================================
    async loadImages() {
        try {
            // Cache-Busting: Timestamp verhindert Firefox-Cache-Problem
            const ts = Date.now();
            const response = await fetch(
                `image_manager.php?action=get_images&item_id=${this.itemId}&_=${ts}`,
                { cache: 'no-store' }
            );
            const data = await response.json();
            
            if (data.success) {
                this.images = data.images;
                this.renderGallery();
            }
        } catch (err) {
            console.error('Fehler beim Laden der Bilder:', err);
        }
    }
    
    // =============================================
    // GALLERY: Rendern
    // =============================================
    renderGallery() {
        const gallery = document.getElementById('imageGallery');
        const empty = document.getElementById('imageGalleryEmpty');
        const count = document.getElementById('imageCount');
        
        // Zähler updaten
        count.textContent = this.images.length;
        
        if (this.images.length === 0) {
            gallery.innerHTML = '';
            gallery.appendChild(empty || this.createEmptyState());
            return;
        }
        
        // Galerie rendern
        gallery.innerHTML = this.images.map((img, index) => `
            <div class="image-gallery-item ${img.is_primary ? 'is-primary' : ''}" 
                 data-id="${img.id}" 
                 data-index="${index}"
                 draggable="true">
                ${img.is_primary ? '<div class="primary-badge">★ ' + _miuE(_miuT('js_img_primary', 'Hauptbild')) + '</div>' : ''}
                <button type="button" class="image-preview-btn"
                        onclick="multiImageUpload.openLightbox(${index})">
                    <img src="${img.url}"
                         alt="${_miuE(_miuT('js_img_alt', 'Bild %s', index + 1))}"
                         loading="lazy" draggable="false">
                </button>
                ${this.images.length > 1 ? `
                <div class="image-move">
                    <button type="button" class="image-move-btn image-move-links"
                            onclick="multiImageUpload.moveImage(${index}, -1)" ${index === 0 ? 'disabled' : ''}
                            aria-label="${_miuE(_miuT('js_img_move_left', 'Bild %s nach vorn', index + 1))}"
                            title="${_miuE(_miuT('js_img_move_left', 'Bild %s nach vorn', index + 1))}"><span aria-hidden="true">◀</span></button>
                    <button type="button" class="image-move-btn image-move-rechts"
                            onclick="multiImageUpload.moveImage(${index}, 1)" ${index === this.images.length - 1 ? 'disabled' : ''}
                            aria-label="${_miuE(_miuT('js_img_move_right', 'Bild %s nach hinten', index + 1))}"
                            title="${_miuE(_miuT('js_img_move_right', 'Bild %s nach hinten', index + 1))}"><span aria-hidden="true">▶</span></button>
                </div>` : ''}
                <div class="image-actions">
                    ${!img.is_primary ? `
                    <button type="button" class="image-action-btn primary-btn" 
                            onclick="multiImageUpload.setPrimary(${img.id})"
                            title="${_miuE(_miuT('js_img_set_primary', 'Als Hauptbild setzen'))}" aria-label="${_miuE(_miuT('js_img_set_primary', 'Als Hauptbild setzen'))}">★</button>
                    ` : ''}
                    ${window.vsBildZuschnitt ? `
                    <button type="button" class="image-action-btn crop-btn"
                            onclick="multiImageUpload.cropImage(${img.id})"
                            title="${_miuE(_miuT('js_crop_button', 'Zuschneiden / drehen'))}" aria-label="${_miuE(_miuT('js_crop_button', 'Zuschneiden / drehen'))}"><i class="ti ti-crop" aria-hidden="true"></i></button>
                    ` : ''}
                    <button type="button" class="image-action-btn delete-btn" 
                            onclick="multiImageUpload.deleteImage(${img.id})"
                            title="${_miuE(_miuT('js_img_delete', 'Bild löschen'))}" aria-label="${_miuE(_miuT('js_img_delete', 'Bild löschen'))}">🗑️</button>
                </div>
            </div>
        `).join('');
        
        // Drag & Drop für Sortierung
        this.setupDragSort();
        
        // Upload Zone ausblenden wenn voll
        const uploadZone = document.getElementById('multiUploadZone');
        uploadZone.style.display = this.images.length >= this.maxImages ? 'none' : 'block';
    }
    
    createEmptyState() {
        const div = document.createElement('div');
        div.className = 'image-gallery-empty';
        div.id = 'imageGalleryEmpty';
        div.textContent = _miuT('js_img_none', 'Noch keine Bilder vorhanden');
        return div;
    }
    
    // =============================================
    // UPLOAD
    // =============================================
    async handleFiles(files) {
        if (!files || files.length === 0) return;

        // FileList sofort in Array kopieren — e.target.value='' löscht die
        // live FileList bevor das erste await zurückkommt (async/await-Timing)
        const fileArray = Array.from(files);

        // Prüfe Limit
        const remaining = this.maxImages - this.images.length;
        if (remaining <= 0) {
            this.showError(_miuT('js_img_max', 'Maximum von %s Bildern erreicht', this.maxImages));
            return;
        }

        // Jede Datei in einer eigenen Anfrage (seit ValuSafe 4.9.3 / Valu-Basic 2.9.2). Bis dahin
        // gingen bis zu 10 Bilder in EINER Anfrage; ueberstieg sie post_max_size
        // des Servers (beim Hoster z. B. 8 MB), verwarf PHP alles und meldete
        // nur einen CSRF-Fehler.
        const queue = fileArray.slice(0, remaining);
        const errors = [];
        if (fileArray.length > remaining) {
            errors.push(_miuT('js_img_max', 'Maximum von %s Bildern erreicht', this.maxImages));
        }
        const total = queue.length;
        let done = 0;

        this.hideError();
        this.showProgress(0, _miuT('js_img_uploading', 'Lade hoch …'));

        for (let i = 0; i < total; i++) {
            const file = queue[i];
            const step = 100 / total;
            const base = i * step;
            const label = _miuT('js_img_uploading_i', 'Bild %s von %s: %s', i + 1, total, file.name);
            this.showProgress(Math.round(base), label);

            const processed = await MultiImageUpload.compressIfNeeded(file, (msg) => {
                this.showProgress(Math.round(base + step * 0.1), msg);
            });

            // Clientseitig gegen die tatsaechliche Servergrenze pruefen
            // (min. aus upload_max_filesize, post_max_size, MAX_FILE_SIZE)
            if (this.maxFileSize > 0 && processed.size > this.maxFileSize) {
                errors.push(_miuT('js_img_too_large', '%s: Datei zu groß (%s MB). Der Server nimmt höchstens %s MB pro Bild an.',
                    file.name, MultiImageUpload.mb(processed.size), MultiImageUpload.mb(this.maxFileSize)));
                continue;
            }

            this.showProgress(Math.round(base + step * 0.3), label);
            try {
                const data = await this.uploadOne(processed);
                if (data.uploaded && data.uploaded.length > 0) {
                    this.images = [...this.images, ...data.uploaded];
                    done += data.uploaded.length;
                    this.renderGallery();
                }
                if (data.errors && data.errors.length > 0) {
                    errors.push(...data.errors);
                } else if (!data.success && data.error) {
                    errors.push(data.error);
                    // Server meldet "Maximum erreicht": weitere Versuche sinnlos
                    if (this.images.length >= this.maxImages) break;
                }
            } catch (err) {
                errors.push(_miuT('js_img_upload_failed', 'Upload fehlgeschlagen: %s', file.name + ' – ' + err.message));
            }
            this.showProgress(Math.round(base + step), label);
        }

        this.showProgress(100, done === total
            ? _miuT('js_img_done', 'Fertig!')
            : _miuT('js_img_result', '%s von %s Bildern hochgeladen', done, total));

        if (done > 0 && navigator.vibrate) navigator.vibrate(50);

        if (errors.length > 0) {
            // Fehlertexte koennen den Dateinamen enthalten - showError setzt sie als Text
            this.showError(errors);
        }

        setTimeout(() => this.hideProgress(), errors.length > 0 ? 4000 : 1500);
    }

    // Eine Datei hochladen; liefert die JSON-Antwort von image_manager.php
    async uploadOne(file) {
        const formData = new FormData();
        formData.append('csrf_token', this.csrfToken);
        formData.append('action', 'upload');
        formData.append('item_id', this.itemId);
        formData.append('images[]', file);

        const response = await fetch('image_manager.php', { method: 'POST', body: formData });
        const text = await response.text();
        // Mit display_errors=On kann PHP vor dem JSON eine Warnung ausgeben
        // (z. B. "POST Content-Length ... exceeds the limit") - JSON dahinter suchen.
        const start = text.indexOf('{');
        if (start >= 0) {
            try { return JSON.parse(text.slice(start)); } catch (e) { /* unten */ }
        }
        // Keine JSON-Antwort, z. B. 413 vom Webserver vor PHP
        throw new Error(_miuT('js_img_bad_answer', 'Unerwartete Antwort vom Server (HTTP %s)', response.status));
    }

    // Bytes als MB-Zahl, Dezimalkomma ausser bei Englisch
    static mb(bytes) {
        const v = String(Math.round(bytes / 104857.6) / 10);
        return /^en/i.test(document.documentElement.lang || '') ? v : v.replace('.', ',');
    }
    
    // =============================================
    // DELETE
    // =============================================
    async deleteImage(imageId) {
        // imageId als Number sicherstellen (JSON liefert Strings, onclick Numbers)
        imageId = parseInt(imageId, 10);

        // deleteImage ist async, deshalb reicht hier await — der Ablauf
        // darunter bleibt unveraendert.
        const ja = await vsConfirm((window.VS_I18N && window.VS_I18N.confirm_delete_image) || 'Bild wirklich löschen?');
        if (!ja) return;

        const formData = new FormData();
        formData.append('csrf_token', this.csrfToken);
        formData.append('action', 'delete');
        formData.append('item_id', this.itemId);
        formData.append('image_id', imageId);

        try {
            const response = await fetch('image_manager.php', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();
            if (data.success) {
                // Server gibt aktualisierte Bildliste zurück (kein Cache-Problem)
                if (data.images) {
                    // IDs als Number normalisieren
                    this.images = data.images.map(img => ({
                        ...img,
                        id: parseInt(img.id, 10)
                    }));
                    this.renderGallery();
                } else {
                    // Fallback: lokal filtern mit korrektem Typ-Vergleich
                    this.images = this.images.filter(img => parseInt(img.id, 10) !== imageId);
                    if (data.new_primary) {
                        this.images = this.images.map(img => ({
                            ...img,
                            is_primary: parseInt(img.id, 10) === parseInt(data.new_primary, 10)
                        }));
                    }
                    this.renderGallery();
                }
                if (navigator.vibrate) navigator.vibrate(30);
            } else {
                this.showError(data.error || _miuT('js_img_delete_failed', 'Löschen fehlgeschlagen'));
            }
        } catch (err) {
            this.showError(_miuT('js_error_prefix', 'Fehler: %s', err.message));
        }
    }


    // =============================================
    // ZUSCHNEIDEN (4.4.1): gespeichertes Bild zuschneiden/drehen und auf dem
    // Server ersetzen (image_manager.php action=replace). Reihenfolge und
    // Hauptbild bleiben, die Datei bekommt einen neuen Namen.
    // =============================================
    async cropImage(imageId) {
        imageId = parseInt(imageId, 10);
        const img = this.images.find(i => parseInt(i.id, 10) === imageId);
        if (!img || !img.url || !window.vsBildZuschnitt) return;

        let blob;
        try {
            blob = await window.vsBildZuschnitt.oeffnen(img.url);
        } catch (err) {
            this.showError(_miuT('js_crop_failed', 'Zuschnitt fehlgeschlagen: %s', err.message));
            return;
        }
        if (!blob) return;   // abgebrochen

        this.hideError();
        this.showProgress(40, _miuT('js_crop_saving', 'Speichere Zuschnitt …'));
        const formData = new FormData();
        formData.append('csrf_token', this.csrfToken);
        formData.append('action', 'replace');
        formData.append('item_id', this.itemId);
        formData.append('image_id', imageId);
        formData.append('image', new File([blob], 'zuschnitt.jpg', { type: 'image/jpeg' }));

        try {
            const response = await fetch('image_manager.php', { method: 'POST', body: formData });
            const data = await response.json();
            if (data.success && data.images) {
                this.images = data.images.map(i => ({ ...i, id: parseInt(i.id, 10) }));
                this.renderGallery();
                this.showProgress(100, _miuT('js_img_done', 'Fertig!'));
                // Fokus zurueck auf den Knopf des ersetzten Bildes (die Galerie wurde neu gebaut)
                const knopf = document.querySelector('.image-gallery-item[data-id="' + imageId + '"] .crop-btn');
                if (knopf) knopf.focus();
            } else {
                this.showError(data.error || _miuT('js_crop_failed', 'Zuschnitt fehlgeschlagen: %s', ''));
            }
        } catch (err) {
            this.showError(_miuT('js_crop_failed', 'Zuschnitt fehlgeschlagen: %s', err.message));
        } finally {
            setTimeout(() => this.hideProgress(), 1200);
        }
    }

    // =============================================
    // SET PRIMARY
    // =============================================
    async setPrimary(imageId) {
        const formData = new FormData();
        formData.append('csrf_token', this.csrfToken);
        formData.append('action', 'set_primary');
        formData.append('item_id', this.itemId);
        formData.append('image_id', imageId);
        
        try {
            const response = await fetch('image_manager.php', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();
            
            if (data.success) {
                this.images = this.images.map(img => ({
                    ...img,
                    is_primary: img.id === imageId
                }));
                this.renderGallery();
                if (navigator.vibrate) navigator.vibrate(30);
            } else {
                this.showError(data.error || _miuT('js_img_primary_failed', 'Hauptbild konnte nicht gesetzt werden'));
            }
        } catch (err) {
            this.showError(_miuT('js_error_prefix', 'Fehler: %s', err.message));
        }
    }
    
    // =============================================
    // DRAG & DROP SORT
    // =============================================
    setupDragSort() {
        const items = document.querySelectorAll('.image-gallery-item');
        
        items.forEach((item, index) => {
            item.addEventListener('dragstart', (e) => {
                this.dragSrcIndex = index;
                item.classList.add('dragging');
                e.dataTransfer.effectAllowed = 'move';
            });
            
            item.addEventListener('dragend', () => {
                item.classList.remove('dragging');
                document.querySelectorAll('.image-gallery-item').forEach(i => {
                    i.classList.remove('drag-over');
                });
            });
            
            item.addEventListener('dragover', (e) => {
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                item.classList.add('drag-over');
            });
            
            item.addEventListener('dragleave', () => {
                item.classList.remove('drag-over');
            });
            
            item.addEventListener('drop', async (e) => {
                e.preventDefault();
                item.classList.remove('drag-over');
                
                const targetIndex = index;
                if (this.dragSrcIndex === targetIndex) return;
                
                // Tausche Bilder
                const newImages = [...this.images];
                const [moved] = newImages.splice(this.dragSrcIndex, 1);
                newImages.splice(targetIndex, 0, moved);
                this.images = newImages;
                
                this.renderGallery();
                
                // Speichere neue Reihenfolge
                await this.saveOrder();
            });
        });
    }
    
    // Reihenfolge ohne Ziehen (WCAG 2.5.7, 2.1.1; 4.9.8)
    async moveImage(index, richtung) {
        const ziel = index + richtung;
        if (ziel < 0 || ziel >= this.images.length) return;
        const newImages = [...this.images];
        const [moved] = newImages.splice(index, 1);
        newImages.splice(ziel, 0, moved);
        this.images = newImages;
        this.renderGallery();
        // Fokus bleibt beim verschobenen Bild; am Rand der andere Pfeil
        const item = document.querySelector(`.image-gallery-item[data-id="${moved.id}"]`);
        if (item) {
            const gleich = item.querySelector(richtung < 0 ? '.image-move-links' : '.image-move-rechts');
            const anders = item.querySelector(richtung < 0 ? '.image-move-rechts' : '.image-move-links');
            const f = (gleich && !gleich.disabled) ? gleich : anders;
            if (f) f.focus();
        }
        let status = document.getElementById('miuStatus');
        if (!status) {
            status = document.createElement('div');
            status.id = 'miuStatus';
            status.className = 'sr-only';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            document.body.appendChild(status);
        }
        status.textContent = '';
        setTimeout(() => { status.textContent = _miuT('js_img_moved', 'Bild steht jetzt an Position %s von %s', ziel + 1, this.images.length); }, 50);
        await this.saveOrder();
    }

    async saveOrder() {
        const imageIds = this.images.map(img => img.id);
        
        const formData = new FormData();
        formData.append('csrf_token', this.csrfToken);
        formData.append('action', 'reorder');
        formData.append('item_id', this.itemId);
        imageIds.forEach(id => formData.append('image_ids[]', id));
        
        try {
            await fetch('image_manager.php', { method: 'POST', body: formData });
        } catch (err) {
            console.error('Reihenfolge speichern fehlgeschlagen:', err);
        }
    }
    
    // =============================================
    // LIGHTBOX
    // =============================================
    openLightbox(index) {
        this.lightboxIndex = index;
        this.lightboxOpener = document.activeElement;   // Fokus danach zurueck (4.9.5)
        this.updateLightbox();
        const lb = document.getElementById('lightboxOverlay');
        lb.classList.add('active');
        document.body.style.overflow = 'hidden';
        const zu = lb.querySelector('.lightbox-close');
        if (zu) zu.focus();
    }
    
    closeLightbox() {
        const lb = document.getElementById('lightboxOverlay');
        if (!lb.classList.contains('active')) return;
        lb.classList.remove('active');
        document.body.style.overflow = '';
        if (this.lightboxOpener && this.lightboxOpener.isConnected && this.lightboxOpener.focus) this.lightboxOpener.focus();
        this.lightboxOpener = null;
    }
    
    lightboxPrev() {
        this.lightboxIndex = (this.lightboxIndex - 1 + this.images.length) % this.images.length;
        this.updateLightbox();
    }
    
    lightboxNext() {
        this.lightboxIndex = (this.lightboxIndex + 1) % this.images.length;
        this.updateLightbox();
    }
    
    updateLightbox() {
        const img = document.getElementById('lightboxImg');
        const counter = document.getElementById('lightboxCounter');
        const current = this.images[this.lightboxIndex];
        
        if (current) {
            img.src = current.url;
            // Name fuer Bild und Dialog (vorher alt="", 4.9.5)
            img.alt = _miuT('js_img_alt', 'Bild %s', this.lightboxIndex + 1);
            document.getElementById('lightboxOverlay').setAttribute('aria-label', img.alt);
            counter.textContent = `${this.lightboxIndex + 1} / ${this.images.length}`;
        }
        
        // Nav Buttons ausblenden wenn nur 1 Bild
        document.querySelector('.lightbox-prev').style.display = 
            this.images.length > 1 ? 'block' : 'none';
        document.querySelector('.lightbox-next').style.display = 
            this.images.length > 1 ? 'block' : 'none';
    }
    
    // =============================================
    // PROGRESS & ERROR
    // =============================================
    showProgress(percent, text) {
        document.getElementById('uploadProgress').style.display = 'block';
        document.getElementById('uploadProgressFill').style.width = percent + '%';
        document.getElementById('uploadProgressText').textContent = text;
    }
    
    hideProgress() {
        document.getElementById('uploadProgress').style.display = 'none';
        document.getElementById('uploadProgressFill').style.width = '0%';
    }
    
    showError(message) {
        // Text statt HTML (CodeQL js/xss-through-dom, 08.12.2026): bisher
        // el.innerHTML = message, die Aufrufer maskierten mit _miuE. Jetzt
        // nimmt showError reinen Text oder eine Liste von Zeilen.
        const el = document.getElementById('uploadErrors');
        const zeilen = Array.isArray(message) ? message : [message];
        el.textContent = '';
        zeilen.forEach((z, i) => {
            if (i > 0) el.appendChild(document.createElement('br'));
            el.appendChild(document.createTextNode(String(z)));
        });
        el.style.display = 'block';
    }
    
    hideError() {
        document.getElementById('uploadErrors').style.display = 'none';
    }
    // =============================================
    // BILDKOMPRIMIERUNG (client-seitig)
    // Ziel: max. 1.5 MB, max. 1920 px (längste Seite)
    // =============================================
    static async compressIfNeeded(file, onStatus = null) {
        const MAX_BYTES  = 1.5 * 1024 * 1024;
        const MAX_DIM    = 1920;
        const QUAL_START = 0.85;
        const QUAL_MIN   = 0.50;

        const ext = file.name.split('.').pop().toLowerCase();

        // GIF und HEIC/HEIF nicht komprimieren
        if (['gif', 'heic', 'heif'].includes(ext) || file.type === 'image/gif') return file;

        // Unter Limit: Original zurückgeben
        if (file.size <= MAX_BYTES) return file;

        if (onStatus) onStatus('🗜️ ' + _miuT('js_img_compressing', 'Komprimiere %s …', file.name));

        return new Promise((resolve) => {
            // FileReader statt createObjectURL: data:-URL ist CSP-konform
            const reader = new FileReader();
            reader.onerror = () => resolve(file);
            reader.onload = (ev) => {
                const img = new Image();
                img.onerror = () => resolve(file);
                img.onload = () => {
                    let width  = img.naturalWidth;
                    let height = img.naturalHeight;
                    if (width === 0 || height === 0) { resolve(file); return; }
                    if (width > MAX_DIM || height > MAX_DIM) {
                        const ratio = Math.min(MAX_DIM / width, MAX_DIM / height);
                        width  = Math.round(width  * ratio);
                        height = Math.round(height * ratio);
                    }
                    const canvas = document.createElement('canvas');
                    canvas.width  = width;
                    canvas.height = height;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) { resolve(file); return; }
                    ctx.drawImage(img, 0, 0, width, height);

                    // WebP-Support prüfen (Safari-Fallback auf JPEG)
                    const testData = canvas.toDataURL('image/webp');
                    const format   = testData.startsWith('data:image/webp') ? 'image/webp' : 'image/jpeg';
                    const fileExt  = format === 'image/webp' ? '.webp' : '.jpg';

                    let quality = QUAL_START;
                    const tryCompress = () => {
                        canvas.toBlob(blob => {
                            if (!blob) { resolve(file); return; }
                            if (blob.size <= MAX_BYTES || quality <= QUAL_MIN) {
                                const baseName = file.name.replace(/\.[^/.]+$/, '');
                                resolve(new File([blob], baseName + fileExt, { type: format }));
                            } else {
                                quality = Math.max(quality - 0.08, QUAL_MIN);
                                tryCompress();
                            }
                        }, format, quality);
                    };
                    tryCompress();
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

}

// Globale Instanz
let multiImageUpload = null;