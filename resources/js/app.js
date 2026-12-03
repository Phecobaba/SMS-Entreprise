import './bootstrap';

const oakSheets = () => {
    document.querySelectorAll('.oak-scrim[data-open]').forEach((sheet) => sheet.removeAttribute('data-open'));
};

document.addEventListener('click', (event) => {
    const sidebarOpen = event.target.closest('[data-sidebar-open]');
    if (sidebarOpen) {
        document.body.setAttribute('data-sidebar-open', '');
        sidebarOpen.setAttribute('aria-expanded', 'true');
        document.querySelector('[data-sidebar-close]')?.focus();
        return;
    }
    const sidebarClose = event.target.closest('[data-sidebar-close]');
    if (sidebarClose) {
        document.body.removeAttribute('data-sidebar-open');
        document.querySelector('[data-sidebar-open]')?.setAttribute('aria-expanded', 'false');
        document.querySelector('[data-sidebar-open]')?.focus();
        return;
    }
    const tooltip = event.target.closest('[data-oak-tooltip-trigger]');
    if (tooltip) {
        const wrapper = tooltip.closest('[data-oak-tooltip]');
        const opening = !wrapper.hasAttribute('data-open');
        document.querySelectorAll('[data-oak-tooltip][data-open]').forEach((item) => {
            item.removeAttribute('data-open');
            item.querySelector('[data-oak-tooltip-trigger]')?.setAttribute('aria-expanded', 'false');
        });
        wrapper.toggleAttribute('data-open', opening);
        tooltip.setAttribute('aria-expanded', String(opening));
        return;
    }
    document.querySelectorAll('[data-oak-tooltip][data-open]').forEach((item) => {
        item.removeAttribute('data-open');
        item.querySelector('[data-oak-tooltip-trigger]')?.setAttribute('aria-expanded', 'false');
    });

    const credentials = event.target.closest('[data-copy-credentials]');
    if (credentials) {
        const sheet = document.querySelector('[data-credential-sheet]');
        const status = document.querySelector('[data-copy-status]');
        const text = [...(sheet?.querySelectorAll('[data-credential-slip]') ?? [])].map((slip) => {
            const username = slip.querySelector('[data-credential-username]')?.textContent.trim() ?? '';
            const password = slip.querySelector('[data-credential-password]')?.textContent.trim() ?? '';
            return `Username: ${username}\nPassword: ${password}`;
        }).join('\n\n');
        const confirm = (message) => {
            if (!status) return;
            status.textContent = message;
            window.clearTimeout(status._oakTimer);
            status._oakTimer = window.setTimeout(() => { status.textContent = ''; }, 3500);
        };
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(text).then(() => confirm('Copied')).catch(() => {
                const selection = window.getSelection();
                const range = document.createRange();
                range.selectNodeContents(sheet);
                selection.removeAllRanges();
                selection.addRange(range);
                confirm('Copy is unavailable. The details are selected; press copy.');
            });
        } else {
            const selection = window.getSelection();
            const range = document.createRange();
            range.selectNodeContents(sheet);
            selection.removeAllRanges();
            selection.addRange(range);
            confirm('Copy is unavailable. The details are selected; press copy.');
        }
        return;
    }

    const copy = event.target.closest('[data-copy-text]');
    if (copy) {
        navigator.clipboard?.writeText(copy.dataset.copyText).then(() => {
            copy.textContent = 'Copied';
        });
        return;
    }

    const opener = event.target.closest('[data-open-sheet]');
    if (opener) {
        event.preventDefault();
        const sheet = document.getElementById(opener.dataset.openSheet);
        if (!sheet) return;
        sheet._oakReturnFocus = document.activeElement;
        sheet.setAttribute('data-open', '');
        sheet.querySelector('button, a, input, select, textarea')?.focus();
        return;
    }

    const group = event.target.closest('[data-more-group]');
    if (group) {
        const sheet = group.closest('.oak-sheet');
        sheet.querySelector('[data-more-root]').hidden = true;
        sheet.querySelector(`[data-more-panel="${group.dataset.moreGroup}"]`).hidden = false;
        sheet.querySelector('[data-more-back]')?.focus();
        return;
    }

    const back = event.target.closest('[data-more-back]');
    if (back) {
        const sheet = back.closest('.oak-sheet');
        sheet.querySelectorAll('[data-more-panel]').forEach((panel) => { panel.hidden = true; });
        sheet.querySelector('[data-more-root]').hidden = false;
        sheet.querySelector('[data-more-group]')?.focus();
        return;
    }

    const closer = event.target.closest('[data-close-sheet]');
    const scrim = closer?.closest('.oak-scrim') ?? (event.target.classList?.contains('oak-scrim') ? event.target : null);
    if (scrim) {
        scrim.removeAttribute('data-open');
        scrim._oakReturnFocus?.focus?.();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        document.body.removeAttribute('data-sidebar-open');
        document.querySelector('[data-sidebar-open]')?.setAttribute('aria-expanded', 'false');
        oakSheets();
        document.querySelectorAll('[data-oak-tooltip][data-open]').forEach((item) => {
            item.removeAttribute('data-open');
            item.querySelector('[data-oak-tooltip-trigger]')?.setAttribute('aria-expanded', 'false');
        });
    }
});

