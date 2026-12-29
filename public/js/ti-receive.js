/**
 * Transfer In receiving UI — dynamic lines, barcode lookup, item search.
 *
 * window.TiReceive.init(config) renders receiving rows into a container.
 * All business rules remain server-side; this module only collects input.
 */
window.TiReceive = (function () {
    'const ESC = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    let cfg = null;
    let rows = [];
    let nextIndex = 0;
    let bins = [];
    let binLoadedFor = null;

    function qs(sel) { return document.querySelector(sel); }

    function toast(msg, type) {
        if (window.scmToast) { window.scmToast(msg, type || 'info'); }
        else { console.log(msg); }
    }

    function qtyFields(i) {
        return ['physical_quantity', 'accepted_quantity', 'damaged_quantity', 'rejected_quantity', 'missing_quantity'];
    }

    function rowShell(i, itemLabel, metaHtml) {
        return `
        <div class="ti-line scm-card mb-3" data-index="${i}">
            <div class="p-3 border-bottom d-flex flex-wrap align-items-center gap-2">
                <div class="flex-grow-1">
                    <div class="fw-semibold">${itemLabel}</div>
                    <div class="small text-muted">${metaHtml || ''}</div>
                </div>
                <button type="button" class="btn btn-outline-danger btn-sm ti-remove" title="Remove line"><i class="bi bi-trash"></i></button>
            </div>
            <div class="p-3">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Unit</label>
                        <select name="lines[${i}][unit_id]" class="form-select form-select-sm ti-unit" ${cfg.linkedMode ? 'disabled' : ''}></select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Physical qty</label>
                        <input type="number" step="0.0001" min="0" name="lines[${i}][physical_quantity]" class="form-control form-control-sm ti-qty" value="">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Accepted</label>
                        <input type="number" step="0.0001" min="0" name="lines[${i}][accepted_quantity]" class="form-control form-control-sm ti-qty" value="">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Damaged</label>
                        <input type="number" step="0.0001" min="0" name="lines[${i}][damaged_quantity]" class="form-control form-control-sm ti-qty" value="">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Rejected</label>
                        <input type="number" step="0.0001" min="0" name="lines[${i}][rejected_quantity]" class="form-control form-control-sm ti-qty" value="">
                    </div>
                </div>
                <div class="row g-2 mt-1">
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Missing</label>
                        <input type="number" step="0.0001" min="0" name="lines[${i}][missing_quantity]" class="form-control form-control-sm ti-qty" value="">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Batch #</label>
                        <input type="text" name="lines[${i}][batch_number]" class="form-control form-control-sm ti-batch" value="">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Mfg date</label>
                        <input type="date" name="lines[${i}][manufactured_at]" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Expiry</label>
                        <input type="date" name="lines[${i}][expires_at]" class="form-control form-control-sm ti-expiry">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Bin (optional)</label>
                        <select name="lines[${i}][bin_id]" class="form-select form-select-sm ti-bin"><option value="">Unlocated</option></select>
                    </div>
                </div>
                <div class="row g-2 mt-1 align-items-end">
                    <div class="col-md-9">
                        <label class="form-label small mb-1">Discrepancy note <span class="text-muted">(required for missing / damaged / rejected)</span></label>
                        <input type="text" name="lines[${i}][discrepancy_note]" class="form-control form-control-sm" value="">
                    </div>
                    <div class="col-md-3 text-end">
                        <small class="ti-recon text-muted"></small>
                    </div>
                </div>
                ${cfg.canOverrideItem ? `
                <div class="row g-2 mt-1 align-items-center">
                    <div class="col-md-6">
                        <label class="form-label small mb-1">Received item override <span class="text-muted">(incorrect item — requires verification override)</span></label>
                        <input type="text" class="form-control form-control-sm ti-override-search" placeholder="Search item SKU / name..." autocomplete="off">
                        <input type="hidden" name="lines[${i}][received_item_id]" class="ti-override-id" value="">
                        <small class="ti-override-label text-muted"></small>
                    </div>
                </div>` : ''}
            </div>
        </div>`;
    }

    function fillSelect(sel, options, selected) {
        sel.innerHTML = '<option value="">Unlocated</option>';
        options.forEach((b) => {
            const o = document.createElement('option');
            o.value = b.id;
            o.textContent = b.label;
            if (String(b.id) === String(selected)) { o.selected = true; }
            sel.appendChild(o);
        });
    }

    function fillUnitSelect(sel, unitId) {
        if (cfg.linkedMode) {
            sel.innerHTML = `<option value="${unitId ?? ''}" selected>${ESC(unitId ? (cfg.unitLabel || 'Unit') : '—')}</option>`;
            sel.disabled = true;
            return;
        }
        sel.innerHTML = '<option value="">Select unit</option>';
        (cfg.units || []).forEach((u) => {
            const o = document.createElement('option');
            o.value = u.id;
            o.textContent = u.abbreviation ? `${u.name} (${u.abbreviation})` : u.name;
            if (String(u.id) === String(unitId)) { o.selected = true; }
            sel.appendChild(o);
        });
    }

    function bindRowEvents(el, row) {
        el.querySelector('.ti-remove').addEventListener('click', () => {
            rows = rows.filter((r) => r !== row);
            render();
        });
        qtyFields().forEach((f) => {
            const input = el.querySelector(`.ti-qty[name$="[${f}]"]`);
            if (input) { input.addEventListener('input', () => updateRecon(el, row)); }
        });
        const expiry = el.querySelector('.ti-expiry');
        if (expiry) {
            expiry.addEventListener('change', () => {
                const mfg = el.querySelector('input[name$="[manufactured_at]"]').value;
                if (mfg && expiry.value && expiry.value < mfg) {
                    toast('Expiry date cannot be before the manufacturing date.', 'error');
                    expiry.value = '';
                }
            });
        }
        const overrideSearch = el.querySelector('.ti-override-search');
        if (overrideSearch) {
            bindItemSearch(overrideSearch, (item) => {
                el.querySelector('.ti-override-id').value = item.id;
                el.querySelector('.ti-override-label').textContent = `Recording as: ${item.sku} — ${item.name}`;
            });
        }
        updateRecon(el, row);
    }

    function updateRecon(el, row) {
        const v = (f) => parseFloat(el.querySelector(`.ti-qty[name$="[${f}]"]`)?.value) || 0;
        const physical = v('physical_quantity');
        const accounted = v('accepted_quantity') + v('damaged_quantity') + v('rejected_quantity') + v('missing_quantity');
        const hint = el.querySelector('.ti-recon');
        if (!hint) { return; }
        const diff = physical - accounted;
        if (physical === 0 && accounted === 0) { hint.textContent = ''; return; }
        hint.textContent = `Counted ${physical} · accounted ${accounted} · ${diff >= 0 ? 'unaccounted' : 'over'} ${Math.abs(diff)}`;
        hint.className = 'ti-recon small ' + (diff === 0 ? 'text-success' : (diff > 0 ? 'text-warning' : 'text-danger'));
    }

    function render() {
        const container = qs(cfg.linesEl);
        container.innerHTML = '';
        rows.forEach((row, idx) => {
            const el = document.createElement('div');
            el.innerHTML = rowShell(idx, row.label, row.meta);
            const node = el.firstElementChild;
            node.dataset.itemId = row.itemId;
            node.dataset.rowId = row.uid;
            // hidden fields
            const hidden = (name, value) => {
                const h = document.createElement('input');
                h.type = 'hidden'; h.name = name; h.value = value ?? '';
                node.appendChild(h);
            };
            hidden(`lines[${idx}][item_id]`, row.itemId);
            hidden(`lines[${idx}][warehouse_transfer_item_id]`, row.wtiId);
            if (row.unitId && cfg.linkedMode) {
                const u = document.createElement('input');
                u.type = 'hidden'; u.name = `lines[${idx}][unit_id]`; u.value = row.unitId;
                node.appendChild(u);
            }
            // populate values
            const set = (field, val) => {
                const input = node.querySelector(`[name="lines[${idx}][${field}]"]`);
                if (input && val !== null && val !== undefined && val !== '') { input.value = val; }
            };
            set('batch_number', row.batchNumber);
            set('manufactured_at', row.manufacturedAt);
            set('expires_at', row.expiresAt);
            set('physical_quantity', row.physical);
            set('accepted_quantity', row.accepted);
            set('damaged_quantity', row.damaged);
            set('rejected_quantity', row.rejected);
            set('missing_quantity', row.missing);
            set('discrepancy_note', row.discrepancyNote);
            set('expected_quantity', row.expected);
            fillUnitSelect(node.querySelector('.ti-unit'), row.unitId);
            fillSelect(node.querySelector('.ti-bin'), bins, row.binId);
            if (row.receivedItemId) {
                node.querySelector('.ti-override-id').value = row.receivedItemId;
                node.querySelector('.ti-override-label').textContent = `Recording as: ${row.receivedLabel || row.receivedItemId}`;
            }
            bindRowEvents(node, row);
            container.appendChild(node);
        });
        if (rows.length === 0 && cfg.emptyMessage) {
            container.innerHTML = `<div class="text-muted small py-3">${ESC(cfg.emptyMessage)}</div>`;
        }
    }

    function addRow(data) {
        rows.push({
            uid: 'r' + (++nextIndex) + '_' + Date.now(),
            itemId: data.item_id,
            wtiId: data.warehouse_transfer_item_id || null,
            unitId: data.unit_id || null,
            label: data.label,
            meta: data.meta || '',
            expected: data.expected_quantity ?? '',
            physical: data.physical_quantity ?? '',
            accepted: data.accepted_quantity ?? '',
            damaged: data.damaged_quantity ?? '',
            rejected: data.rejected_quantity ?? '',
            missing: data.missing_quantity ?? '',
            batchNumber: data.batch_number || '',
            manufacturedAt: data.manufactured_at || '',
            expiresAt: data.expires_at || '',
            binId: data.bin_id || null,
            discrepancyNote: data.discrepancy_note || '',
            receivedItemId: data.received_item_id || null,
            receivedLabel: data.received_label || null,
        });
        render();
    }

    function findRowByItem(itemId) {
        return rows.find((r) => String(r.itemId) === String(itemId));
    }

    function applyBarcodeToRow(rowEl, item, batch) {
        if (!rowEl) { return; }
        if (batch && batch.number) {
            const b = rowEl.querySelector('.ti-batch');
            if (b && !b.value) { b.value = batch.number; }
        }
        const mfg = rowEl.querySelector('input[name$="[manufactured_at]"]');
        const exp = rowEl.querySelector('input[name$="[expires_at]"]');
        if (batch) {
            if (mfg && !mfg.value && batch.manufactured_at) { mfg.value = batch.manufactured_at; }
            if (exp && !exp.value && batch.expires_at) {
                exp.value = batch.expires_at;
                if (batch.expires_at < new Date().toISOString().slice(0, 10)) {
                    toast(`Warning: batch ${batch.number || ''} expired on ${batch.expires_at}.`, 'warning');
                }
            }
        }
        const phys = rowEl.querySelector('.ti-qty[name$="[physical_quantity]"]');
        if (phys) { phys.focus(); phys.select(); }
    }

    function rowElementFor(itemId) {
        const uid = findRowByItem(itemId)?.uid;
        if (!uid) { return null; }
        return qs(cfg.linesEl)?.querySelector(`[data-row-id="${uid}"]`) || null;
    }

    async function lookupBarcode(code) {
        const res = await fetch(`${cfg.barcodeLookupUrl}?code=${encodeURIComponent(code)}`, {
            headers: { 'Accept': 'application/json' },
        });
        if (!res.ok) {
            const body = await res.json().catch(() => ({}));
            toast(body.message || 'Barcode lookup failed.', 'error');
            return;
        }
        const data = await res.json();
        if (!data.found) {
            toast(`Unknown or inactive barcode: ${code}`, 'error');
            return;
        }
        const item = data.item;
        if (!item || !item.is_active) {
            toast('Barcode is not linked to an active item.', 'error');
            return;
        }
        const batch = data.batch || null;

        if (cfg.linkedMode) {
            const el = rowElementFor(item.id);
            if (el) {
                applyBarcodeToRow(el, item, batch);
                toast(`Matched ${item.sku} — ${item.name}`, 'success');
            } else {
                toast(`${item.sku} is not on this Transfer In.`, 'warning');
            }
            return;
        }

        const existing = findRowByItem(item.id);
        if (existing) {
            showDuplicateChoice(item, batch);
            return;
        }
        addRow({
            item_id: item.id,
            label: `${item.sku} — ${item.name}`,
            meta: item.barcode ? `Barcode ${item.barcode}` : '',
            unit_id: item.unit_id,
            batch_number: batch?.number || '',
            expires_at: batch?.expires_at || '',
            manufactured_at: batch?.manufactured_at || '',
        });
        const last = qs(cfg.linesEl)?.lastElementChild;
        if (last) { applyBarcodeToRow(last, item, batch); }
        toast(`Added ${item.sku} — ${item.name}`, 'success');
    }

    function showDuplicateChoice(item, batch) {
        const modalEl = document.getElementById('tiDupModal');
        if (!modalEl || !window.bootstrap) {
            toast(`${item.sku} already has a line — use the existing line.`, 'warning');
            const el = rowElementFor(item.id);
            if (el) { applyBarcodeToRow(el, item, batch); }
            return;
        }
        document.getElementById('tiDupText').textContent = `${item.sku} — ${item.name} is already on this TI.`;
        const modal = new bootstrap.Modal(modalEl);
        document.getElementById('tiDupAdd').onclick = () => {
            addRow({
                item_id: item.id,
                label: `${item.sku} — ${item.name}`,
                meta: item.barcode ? `Barcode ${item.barcode}` : '',
                unit_id: item.unit_id,
                batch_number: batch?.number || '',
                expires_at: batch?.expires_at || '',
                manufactured_at: batch?.manufactured_at || '',
            });
            const last = qs(cfg.linesEl)?.lastElementChild;
            if (last) { applyBarcodeToRow(last, item, batch); }
            modal.hide();
        };
        document.getElementById('tiDupExisting').onclick = () => {
            const el = rowElementFor(item.id);
            if (el) { applyBarcodeToRow(el, item, batch); }
            modal.hide();
        };
        modal.show();
    }

    function bindItemSearch(input, onPick) {
        let timer = null;
        let resultsEl = null;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            const q = input.value.trim();
            if (q.length < 2) { if (resultsEl) { resultsEl.remove(); resultsEl = null; } return; }
            timer = setTimeout(async () => {
                const res = await fetch(`${cfg.itemSearchUrl}?q=${encodeURIComponent(q)}`, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) { return; }
                const items = await res.json();
                if (resultsEl) { resultsEl.remove(); }
                if (!items.length) { return; }
                resultsEl = document.createElement('div');
                resultsEl.className = 'list-group position-absolute shadow-sm ti-search-results';
                resultsEl.style.zIndex = '1050';
                items.forEach((item) => {
                    const a = document.createElement('button');
                    a.type = 'button';
                    a.className = 'list-group-item list-group-item-action py-1 small';
                    a.textContent = `${item.sku} — ${item.name}${item.unit ? ' (' + item.unit + ')' : ''}`;
                    a.addEventListener('click', () => {
                        onPick(item);
                        input.value = '';
                        resultsEl.remove(); resultsEl = null;
                    });
                    resultsEl.appendChild(a);
                });
                input.parentElement.style.position = 'relative';
                input.parentElement.appendChild(resultsEl);
            }, 250);
        });
        document.addEventListener('click', (e) => {
            if (resultsEl && !resultsEl.contains(e.target) && e.target !== input) {
                resultsEl.remove(); resultsEl = null;
            }
        });
    }

    async function loadBins(branchId) {
        if (!branchId || !cfg.binsUrl) { bins = []; binLoadedFor = null; refreshBinSelects(); return; }
        if (binLoadedFor === branchId) { return; }
        binLoadedFor = branchId;
        const res = await fetch(cfg.binsUrl.replace('{branch}', branchId), { headers: { 'Accept': 'application/json' } });
        bins = res.ok ? await res.json() : [];
        refreshBinSelects();
    }

    function refreshBinSelects() {
        qs(cfg.linesEl)?.querySelectorAll('.ti-bin').forEach((sel) => {
            const selected = sel.value;
            fillSelect(sel, bins, selected);
        });
    }

    function init(config) {
        cfg = config;
        rows = [];
        nextIndex = 0;
        bins = [];
        binLoadedFor = null;

        (config.existingLines || []).forEach((l) => addRow(l));

        const barcodeInput = qs(config.barcodeInput);
        if (barcodeInput) {
            barcodeInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const code = barcodeInput.value.trim();
                    if (code) { barcodeInput.value = ''; lookupBarcode(code); }
                }
            });
        }

        const searchInput = qs(config.searchInput);
        if (searchInput) {
            bindItemSearch(searchInput, (item) => {
                addRow({
                    item_id: item.id,
                    label: `${item.sku} — ${item.name}`,
                    meta: item.barcode ? `Barcode ${item.barcode}` : '',
                    unit_id: item.unit_id,
                });
                const last = qs(cfg.linesEl)?.lastElementChild;
                if (last) {
                    const phys = last.querySelector('.ti-qty[name$="[physical_quantity]"]');
                    if (phys) { phys.focus(); }
                }
                toast(`Added ${item.sku}`, 'success');
            });
        }

        if (config.branchId) { loadBins(config.branchId); }

        // Expose for branch-switch pickers on the create page.
        window.tiReceiveSetBranch = (id) => { binLoadedFor = null; loadBins(id); };
    }

    return { init };
})();
