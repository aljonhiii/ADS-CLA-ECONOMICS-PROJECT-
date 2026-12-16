/**
 * Academic Management System — Client-Side Scripts (UI/UX PRO MAX)
 * 
 * High-performance interaction design:
 * - Spreadsheet-like keyboard navigation (Arrow keys, Enter, Shift+Enter, Esc)
 * - Rapid roll-call attendance shortcuts (P, A, L, E or 1, 2, 3, 4)
 * - Active row highlighting & non-destructive focus traversal
 * - Real-time auto-saving (zero browser reload)
 * - Toast notification feedback system
 * - WCAG 2.2 AA accessibility and reduced motion compliance
 */

document.addEventListener('DOMContentLoaded', function () {

    // ─── Login Caption Carousel ─────────────────────────
    document.querySelectorAll('[data-auth-copy-carousel]').forEach(function (carousel) {
        const track = carousel.querySelector('.auth-copy-track');
        const slides = Array.from(carousel.querySelectorAll('.auth-copy-slide'));
        const indicators = Array.from(carousel.querySelectorAll('.auth-carousel-indicator'));
        if (!track || slides.length !== indicators.length) return;

        indicators.forEach(function (indicator, index) {
            indicator.addEventListener('click', function () {
                track.style.transform = `translateX(-${index * 100}%)`;
                slides.forEach(function (slide, slideIndex) {
                    const active = slideIndex === index;
                    slide.setAttribute('aria-hidden', active ? 'false' : 'true');
                    slide.toggleAttribute('inert', !active);
                });
                indicators.forEach(function (button, buttonIndex) {
                    const active = buttonIndex === index;
                    button.classList.toggle('is-active', active);
                    button.setAttribute('aria-current', active ? 'true' : 'false');
                });
            });
        });
    });

    // ─── CSRF Token Helper ──────────────────────────────
    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    // ─── Toast Notification System ──────────────────────
    function showToast(message, type = 'success', duration = 3000) {
        let container = document.getElementById('toastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toastContainer';
            container.className = 'ams-toast-container';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.className = `ams-toast ${type}`;

        const iconClass = type === 'success' ? 'bi-check-circle-fill text-success' :
                          type === 'danger'  ? 'bi-exclamation-octagon-fill text-danger' :
                          type === 'warning' ? 'bi-exclamation-triangle-fill text-warning' :
                                               'bi-info-circle-fill text-info';

        toast.innerHTML = `
            <i class="bi ${iconClass} fs-5 flex-shrink-0" aria-hidden="true"></i>
            <span class="flex-grow-1">${message}</span>
            <button type="button" class="btn-close btn-close-white btn-sm ms-2" style="font-size:0.7rem;" aria-label="Close"></button>
        `;

        toast.querySelector('.btn-close').addEventListener('click', function () {
            toast.classList.add('fade-out');
            setTimeout(() => toast.remove(), 250);
        });

        container.appendChild(toast);

        setTimeout(function () {
            toast.classList.add('fade-out');
            setTimeout(() => toast.remove(), 250);
        }, duration);
    }

    // Expose showToast globally
    window.amsToast = showToast;

    // ─── Auto-Dismiss Flash Alerts (Vanish after 3.5 seconds) ───
    const flashAlerts = document.querySelectorAll('.alert.alert-dismissible');
    flashAlerts.forEach(function (alertEl) {
        const timeoutMs = alertEl.classList.contains('alert-danger') ? 5000 : 3500;
        setTimeout(function () {
            if (!document.body.contains(alertEl)) return;
            alertEl.style.transition = 'opacity 0.4s ease, transform 0.4s ease, max-height 0.4s ease, margin 0.4s ease, padding 0.4s ease';
            alertEl.style.opacity = '0';
            alertEl.style.transform = 'translateY(-8px)';
            setTimeout(function () {
                if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                    try {
                        const bsAlert = bootstrap.Alert.getOrCreateInstance(alertEl);
                        if (bsAlert) bsAlert.close();
                    } catch (e) {
                        alertEl.remove();
                    }
                } else {
                    alertEl.remove();
                }
            }, 400);
        }, timeoutMs);
    });

    // ─── Plain CSS Dropdown Support ([data-dropdown]) ───
    function closeAllDropdowns(exceptMenu) {
        document.querySelectorAll('.dropdown-menu.show').forEach(function (menu) {
            if (menu === exceptMenu) return;
            menu.classList.remove('show');
            const toggle = menu.parentElement?.querySelector('[data-dropdown]');
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
        });
    }

    document.querySelectorAll('[data-dropdown]').forEach(function (toggle) {
        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            const menu = toggle.parentElement?.querySelector('.dropdown-menu');
            if (!menu) return;
            const willOpen = !menu.classList.contains('show');
            closeAllDropdowns(menu);
            menu.classList.toggle('show', willOpen);
            toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.dropdown-menu')) {
            closeAllDropdowns();
        }
    });

    function updateUnreadBadge(nextCount) {
        const menu = document.getElementById('notificationMenu');
        const toggle = menu?.closest('.dropdown')?.querySelector('[data-dropdown]');
        const countEl = document.getElementById('notificationUnreadCount');
        const safeCount = Math.max(0, nextCount);

        if (countEl) {
            if (safeCount === 0) {
                countEl.remove();
            } else {
                countEl.dataset.count = String(safeCount);
                countEl.textContent = safeCount > 99 ? '99+' : String(safeCount);
            }
        }
        if (toggle) {
            toggle.setAttribute('aria-label', safeCount === 0 ? 'Notifications' : `Notifications, ${safeCount} unread`);
        }
        if (safeCount === 0 && menu) {
            document.getElementById('markAllNotificationsRead')?.remove();
            if (!menu.querySelector('.notification-empty')) {
                const emptyLi = document.createElement('li');
                emptyLi.className = 'notification-empty';
                emptyLi.textContent = 'No unread notifications.';
                menu.appendChild(emptyLi);
            }
        }
    }

    document.querySelectorAll('[data-notification-id][data-read-url]').forEach(function (item) {
        item.addEventListener('click', function (e) {
            e.stopPropagation();
            if (item.dataset.notificationRead === 'true') return;

            const body = new URLSearchParams({
                notification_id: item.dataset.notificationId,
                csrf_token: getCsrfToken()
            });

            fetch(item.dataset.readUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: body.toString()
            }).then(function (response) {
                if (!response.ok) throw new Error('Notification could not be marked read.');
                return response.json();
            }).then(function (result) {
                if (!result.success) return;

                item.dataset.notificationRead = 'true';
                item.closest('li')?.remove();

                const countEl = document.getElementById('notificationUnreadCount');
                const current = countEl ? (parseInt(countEl.dataset.count, 10) || 0) : 0;
                updateUnreadBadge(current - 1);
            }).catch(function (error) {
                console.error(error);
            });
        });
    });

    const markAllNotifBtn = document.getElementById('markAllNotificationsRead');
    if (markAllNotifBtn) {
        markAllNotifBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            const url = this.getAttribute('data-read-all-url');
            if (!url) return;

            const body = new URLSearchParams({
                action: 'mark_all',
                csrf_token: getCsrfToken()
            });

            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: body.toString()
            }).then(function (response) {
                if (!response.ok) throw new Error('Notifications could not be marked read.');
                return response.json();
            }).then(function (result) {
                if (!result.success) return;
                document.querySelectorAll('#notificationMenu [data-notification-id]').forEach(function (btn) {
                    btn.closest('li')?.remove();
                });
                updateUnreadBadge(0);
            }).catch(function (error) {
                console.error(error);
            });
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllDropdowns();
            document.querySelectorAll('.modal.show').forEach(m => {
                m.classList.remove('show');
            });
            document.body.style.overflow = '';
            const sb = document.getElementById('sidebar');
            const ov = document.getElementById('sidebarOverlay');
            if (sb) sb.classList.remove('show');
            if (ov) ov.classList.remove('show');
        }
    });

    // ─── Plain CSS Tab Controller ([data-tab-target]) ───
    document.querySelectorAll('[data-tab-target]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const targetSelector = this.getAttribute('data-tab-target');
            const targetPane = document.querySelector(targetSelector);
            if (!targetPane) return;

            // Deactivate all sibling tab buttons
            const nav = this.closest('.tabs-nav');
            if (nav) {
                nav.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            }
            this.classList.add('active');

            // Deactivate all sibling tab panes
            const container = targetPane.parentElement;
            if (container) {
                container.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
            }
            targetPane.classList.add('active');
        });
    });

    // ─── Plain CSS Modal Controller ─────────────────────
    function openModal(modalSelector) {
        const modal = document.querySelector(modalSelector);
        if (!modal) return;
        modal.classList.add('show');
        document.body.style.overflow = 'hidden';
        const firstInput = modal.querySelector('input:not([type="hidden"]), select, textarea');
        if (firstInput) setTimeout(() => firstInput.focus(), 100);
    }

    function closeModal(modalEl) {
        if (!modalEl) return;
        modalEl.classList.remove('show');
        if (!document.querySelector('.modal.show')) {
            document.body.style.overflow = '';
        }
    }

    document.querySelectorAll('[data-modal-open]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const target = this.getAttribute('data-modal-open');
            openModal(target);
        });
    });

    document.querySelectorAll('.modal[data-modal-open-on-load="true"]').forEach(function (modal) {
        if (modal.id) openModal(`#${modal.id}`);
    });

    document.querySelectorAll('[data-modal-close]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const modal = this.closest('.modal');
            closeModal(modal);
        });
    });

    // Close on backdrop click (clicking outside .modal-dialog)
    document.querySelectorAll('.modal').forEach(function (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                closeModal(modal);
            }
        });
    });

    // ─── Confirmation Prompts ([data-confirm]) ──────────
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!confirm(this.getAttribute('data-confirm') || 'Are you sure?')) {
                e.preventDefault();
            }
        });
    });

    // ─── Sidebar Toggle (Mobile) ────────────────────────
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function () {
            sidebar.classList.toggle('show');
            if (overlay) overlay.classList.toggle('show');
        });
    }
    if (overlay) {
        overlay.addEventListener('click', function () {
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
        });
    }

    // ─── Grade Matrix Expand/Collapse ───────────────────
    const gradeMatrixCard = document.getElementById('gradeMatrixCard');
    const gradeMatrixExpand = document.getElementById('gradeMatrixExpand');
    if (gradeMatrixCard && gradeMatrixExpand) {
        let fallbackExpanded = false;
        let bodyOverflowBeforeExpand = '';

        function setGradeMatrixExpanded(expanded) {
            const wasExpanded = gradeMatrixCard.classList.contains('grade-matrix-expanded');
            gradeMatrixCard.classList.toggle('grade-matrix-expanded', expanded);
            document.body.classList.toggle('grade-matrix-view-open', expanded);
            gradeMatrixExpand.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            const label = expanded ? 'Exit expanded grade entry' : 'Expand grade entry';
            gradeMatrixExpand.setAttribute('aria-label', label);
            gradeMatrixExpand.title = label;
            gradeMatrixExpand.querySelector('i').className = expanded
                ? 'bi bi-fullscreen-exit'
                : 'bi bi-arrows-fullscreen';

            if (expanded && !wasExpanded) {
                bodyOverflowBeforeExpand = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
            } else if (!expanded && wasExpanded) {
                document.body.style.overflow = bodyOverflowBeforeExpand;
            }
        }

        gradeMatrixExpand.addEventListener('click', function () {
            if (fallbackExpanded) {
                fallbackExpanded = false;
                setGradeMatrixExpanded(false);
                return;
            }

            if (document.fullscreenElement === gradeMatrixCard) {
                document.exitFullscreen().catch(function () {});
                return;
            }

            if (typeof gradeMatrixCard.requestFullscreen === 'function') {
                gradeMatrixCard.requestFullscreen().catch(function () {
                    fallbackExpanded = true;
                    setGradeMatrixExpanded(true);
                });
            } else {
                fallbackExpanded = true;
                setGradeMatrixExpanded(true);
            }
        });

        document.addEventListener('fullscreenchange', function () {
            if (document.fullscreenElement === gradeMatrixCard) {
                fallbackExpanded = false;
                setGradeMatrixExpanded(true);
            } else if (!fallbackExpanded) {
                setGradeMatrixExpanded(false);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && fallbackExpanded && !e.target.closest('.score-input')) {
                fallbackExpanded = false;
                setGradeMatrixExpanded(false);
            }
        });
    }

    // ─── Fullscreen Dean Record Tables ──────────────────
    document.querySelectorAll('[data-fullscreen-target]').forEach(function (toggle) {
        const target = document.querySelector(toggle.getAttribute('data-fullscreen-target'));
        if (!target) return;

        let fallbackExpanded = false;
        let bodyOverflowBeforeExpand = '';
        const prefersViewportMode = toggle.getAttribute('data-fullscreen-mode') === 'viewport'
            || Boolean(target.querySelector('select, input[type="date"]'));

        function setRecordsExpanded(expanded) {
            const wasExpanded = target.classList.contains('records-fullscreen-expanded');
            target.classList.toggle('records-fullscreen-expanded', expanded);
            document.body.classList.toggle('records-fullscreen-view-open', expanded);
            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            const label = expanded ? 'Exit full screen view' : 'View records in full screen';
            toggle.setAttribute('aria-label', label);
            toggle.title = label;
            toggle.innerHTML = expanded
                ? '<i class="bi bi-fullscreen-exit me-1" aria-hidden="true"></i>Exit Full Screen'
                : '<i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i>Full Screen';

            if (expanded && !wasExpanded) {
                bodyOverflowBeforeExpand = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
            } else if (!expanded && wasExpanded) {
                document.body.style.overflow = bodyOverflowBeforeExpand;
            }
        }

        toggle.addEventListener('click', function () {
            if (fallbackExpanded) {
                fallbackExpanded = false;
                setRecordsExpanded(false);
                return;
            }

            if (document.fullscreenElement === target) {
                document.exitFullscreen().catch(function () {});
                return;
            }

            // Use viewport-fixed fullscreen for cards with native date/select filters so pickers & filtering never exit fullscreen
            if (prefersViewportMode || typeof target.requestFullscreen !== 'function') {
                fallbackExpanded = true;
                setRecordsExpanded(true);
                return;
            }

            target.requestFullscreen().catch(function () {
                fallbackExpanded = true;
                setRecordsExpanded(true);
            });
        });

        document.addEventListener('fullscreenchange', function () {
            if (document.fullscreenElement === target) {
                fallbackExpanded = false;
                setRecordsExpanded(true);
            } else if (!fallbackExpanded) {
                setRecordsExpanded(false);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (document.fullscreenElement === target) {
                document.exitFullscreen().catch(function () {});
            } else if (fallbackExpanded) {
                fallbackExpanded = false;
                setRecordsExpanded(false);
            }
        });
    });

    // ─── Global Keyboard Shortcuts (Ctrl+S / ⌘S / Slash / Ctrl+K) ───
    document.addEventListener('keydown', function (e) {
        // Ctrl+S / ⌘S: Submit grades form
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            const matrixForm = document.getElementById('gradesMatrixForm');
            if (matrixForm) {
                matrixForm.requestSubmit();
            }
        }

        // Quick Global Search (/ or Ctrl+K) when not in an input
        const isInputFocused = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
        if (!isInputFocused && (e.key === '/' || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k'))) {
            const searchInput = document.querySelector('[data-table-search]') || document.getElementById('globalHeaderSearch');
            if (searchInput) {
                e.preventDefault();
                searchInput.focus();
                searchInput.select();
            }
        }
    });

    // ─── Live Table Search / Instant Filter ───────────────
    document.querySelectorAll('[data-table-search]').forEach(function (input) {
        const tableId = input.getAttribute('data-table-search');
        const table = document.getElementById(tableId);
        if (!table) return;

        input.addEventListener('input', function () {
            const query = this.value.toLowerCase().trim();
            const rows = table.querySelectorAll('tbody tr');
            let matchCount = 0;

            rows.forEach(function (row) {
                const text = row.textContent.toLowerCase();
                const matches = text.includes(query);
                row.style.display = matches ? '' : 'none';
                if (matches) matchCount++;
            });

            // Update badge if exists
            const badge = document.querySelector(`[data-count-for="${tableId}"]`);
            if (badge) {
                badge.textContent = `${matchCount} shown`;
            }
        });
    });

    // ─── Grading Weight Total Validator ─────────────────
    const weightInputs = document.querySelectorAll('.weight-input');
    const weightPreview = document.getElementById('weightPreview');
    const configuredWeight = Number(weightPreview?.dataset.configuredTotal) || 0;

    function updateWeightTotal() {
        if (!weightPreview) return;
        let proposedWeight = 0;
        weightInputs.forEach(function (input) {
            proposedWeight += Number(input.value) || 0;
        });
        if (proposedWeight <= 0) {
            weightPreview.textContent = `Configured: ${configuredWeight.toFixed(2)}%. Enter a weight to preview the total after adding.`;
            weightPreview.classList.remove('text-danger', 'text-success');
            return;
        }

        const proposedTotal = configuredWeight + proposedWeight;
        const difference = 100 - proposedTotal;
        let status = '';
        if (Math.abs(difference) < 0.01) {
            status = ' Proposed total is valid.';
        } else if (difference > 0) {
            status = ` ${difference.toFixed(2)}% still needed.`;
        } else {
            status = ` ${Math.abs(difference).toFixed(2)}% over the limit.`;
        }
        weightPreview.textContent = `Configured: ${configuredWeight.toFixed(2)}%. After adding: ${proposedTotal.toFixed(2)}%.${status}`;
        weightPreview.classList.toggle('text-danger', difference < -0.01);
        weightPreview.classList.toggle('text-success', Math.abs(difference) < 0.01);
    }

    weightInputs.forEach(function (input) {
        input.addEventListener('input', updateWeightTotal);
    });
    if (weightInputs.length > 0) updateWeightTotal();

    // ═══════════════════════════════════════════════════════════
    // 1. SPREADSHEET GRADE MATRIX (keyboard navigation & live preview)
    // ═══════════════════════════════════════════════════════════
    const scoreInputs = document.querySelectorAll('.score-input');
    let collegeGradeScale = [];
    try {
        collegeGradeScale = JSON.parse(document.getElementById('gradesMatrixTable')?.dataset.collegeGradeScale || '[]');
    } catch (error) {
        collegeGradeScale = [];
    }

    function collegeGradeForPercentage(percentage, status) {
        if (status === 'Fail') return '5.00';
        const band = collegeGradeScale.find(item => percentage >= Number(item.minimum));
        return band ? band.grade : '3.00';
    }

    function recalculateStudentRow(row) {
        if (!row) return;
        const inputs = row.querySelectorAll('.score-input');
        const threshold = parseFloat(row.getAttribute('data-threshold')) || 75.0;
        const badgeEl = row.querySelector('.student-preview-badge');
        if (!badgeEl) return;

        if (row.getAttribute('data-weights-valid') !== 'true') {
            badgeEl.className = 'badge bg-warning text-dark student-preview-badge';
            badgeEl.textContent = 'Weights must total 100%';
            return;
        }

        let totalWeighted = 0;
        let allGraded = true;
        let hasAnyScore = false;
        let hasInvalidScore = false;

        inputs.forEach(function (inp) {
            const max = parseFloat(inp.getAttribute('data-max')) || 100;
            const weight = parseFloat(inp.getAttribute('data-weight')) || 0;
            const raw = inp.value.trim();

            if (raw !== '') {
                hasAnyScore = true;
                const val = Number(raw);
                if (!Number.isFinite(val) || val < 0 || val > max || max <= 0) {
                    hasInvalidScore = true;
                } else {
                    totalWeighted += (val / max) * weight;
                }
            } else {
                allGraded = false;
            }
        });

        totalWeighted = Math.round(totalWeighted * 100) / 100;

        if (hasInvalidScore) {
            badgeEl.className = 'badge bg-danger student-preview-badge';
            badgeEl.textContent = 'Correct invalid scores';
        } else if (allGraded && inputs.length > 0) {
            const result = totalWeighted >= threshold ? 'Pass' : 'Fail';
            const collegeGrade = collegeGradeForPercentage(totalWeighted, result);
            badgeEl.className = `badge ${result === 'Pass' ? 'bg-success' : 'bg-danger'} student-preview-badge`;
            badgeEl.textContent = `${collegeGrade} (${totalWeighted.toFixed(1)}%)`;
        } else if (hasAnyScore) {
            badgeEl.className = 'badge bg-warning text-dark student-preview-badge';
            badgeEl.textContent = `Partial (${totalWeighted.toFixed(1)}%)`;
        } else {
            badgeEl.className = 'badge bg-light text-secondary student-preview-badge';
            badgeEl.textContent = 'N/A';
        }

    }

    function updateActualGradePreview(input) {
        if (!input) return;
        const row = input.closest('tr');
        const previewEl = row?.querySelector('.actual-grade-preview');
        const threshold = parseFloat(input.getAttribute('data-threshold') || row?.getAttribute('data-threshold')) || 75.0;
        const raw = input.value.trim();

        if (raw === '') {
            input.classList.remove('is-error');
            input.setAttribute('aria-invalid', 'false');
            if (previewEl) {
                previewEl.className = 'd-block mt-1 text-muted actual-grade-preview';
                previewEl.textContent = 'Uses system grade';
            }
            return;
        }

        const val = Number(raw);
        if (!Number.isFinite(val) || val < 0 || val > 100) {
            input.classList.add('is-error');
            input.setAttribute('aria-invalid', 'true');
            if (previewEl) {
                previewEl.className = 'd-block mt-1 text-danger fw-semibold actual-grade-preview';
                previewEl.textContent = 'Enter 0 – 100';
            }
            return;
        }

        input.classList.remove('is-error');
        input.setAttribute('aria-invalid', 'false');
        const rounded = Math.round(val * 100) / 100;
        const result = rounded >= threshold ? 'Pass' : 'Fail';
        const collegeGrade = collegeGradeForPercentage(rounded, result);
        if (previewEl) {
            previewEl.className = `d-block mt-1 fw-semibold actual-grade-preview ${result === 'Pass' ? 'text-success' : 'text-danger'}`;
            previewEl.textContent = `Actual: ${collegeGrade} (${result})`;
        }
    }

    document.querySelectorAll('.actual-grade-input').forEach(function (input) {
        input.addEventListener('input', function () {
            updateActualGradePreview(this);
        });
        input.addEventListener('focus', function () {
            const row = this.closest('tr');
            if (row) {
                document.querySelectorAll('tr.is-active-row').forEach(r => r.classList.remove('is-active-row'));
                row.classList.add('is-active-row');
            }
            this.select();
        });
        input.addEventListener('blur', function () {
            const row = this.closest('tr');
            if (row) row.classList.remove('is-active-row');
        });
        updateActualGradePreview(input);
    });

    // Grade Matrix Save vs Finalize modal integration
    const gradesMatrixForm = document.getElementById('gradesMatrixForm');
    const gradesMatrixAction = document.getElementById('gradesMatrixAction');
    const saveAllGradesBtn = document.getElementById('saveAllGradesBtn');
    const openGradesFinalizeBtn = document.getElementById('openGradesFinalizeBtn');
    const confirmGradesFinalizeBtn = document.getElementById('confirmGradesFinalizeBtn');
    const gradesFinalizeSummary = document.getElementById('gradesFinalizeSummary');

    if (saveAllGradesBtn && gradesMatrixAction) {
        saveAllGradesBtn.addEventListener('click', function () {
            gradesMatrixAction.value = 'save_scores';
        });
    }

    if (openGradesFinalizeBtn && gradesFinalizeSummary) {
        openGradesFinalizeBtn.addEventListener('click', function () {
            const rows = document.querySelectorAll('#gradesMatrixTable tbody tr[data-sc-id]');
            let manualCount = 0;
            let systemCount = 0;
            let pendingCount = 0;
            rows.forEach(function (row) {
                const actualInp = row.querySelector('.actual-grade-input');
                const rawActual = actualInp ? actualInp.value.trim() : '';
                if (rawActual !== '' && Number.isFinite(Number(rawActual)) && Number(rawActual) >= 0 && Number(rawActual) <= 100) {
                    manualCount++;
                } else {
                    const badgeText = row.querySelector('.student-preview-badge')?.textContent || '';
                    if (badgeText && badgeText !== 'N/A' && !badgeText.startsWith('Partial') && !badgeText.startsWith('Weights') && !badgeText.startsWith('Correct')) {
                        systemCount++;
                    } else {
                        pendingCount++;
                    }
                }
            });
            gradesFinalizeSummary.innerHTML =
                `<strong>${rows.length}</strong> students total: ` +
                `<strong>${manualCount}</strong> manual actual grade${manualCount === 1 ? '' : 's'}, ` +
                `<strong>${systemCount}</strong> system-calculated, ` +
                `<strong>${pendingCount}</strong> pending.`;
        });
    }

    if (confirmGradesFinalizeBtn && gradesMatrixForm && gradesMatrixAction) {
        confirmGradesFinalizeBtn.addEventListener('click', function () {
            const invalidField = gradesMatrixForm.querySelector('.is-error');
            if (invalidField) {
                const modal = this.closest('.modal');
                closeModal(modal);
                invalidField.focus();
                showToast('Please correct invalid scores or actual final grades before finalizing.', 'danger', 3500);
                return;
            }
            gradesMatrixAction.value = 'finalize_grades';
            gradesMatrixForm.requestSubmit();
        });
    }

    scoreInputs.forEach(function (input) {
        // Focus state: Active row highlight & auto-select
        input.addEventListener('focus', function () {
            this.setAttribute('data-orig-val', this.value);
            const row = this.closest('tr');
            if (row) {
                document.querySelectorAll('tr.is-active-row').forEach(r => r.classList.remove('is-active-row'));
                row.classList.add('is-active-row');
            }
            this.select();
        });

        input.addEventListener('blur', function () {
            const row = this.closest('tr');
            if (row) {
                row.classList.remove('is-active-row');
            }
        });

        // Range validation on input & live calculation preview (no auto-save)
        input.addEventListener('input', function () {
            const max = parseFloat(this.getAttribute('data-max')) || 100;
            const hasValue = this.value.trim() !== '';
            const val = this.valueAsNumber;
            const invalid = hasValue && (!Number.isFinite(val) || val > max || val < 0);
            this.classList.toggle('is-error', invalid);
            this.setAttribute('aria-invalid', invalid ? 'true' : 'false');

            const row = this.closest('tr');
            recalculateStudentRow(row);
        });

        // SPREADSHEET KEYBOARD NAVIGATION (Arrow keys, Enter, Shift+Enter, Esc)
        input.addEventListener('keydown', function (e) {
            const row = this.closest('tr');
            const compId = this.getAttribute('data-comp-id');

            // 1. Move Down: ArrowDown or Enter (without shift)
            if (e.key === 'ArrowDown' || (e.key === 'Enter' && !e.shiftKey)) {
                e.preventDefault();
                let nextRow = row.nextElementSibling;
                while (nextRow && nextRow.style.display === 'none') {
                    nextRow = nextRow.nextElementSibling;
                }
                if (nextRow) {
                    const target = nextRow.querySelector(`.score-input[data-comp-id="${compId}"]`);
                    if (target) {
                        target.focus();
                        target.select();
                    }
                }
            }

            // 2. Move Up: ArrowUp or Shift+Enter
            if (e.key === 'ArrowUp' || (e.key === 'Enter' && e.shiftKey)) {
                e.preventDefault();
                let prevRow = row.previousElementSibling;
                while (prevRow && prevRow.style.display === 'none') {
                    prevRow = prevRow.previousElementSibling;
                }
                if (prevRow) {
                    const target = prevRow.querySelector(`.score-input[data-comp-id="${compId}"]`);
                    if (target) {
                        target.focus();
                        target.select();
                    }
                }
            }

            // 3. Move Right: ArrowRight (if cursor at end or selected)
            if (e.key === 'ArrowRight' && (this.selectionStart === this.value.length || this.selectionStart === 0)) {
                const cell = this.closest('td');
                const nextCell = cell?.nextElementSibling;
                const nextInput = nextCell?.querySelector('.score-input');
                if (nextInput) {
                    e.preventDefault();
                    nextInput.focus();
                    nextInput.select();
                }
            }

            // 4. Move Left: ArrowLeft (if cursor at start or selected)
            if (e.key === 'ArrowLeft' && this.selectionStart === 0) {
                const cell = this.closest('td');
                const prevCell = cell?.previousElementSibling;
                const prevInput = prevCell?.querySelector('.score-input');
                if (prevInput) {
                    e.preventDefault();
                    prevInput.focus();
                    prevInput.select();
                }
            }

            // 5. Escape: Revert to original score
            if (e.key === 'Escape') {
                const orig = this.getAttribute('data-orig-val') || '';
                this.value = orig;
                this.classList.remove('is-error');
                this.setAttribute('aria-invalid', 'false');
                recalculateStudentRow(row);
                showToast('Score edit reverted.', 'info', 1500);
            }
        });
    });

    document.querySelectorAll('#gradesMatrixTable tbody tr[data-sc-id]').forEach(recalculateStudentRow);

    // ═══════════════════════════════════════════════════════════
    // 2. RAPID ROLL-CALL ATTENDANCE (Shortcuts: P, A, L, E / 1-4)
    // ═══════════════════════════════════════════════════════════
    const rosterRows = document.querySelectorAll('tr[data-attendance-row]');
    const isAttendanceLocked = document.getElementById('attendanceRosterTable')?.getAttribute('data-attendance-locked') === 'true';
    let activeRosterIndex = 0;

    function setActiveRosterRow(index, shouldScroll = true) {
        if (!rosterRows.length) return;
        if (index < 0) index = 0;
        if (index >= rosterRows.length) index = rosterRows.length - 1;

        rosterRows.forEach(r => r.classList.remove('roster-active-row'));
        const row = rosterRows[index];
        if (row) {
            row.classList.add('roster-active-row');
            activeRosterIndex = index;
            if (shouldScroll) {
                row.scrollIntoView({ behavior: 'instant', block: 'center' });
            }
        }
    }

    if (rosterRows.length > 0) {
        // Click on student row activates it
        rosterRows.forEach((r, idx) => {
            r.addEventListener('click', function () {
                setActiveRosterRow(idx, false);
            });
        });
        setActiveRosterRow(0, false);
    }

    function recordRosterStatus(row, status) {
        if (!row || isAttendanceLocked) return;
        const pillBtn = row.querySelector(`.attendance-pill-btn[data-status="${status}"]`);
        if (pillBtn) {
            pillBtn.click();
        }
    }

    // Global Key Listener for Rapid Roll Call
    document.addEventListener('keydown', function (e) {
        // Only trigger roll call keys when NOT focused in an input/textarea
        const tag = document.activeElement?.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
        if (!rosterRows.length) return;

        const key = e.key.toUpperCase();
        const currentRow = rosterRows[activeRosterIndex];

        if (key === 'P' || key === '1') {
            e.preventDefault();
            recordRosterStatus(currentRow, 'Present');
        } else if (key === 'A' || key === '2') {
            e.preventDefault();
            recordRosterStatus(currentRow, 'Absent');
        } else if (key === 'L' || key === '3') {
            e.preventDefault();
            recordRosterStatus(currentRow, 'Late');
        } else if (key === 'E' || key === '4') {
            e.preventDefault();
            recordRosterStatus(currentRow, 'Excused');
        } else if (key === 'ARROWDOWN') {
            e.preventDefault();
            setActiveRosterRow(activeRosterIndex + 1);
        } else if (key === 'ARROWUP') {
            e.preventDefault();
            setActiveRosterRow(activeRosterIndex - 1);
        }
    });

    function recalculateLocalAttendanceKpis() {
        let pres = 0, abs = 0, late = 0, exc = 0;
        const rows = document.querySelectorAll('tr[data-attendance-row]');
        rows.forEach(function (row) {
            const activePill = row.querySelector('.attendance-pill-btn.active');
            if (activePill) {
                const s = activePill.getAttribute('data-status');
                if (s === 'Present') pres++;
                else if (s === 'Absent') abs++;
                else if (s === 'Late') late++;
                else if (s === 'Excused') exc++;
            }
        });
        const total = pres + late + abs + exc;
        const rate = total > 0 ? Math.round(((pres + late) / total) * 1000) / 10 : null;

        const elPres = document.getElementById('metricPresent');
        const elAbs  = document.getElementById('metricAbsent');
        const elLate = document.getElementById('metricLate');
        const elExc  = document.getElementById('metricExcused');
        const elRate = document.getElementById('metricRate');

        if (elPres) elPres.textContent = pres;
        if (elAbs) elAbs.textContent = abs;
        if (elLate) elLate.textContent = late;
        if (elExc) elExc.textContent = exc;
        if (elRate) elRate.textContent = rate === null ? 'N/A' : rate + '%';
    }

    // Status pill clicks (Updates selection & form radios without auto-saving)
    document.querySelectorAll('.attendance-pill-btn').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (isAttendanceLocked || this.disabled) return;
            const status = this.getAttribute('data-status');
            const group = this.closest('.attendance-pills-group');
            const clickedRow = this.closest('tr[data-attendance-row]');

            // Set UI active immediately
            if (group) {
                group.querySelectorAll('.attendance-pill-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');

                // Update hidden radio for form submission
                const radio = group.closest('tr')?.querySelector(`input[type="radio"][value="${status}"]`);
                if (radio) radio.checked = true;
            }

            recalculateLocalAttendanceKpis();

            // Auto-advance to next visible student row and scroll instantly
            if (clickedRow && rosterRows.length > 0) {
                const rowsArr = Array.from(rosterRows);
                const currentIdx = rowsArr.indexOf(clickedRow);
                if (currentIdx !== -1) {
                    for (let nextIdx = currentIdx + 1; nextIdx < rowsArr.length; nextIdx++) {
                        if (rowsArr[nextIdx].style.display !== 'none') {
                            setActiveRosterRow(nextIdx, true);
                            break;
                        }
                    }
                }
            }
        });
    });

    // Mark All Present (Updates all rows locally without auto-saving)
    const markAllBtn = document.getElementById('markAllPresent');
    if (markAllBtn) {
        markAllBtn.addEventListener('click', function (e) {
            e.preventDefault();
            document.querySelectorAll('.attendance-pill-btn[data-status="Present"]').forEach(btn => {
                const group = btn.closest('.attendance-pills-group');
                if (group) {
                    group.querySelectorAll('.attendance-pill-btn').forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                }
            });

            document.querySelectorAll('input[type="radio"][value="Present"]').forEach(r => r.checked = true);

            recalculateLocalAttendanceKpis();
            showToast('All students marked <strong>Present</strong>. Click Save Attendance to commit.', 'info', 3000);
        });
    }

    // ─── Preset Templates Loader (Grading Components) ───
    document.querySelectorAll('[data-preset-weights]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const nameInput = document.querySelector('input[name="component_name"]');
            const weightInput = document.querySelector('input[name="weight_percentage"]');
            const maxInput = document.querySelector('input[name="maximum_score"]');

            const name = this.getAttribute('data-name');
            const weight = this.getAttribute('data-weight');
            const max = this.getAttribute('data-max') || '100';

            if (nameInput) nameInput.value = name;
            if (weightInput) weightInput.value = weight;
            if (maxInput) maxInput.value = max;

            updateWeightTotal();
            if (nameInput) nameInput.focus();
            showToast(`Preset loaded: <strong>${name} (${weight}%)</strong>. Click 'Add' to save.`, 'info', 2500);
        });
    });

    // ─── Fade-in Animation Trigger ──────────────────────
    const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('fade-in-up');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.1 });

    document.querySelectorAll('.animate-on-scroll').forEach(function (el) {
        observer.observe(el);
    });

});