const startTicker = (ticker) => {
    if (ticker.dataset.ready) return;
    ticker.dataset.ready = 'true';
    const items = [...ticker.querySelectorAll('.oak-ticker-track > a')];
    const phoneItem = ticker.querySelector('[data-ticker-static]');
    const pause = ticker.querySelector('[data-ticker-pause]');
    const pauseLabel = pause?.querySelector('[data-ticker-pause-label]');
    let index = 0;
    let timer = null;

    const show = () => {
        const item = items[index];
        if (!item || !phoneItem) return;
        phoneItem.replaceChildren(item.children[1].cloneNode(true), document.createTextNode(` · ${item.children[2].textContent}`));
        phoneItem.href = item.href;
        phoneItem.removeAttribute('data-fade');
        void phoneItem.offsetWidth;
        phoneItem.setAttribute('data-fade', '');
    };
    const stop = () => { window.clearInterval(timer); timer = null; };
    const start = () => {
        if (timer || !items.length || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        timer = window.setInterval(() => { index = (index + 1) % items.length; show(); }, 5000);
    };

    pause?.addEventListener('click', () => {
        const paused = pause.getAttribute('aria-pressed') !== 'true';
        pause.setAttribute('aria-pressed', String(paused));
        pause.setAttribute('aria-label', paused ? 'Resume moving notifications' : 'Pause moving notifications');
        if (pauseLabel) pauseLabel.textContent = paused ? 'Play' : 'Pause';
        ticker.toggleAttribute('data-paused', paused);
        paused ? stop() : start();
    });
    ticker.addEventListener('focusin', stop);
    ticker.addEventListener('focusout', () => { if (pause?.getAttribute('aria-pressed') !== 'true') start(); });
    start();
};

const bootGuestForms = () => {
    document.querySelectorAll('[data-auth-form]').forEach((form) => {
        if (form.dataset.ready) return;
        form.dataset.ready = 'true';
        form.addEventListener('submit', () => {
            const button = form.querySelector('[type="submit"]');
            if (!button || button.disabled) return;
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            const label = button.querySelector('[data-submit-label]');
            if (label) label.textContent = button.dataset.loadingLabel || 'Please wait';
        });
    });
};

const bootAssignmentForms = () => {
    document.querySelectorAll('[data-require-choice]').forEach((form) => {
        if (form.dataset.ready) return;
        form.dataset.ready = 'true';
        form.addEventListener('submit', (event) => {
            const hasChoice = [...form.querySelectorAll('input[type="checkbox"]')].some((input) => input.checked);
            const error = form.querySelector('[data-choice-error]');
            if (!hasChoice) {
                event.preventDefault();
                if (error) error.hidden = false;
                form.querySelector('input[type="checkbox"]')?.focus();
            } else if (error) error.hidden = true;
        });
    });

    document.querySelectorAll('[data-change-form]').forEach((form) => {
        if (form.dataset.ready) return;
        form.dataset.ready = 'true';
        const controls = [...form.querySelectorAll('input[type="checkbox"]:not(:disabled), select[name^="teachers"]')];
        const initial = controls.map((control) => control.type === 'checkbox' ? control.checked : control.value);
        const review = form.querySelector('[data-review-button]');
        const update = () => {
            const changed = controls.some((control, index) => (control.type === 'checkbox' ? control.checked : control.value) !== initial[index]);
            if (review) review.disabled = !changed;
        };
        controls.forEach((control) => control.addEventListener('change', update));
        update();
    });
};

const bootResultSectionForms = () => {
    document.querySelectorAll('[data-result-section-form], [data-result-scope-form]').forEach((form) => {
        if (form.dataset.ready) return;
        form.dataset.ready = 'true';
        const section = form.querySelector('[data-result-section]');
        const level = form.querySelector('[data-result-level]');
        const classField = form.querySelector('[data-result-class-field]');
        const classSelect = form.querySelector('[data-result-class]');
        const update = () => {
            if (section) {
                const selected = section.value;
                form.querySelectorAll('[data-section-id]').forEach((item) => {
                    const visible = selected !== '' && item.dataset.sectionId === selected;
                    item.hidden = !visible;
                    if (!visible && item.matches('option')) item.selected = false;
                    if (!visible) item.querySelectorAll?.('input').forEach((input) => { input.checked = false; });
                });
                const allLevels = form.querySelector('[data-all-levels-option]');
                const sectionName = section.selectedOptions[0]?.textContent ?? 'selected Section';
                if (allLevels) allLevels.textContent = `All levels in ${selected === '' ? 'selected Section' : sectionName}`;
            }
            if (level && classField && classSelect) {
                const selectedLevel = level.value;
                classField.hidden = selectedLevel === '';
                classSelect.disabled = selectedLevel === '';
                classSelect.querySelectorAll('[data-level-id]').forEach((option) => {
                    const visible = selectedLevel !== '' && option.dataset.levelId === selectedLevel;
                    option.hidden = !visible;
                    if (!visible) option.selected = false;
                });
            }
        };
        section?.addEventListener('change', update);
        level?.addEventListener('change', update);
        update();
    });
};

const bootHeadPickers = () => {
    document.querySelectorAll('[data-head-picker]').forEach((picker) => {
        if (picker.dataset.ready) return;
        picker.dataset.ready = 'true';
        const search = picker.querySelector('[data-head-search]');
        const select = picker.querySelector('[data-head-select]');
        const count = picker.querySelector('[data-head-count]');
        const options = [...(select?.querySelectorAll('option[data-head-name]') ?? [])];
        const filter = () => {
            const query = search.value.trim().toLocaleLowerCase();
            let visible = 0;
            options.forEach((option) => {
                const matches = query === '' || option.dataset.headName.includes(query);
                option.hidden = !matches;
                if (matches) visible += 1;
            });
            if (count) count.textContent = String(visible);
        };
        search?.addEventListener('input', filter);
        filter();
    });
};

const bootStaffRoleForms = () => {
    document.querySelectorAll('[data-staff-role-form]').forEach((form) => {
        if (form.dataset.roleReady) return;
        form.dataset.roleReady = 'true';
        const role = form.querySelector('[data-staff-role]');
        const work = form.querySelector('[data-work-sections]');
        const head = form.querySelector('[data-head-section]');
        const confirm = form.querySelector('[data-head-replace-confirm]');
        const confirmText = form.querySelector('[data-head-replace-text]');
        const accountName = () => (form.querySelector('input[name="name"]')?.value
            || document.querySelector('.ad-page-head h1')?.textContent || '').trim();
        const updateReplacement = () => {
            const selected = form.querySelector('input[name="head_section_id"]:checked');
            const current = selected?.dataset.currentHead?.trim() || '';
            const replacing = current !== '' && current !== accountName();
            if (confirm) confirm.hidden = !replacing;
            if (confirmText && replacing) {
                const section = selected.closest('label')?.querySelector('.ad-tick-main')?.childNodes[0]?.textContent?.trim() || 'this Section';
                confirmText.textContent = `Replace ${current} as Head of ${section}?`;
            }
        };
        const update = () => {
            const isHead = role?.value !== '' && role.value === form.dataset.headRoleId;
            if (work) work.hidden = isHead;
            if (head) head.hidden = !isHead;
            work?.querySelectorAll('input').forEach((input) => { input.disabled = isHead; });
            head?.querySelectorAll('input[name="head_section_id"]').forEach((input) => {
                input.disabled = !isHead;
                input.required = isHead;
            });
            if (!isHead && confirm) confirm.hidden = true;
            if (isHead) updateReplacement();
        };
        role?.addEventListener('change', update);
        form.querySelector('input[name="name"]')?.addEventListener('input', updateReplacement);
        head?.addEventListener('change', updateReplacement);
        update();
    });
};

const bootRoleDashboardTabs = () => {
    document.querySelectorAll('[data-role-tabs]').forEach((tabs) => {
        if (tabs.dataset.ready) return;
        tabs.dataset.ready = 'true';
        const buttons = [...tabs.querySelectorAll('[data-role-tab]')];
        const blocks = [...document.querySelectorAll('[data-role-block]')];
        const show = (role) => {
            buttons.forEach((button) => button.setAttribute('aria-selected', button.dataset.roleTab === role ? 'true' : 'false'));
            blocks.forEach((block) => block.toggleAttribute('data-phone-hidden', block.dataset.roleBlock !== role));
        };
        buttons.forEach((button) => button.addEventListener('click', () => show(button.dataset.roleTab)));
        show(tabs.dataset.defaultRole);
    });
};

const bootSheetOpeners = () => {
    document.querySelectorAll('[data-open-sheet]').forEach((opener) => {
        if (opener.dataset.sheetReady) return;
        opener.dataset.sheetReady = 'true';
        opener.addEventListener('click', (event) => {
            event.preventDefault();
            const sheet = document.getElementById(opener.dataset.openSheet);
            if (!sheet) return;
            sheet._oakReturnFocus = opener;
            sheet.setAttribute('data-open', '');
            sheet.querySelector('button, a, input, select, textarea')?.focus();
        });
    });
};

const bootPriorityAAcademics = () => {
    document.querySelectorAll('[data-confirm-results]').forEach((checkbox) => {
        if (checkbox.dataset.ready) return;
        checkbox.dataset.ready = 'true';
        const button = checkbox.closest('form')?.querySelector('[data-confirm-results-button]');
        const update = () => { if (button) button.disabled = !checkbox.checked; };
        checkbox.addEventListener('change', update);
        update();
    });

    document.querySelectorAll('[data-attendance-roll]').forEach((form) => {
        if (form.dataset.ready) return;
        form.dataset.ready = 'true';
        const radios = [...form.querySelectorAll('.b2-marks input[type="radio"]')];
        const update = () => {
            const checked = radios.filter((radio) => radio.checked);
            const present = checked.filter((radio) => radio.value === 'Present').length;
            const absent = checked.filter((radio) => radio.value === 'Absent').length;
            const pupils = new Set(radios.map((radio) => radio.name)).size;
            const set = (selector, value) => { const node = form.querySelector(selector); if (node) node.textContent = String(value); };
            set('[data-attendance-present]', present);
            set('[data-attendance-absent]', absent);
            set('[data-attendance-unmarked]', Math.max(0, pupils - checked.length));
        };
        radios.forEach((radio) => radio.addEventListener('change', update));
        update();
    });
};

const bootResultScoreGrids = () => {
    document.querySelectorAll('[data-score-grid]').forEach((grid) => {
        if (grid.dataset.ready) return;
        grid.dataset.ready = 'true';
        const form = grid.closest('form');
        let dirty = false;
        const bands = JSON.parse(grid.dataset.bands || '[]');
        const subjectTotal = Number(grid.dataset.subjectTotal || 100);
        const displayScore = (value) => Number.isFinite(Number(value)) ? String(Number(value)) : '';
        const grade = (value) => {
            const percentage = subjectTotal > 0 ? Math.round((value / subjectTotal) * 100) : 0;
            return bands.find((band) => percentage >= band.min && percentage <= band.max)?.grade || '';
        };
        const updateRow = (row) => {
            const inputs = [...row.querySelectorAll('input[data-max]')];
            let entered = 0;
            let total = 0;
            inputs.forEach((input) => {
                const raw = input.value.trim();
                if (raw === '') { input.classList.remove('bad'); return; }
                entered += 1;
                const value = Number(raw);
                const bad = !/^\d+(?:\.5)?$/.test(raw) || value < 0 || value > Number(input.dataset.max);
                input.classList.toggle('bad', bad);
                input.setAttribute('aria-invalid', bad ? 'true' : 'false');
                if (!Number.isNaN(value)) total += value;
            });
            const summary = row.querySelector('.sum');
            const totalCell = row.querySelector('.tot');
            const gradeCell = row.querySelector('.gr');
            const rowGrade = entered ? grade(total) : '';
            if (summary) summary.textContent = entered ? `Total ${displayScore(total)}${rowGrade ? ` · ${rowGrade}` : ''}` : 'Not entered';
            if (totalCell) totalCell.textContent = entered ? displayScore(total) : '';
            if (gradeCell) gradeCell.textContent = rowGrade;
        };
        const updateCount = () => {
            const rows = [...grid.querySelectorAll('[data-score-row]')];
            const entered = rows.filter((row) => [...row.querySelectorAll('input[data-max]')].some((input) => input.value.trim() !== '')).length;
            const count = form?.querySelector('[data-score-count]');
            if (count) count.textContent = String(entered);
            const blank = form?.querySelector('[data-score-blank]');
            if (blank) blank.textContent = String(Math.max(0, rows.length - entered));
        };
        grid.addEventListener('input', (event) => {
            if (!(event.target instanceof HTMLInputElement)) return;
            dirty = true; updateRow(event.target.closest('[data-score-row]')); updateCount();
        });
        grid.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' || !(event.target instanceof HTMLInputElement)) return;
            event.preventDefault();
            const row = event.target.closest('[data-score-row]');
            const rows = [...grid.querySelectorAll('[data-score-row]')];
            const column = [...row.querySelectorAll('input[data-max]')].indexOf(event.target);
            for (let index = rows.indexOf(row) + 1; index < rows.length; index += 1) {
                const next = rows[index].querySelectorAll('input[data-max]')[column];
                if (next && !next.readOnly && !next.disabled) { next.focus(); break; }
            }
        });
        grid.addEventListener('paste', (event) => {
            if (!(event.target instanceof HTMLInputElement)) return;
            const text = event.clipboardData?.getData('text') || '';
            if (!text.includes('\t') && !text.includes('\n')) return;
            event.preventDefault();
            const rows = [...grid.querySelectorAll('[data-score-row]')];
            let rowIndex = rows.indexOf(event.target.closest('[data-score-row]'));
            const startInputs = [...rows[rowIndex].querySelectorAll('input[data-max]')];
            const columnIndex = startInputs.indexOf(event.target);
            text.replace(/\r/g, '').trimEnd().split('\n').forEach((line) => {
                const row = rows[rowIndex++]; if (!row) return;
                const inputs = [...row.querySelectorAll('input[data-max]')];
                let targetColumn = columnIndex;
                line.split('\t').forEach((value) => {
                    while (inputs[targetColumn]?.readOnly || inputs[targetColumn]?.disabled) targetColumn += 1;
                    if (inputs[targetColumn]) inputs[targetColumn].value = value.trim();
                    targetColumn += 1;
                });
                updateRow(row);
            });
            dirty = true; updateCount();
        });
        form?.addEventListener('submit', () => { dirty = false; });
        window.addEventListener('beforeunload', (event) => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
        grid.querySelectorAll('[data-score-row]').forEach(updateRow); updateCount();
    });
};

