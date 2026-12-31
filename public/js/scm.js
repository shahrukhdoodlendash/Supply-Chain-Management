document.addEventListener('DOMContentLoaded', function () {
    // Reusable Bootstrap 5 Toast helper
    const toastContainer = document.getElementById('scmToastContainer');

    window.scmToast = function (message, type = 'success') {
        if (!toastContainer || typeof bootstrap === 'undefined' || !message) {
            return;
        }

        const styles = {
            success: { bg: 'border-success', icon: 'bi-check-circle-fill text-success' },
            warning: { bg: 'border-warning', icon: 'bi-exclamation-circle-fill text-warning' },
            error: { bg: 'border-danger', icon: 'bi-exclamation-triangle-fill text-danger' },
            info: { bg: 'border-primary', icon: 'bi-info-circle-fill text-primary' },
        };

        const cfg = styles[type] || styles.info;
        const el = document.createElement('div');
        el.className = `toast align-items-center bg-white border shadow-sm ${cfg.bg}`;
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.setAttribute('aria-live', 'polite');
        el.setAttribute('aria-atomic', 'true');
        el.style.borderLeftWidth = '3px';

        const wrapper = document.createElement('div');
        wrapper.className = 'd-flex';

        const body = document.createElement('div');
        body.className = 'toast-body d-flex align-items-center gap-2 small py-2';

        const icon = document.createElement('i');
        icon.className = `bi ${cfg.icon}`;

        const text = document.createElement('span');
        text.textContent = message;

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn-close me-2 m-auto';
        closeBtn.setAttribute('data-bs-dismiss', 'toast');
        closeBtn.setAttribute('aria-label', 'Close');

        body.appendChild(icon);
        body.appendChild(text);
        wrapper.appendChild(body);
        wrapper.appendChild(closeBtn);
        el.appendChild(wrapper);

        toastContainer.appendChild(el);
        const toast = new bootstrap.Toast(el, {
            delay: type === 'error' ? 6000 : 4000,
            autohide: true,
        });
        el.addEventListener('hidden.bs.toast', () => el.remove());
        toast.show();
    };

    // Show server flash messages via toast
    if (toastContainer) {
        const flashSuccess = toastContainer.getAttribute('data-flash-success');
        const flashWarning = toastContainer.getAttribute('data-flash-warning');
        if (flashSuccess) {
            window.scmToast(flashSuccess, 'success');
        }
        if (flashWarning) {
            window.scmToast(flashWarning, 'warning');
        }
    }

    // Mobile sidebar toggle
    const sidebar = document.getElementById('scmSidebar');
    const backdrop = document.getElementById('scmSidebarBackdrop');
    const toggleButtons = document.querySelectorAll('[data-sidebar-toggle]');

    function toggleSidebar(forceState) {
        if (!sidebar || !backdrop) {
            return;
        }
        const shouldShow = typeof forceState === 'boolean'
            ? forceState
            : !sidebar.classList.contains('show');
        sidebar.classList.toggle('show', shouldShow);
        backdrop.classList.toggle('show', shouldShow);
    }

    toggleButtons.forEach((btn) => {
        btn.addEventListener('click', () => toggleSidebar());
    });

    if (backdrop) {
        backdrop.addEventListener('click', () => toggleSidebar(false));
    }

    // Reusable confirmation modal for destructive actions
    const confirmModalEl = document.getElementById('scmConfirmModal');
    const confirmForm = document.getElementById('scmConfirmForm');
    const confirmTitle = document.getElementById('scmConfirmTitle');
    const confirmMessage = document.getElementById('scmConfirmMessage');
    const confirmMethod = document.getElementById('scmConfirmMethod');
    const confirmBtn = document.getElementById('scmConfirmSubmit');

    if (confirmModalEl && typeof bootstrap !== 'undefined') {
        const confirmModal = new bootstrap.Modal(confirmModalEl);

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-confirm-action]');
            if (!trigger) {
                return;
            }

            event.preventDefault();

            const triggerForm = trigger.tagName === 'FORM' ? trigger : trigger.closest('form');
            const actionUrl = trigger.getAttribute('data-confirm-action')
                || (triggerForm ? triggerForm.getAttribute('action') : null)
                || trigger.getAttribute('href')
                || '';

            // Mirror the source form's fields so required payload inputs
            // (e.g. expiry exception reason) are not lost on confirm.
            confirmForm.querySelectorAll('[data-scm-cloned]').forEach((el) => el.remove());
            if (triggerForm) {
                triggerForm.querySelectorAll('input[name], select[name], textarea[name]').forEach((field) => {
                    if (!field.name || ['_token', '_method'].includes(field.name) || ['submit', 'button', 'image', 'file'].includes(field.type)) {
                        return;
                    }
                    const clone = field.cloneNode();
                    clone.setAttribute('data-scm-cloned', '1');
                    confirmForm.insertBefore(clone, confirmMethod);
                });
            }

            confirmForm.setAttribute('action', actionUrl);
            confirmMethod.value = trigger.getAttribute('data-confirm-method')
                || (triggerForm ? triggerForm.querySelector('input[name="_method"]')?.value : null)
                || 'DELETE';
            confirmTitle.textContent = trigger.getAttribute('data-confirm-title') || 'Confirm Action';
            confirmMessage.textContent = trigger.getAttribute('data-confirm-message') || 'Are you sure you want to proceed?';
            confirmBtn.textContent = trigger.getAttribute('data-confirm-button') || 'Confirm';
            confirmBtn.className = 'btn ' + (trigger.getAttribute('data-confirm-class') || 'btn-danger');
            confirmModal.show();
        });
    }

    // AJAX Status toggle switches
    document.querySelectorAll('[data-toggle-status-url]').forEach((checkbox) => {
        checkbox.addEventListener('change', async function () {
            const url = this.getAttribute('data-toggle-status-url');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const originalState = !this.checked;
            this.disabled = true;

            try {
                const response = await fetch(url, {
                    method: 'PATCH',
                    headers: {
                        'X-CSRF-TOKEN': csrf || '',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ is_active: this.checked }),
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    this.checked = originalState;
                    window.scmToast(payload.message || 'Unable to update status.', 'error');
                } else {
                    const rowBadge = document.querySelector(`[data-status-badge="${this.getAttribute('data-status-target')}"]`);
                    if (rowBadge) {
                        rowBadge.className = this.checked ? 'scm-badge scm-badge-success' : 'scm-badge scm-badge-danger';
                        rowBadge.textContent = this.checked ? 'Active' : 'Inactive';
                    }
                    window.scmToast(payload.message || 'Status updated.', 'success');
                }
            } catch (error) {
                this.checked = originalState;
                window.scmToast('A network error occurred while updating status.', 'error');
            } finally {
                this.disabled = false;
            }
        });
    });

    // Access scope conditional warehouse panel on user forms.
    // Warehouse scope may assign any warehouse; branch scope is limited
    // to warehouses of type "branch" (matching rows carry data-wh-type).
    const scopeSelect = document.getElementById('access_scope');
    const warehousePanel = document.getElementById('warehouseAccessPanel');

    if (scopeSelect && warehousePanel) {
        const syncScopeVisibility = () => {
            const scoped = ['warehouse', 'branch'].includes(scopeSelect.value);
            warehousePanel.classList.toggle('d-none', !scoped);

            warehousePanel.querySelectorAll('[data-wh-type]').forEach((el) => {
                const col = el.closest('.col-md-6');
                const allowed = scopeSelect.value === 'warehouse' || el.dataset.whType === 'branch';
                if (col) {
                    col.classList.toggle('d-none', !allowed);
                }
                el.disabled = !allowed;
            });
        };
        scopeSelect.addEventListener('change', syncScopeVisibility);
        syncScopeVisibility();
    }
});