const bootTeacherAssignmentGrids = () => {
    document.querySelectorAll('[data-teacher-assignment-grid]').forEach((form) => {
        if (form.dataset.ready) return;
        form.dataset.ready = 'true';
        const boxes = [...form.querySelectorAll('[data-grid-pair]')];
        const original = new Set(JSON.parse(form.dataset.originalPairs || '[]').map(String));
        const summary = form.querySelector('[data-grid-summary]');
        const warning = form.querySelector('[data-grid-warning]');
        const save = form.querySelector('[data-grid-save]');
        const rowControls = [...form.querySelectorAll('[data-grid-row-all]')];
        const columnControls = [...form.querySelectorAll('[data-grid-column-all]')];
        form.querySelectorAll('.tag-all-control[hidden]').forEach((control) => { control.hidden = false; });
        const matchingBoxes = (control) => boxes.filter((box) => (
            control.matches('[data-grid-row-all]')
                ? box.dataset.subjectId === control.dataset.gridRowAll
                : box.dataset.classId === control.dataset.gridColumnAll
        ));
        const updateControl = (control) => {
            const matching = matchingBoxes(control);
            const checked = matching.filter((box) => box.checked).length;
            control.disabled = matching.length === 0;
            control.checked = matching.length > 0 && checked === matching.length;
            control.indeterminate = checked > 0 && checked < matching.length;
            control.closest('.tag-all-control')?.classList.toggle('is-active', control.checked || control.indeterminate);
        };
        const update = () => {
            const selected = new Set(boxes.filter((box) => box.checked).map((box) => box.value));
            const adding = [...selected].filter((key) => !original.has(key)).length;
            const removed = boxes.filter((box) => original.has(box.value) && !box.checked);
            rowControls.forEach(updateControl);
            columnControls.forEach(updateControl);
            if (summary) {
                summary.replaceChildren();
                if (adding === 0 && removed.length === 0) {
                    const unchanged = document.createElement('span');
                    unchanged.className = 'tag-summary-none';
                    unchanged.textContent = 'No changes';
                    summary.append(unchanged);
                } else {
                    if (adding > 0) {
                        const added = document.createElement('span');
                        added.className = 'tag-summary-chip tag-summary-add';
                        added.textContent = `+${adding} adding`;
                        summary.append(added);
                    }
                    if (removed.length > 0) {
                        const removedChip = document.createElement('span');
                        removedChip.className = 'tag-summary-chip tag-summary-remove';
                        removedChip.textContent = `-${removed.length} removing`;
                        summary.append(removedChip);
                    }
                }
            }
            if (save) save.disabled = adding === 0 && removed.length === 0;
            const affected = removed.reduce((total, box) => total + Number(box.dataset.resultCount || 0), 0);
            if (warning) {
                warning.hidden = affected === 0;
                warning.textContent = `${affected} current-term Draft, Submitted or Returned result${affected === 1 ? '' : 's'} stay on record after removal.`;
            }
        };
        form.addEventListener('change', (event) => {
            if (event.target.matches('[data-grid-pair]')) update();
            if (event.target.matches('[data-grid-row-all], [data-grid-column-all]')) {
                matchingBoxes(event.target).forEach((box) => { box.checked = event.target.checked; });
                update();
            }
        });
        form.addEventListener('click', (event) => {
            const clear = event.target.closest('[data-grid-clear]');
            if (!clear) return;
            boxes.forEach((box) => { box.checked = false; });
            update();
        });
        update();
    });
};

const bootExclusiveDetails = () => {
    document.querySelectorAll('[data-exclusive-details]').forEach((container) => {
        if (container.dataset.ready) return;
        container.dataset.ready = 'true';
        container.querySelectorAll('details').forEach((details) => {
            details.addEventListener('toggle', () => {
                if (!details.open) return;
                container.querySelectorAll('details[open]').forEach((other) => { if (other !== details) other.open = false; });
            });
        });
        container.addEventListener('click', (event) => {
            const close = event.target.closest('[data-details-close]');
            if (!close) return;
            event.preventDefault();
            const details = close.closest('details');
            details.open = false;
            details.querySelector('summary')?.focus();
        });
        container.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            const details = event.target.closest('details[open]');
            if (!details) return;
            details.open = false;
            details.querySelector('summary')?.focus();
        });
    });
};

const bootOakUi = () => {
    document.querySelectorAll('[data-ticker]').forEach(startTicker);
    bootAssignmentForms();
    bootResultSectionForms();
    bootHeadPickers();
    bootStaffRoleForms();
    bootRoleDashboardTabs();
    bootGuestForms();
    bootSheetOpeners();
    bootPriorityAAcademics();
    bootResultScoreGrids();
    bootTeacherAssignmentGrids();
    bootExclusiveDetails();
};
document.addEventListener('DOMContentLoaded', bootOakUi);
document.addEventListener('livewire:navigated', bootOakUi);
