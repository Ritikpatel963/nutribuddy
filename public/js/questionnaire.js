function getQZSteps() {
    return document.querySelectorAll('.qz-step-panel').length;
}

function qzSelectCard(el, gridId, qid, isMulti) {
    const grid = document.getElementById(gridId);
    if (!isMulti) grid.querySelectorAll('.qz-age-card,.qz-gender-card').forEach(c => c.classList.remove('selected'));
    el.classList.toggle('selected');
    const vals = [...grid.querySelectorAll('.qz-age-card.selected,.qz-gender-card.selected')].map(c => c.dataset.val);
    const hid = document.getElementById('hidAge_' + qid) || document.getElementById('hidGender_' + qid);
    if (hid) { hid.value = vals.join(','); hideErr(qid); }
}

function qzSelectWorryCard(el, listId, qid) {
    const list = document.getElementById(listId);
    if (!list) return;
    el.classList.toggle('selected');
    const vals = [...list.querySelectorAll('.qz-worry-card.selected')].map(c => c.dataset.val);
    const hid = document.getElementById('hidWorry_' + qid);
    if (hid) { hid.value = vals.join(','); hideErr(qid); }
}

// ---------------------------------------------------------------------------
// C7-FIX-C: Exclusive chip logic lives here — this is the authoritative
// definition of qzSelectChip.  Any inline-script wrapper in the blade would
// wrap undefined and be overwritten on load; placing the logic here avoids
// that entirely.
//
// Exclusive behaviour (Q26 "None of the above" / "Not sure"):
//   - clicking an exclusive chip  → deselect all non-exclusive chips
//   - clicking a non-exclusive chip → deselect all exclusive chips
//   - "No preference" region logic is preserved
// ---------------------------------------------------------------------------
const QZ_EXCLUSIVE_VALUES = ['none', 'none of the above', 'not sure', 'no preference'];

function qzIsExclusiveChip(chip) {
    if (!chip) return false;
    if (chip.dataset.qzExclusiveChip === 'true') return true;
    const val = (chip.dataset.val || '').trim().toLowerCase();
    return QZ_EXCLUSIVE_VALUES.includes(val);
}

function qzSelectChip(el, rowId, qid, isMulti) {
    const row = document.getElementById(rowId);
    if (!row) return;
    const wasSelected = el.classList.contains('selected');

    if (!isMulti) {
        row.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
        if (!wasSelected) el.classList.add('selected');
    } else if (qzIsExclusiveChip(el)) {
        // Exclusive option ("None", "No preference", "None of the above", "Not sure"):
        // cannot be combined with any other option.
        row.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
        if (!wasSelected) el.classList.add('selected');
    } else {
        // Regular multi-select option: clear any exclusive option(s) and allow multiple selections.
        row.querySelectorAll('.qz-choice-chip').forEach(c => {
            if (qzIsExclusiveChip(c)) c.classList.remove('selected');
        });
        el.classList.toggle('selected');
    }

    const vals = [...row.querySelectorAll('.qz-choice-chip.selected')].map(c => c.dataset.val);
    const hid = document.getElementById('hidChip_' + qid);
    if (hid) { hid.value = vals.join(','); hideErr(qid); }
}

function hideErr(qid) {
    const e = document.getElementById('qzErr_' + qid);
    if (e) e.classList.remove('show');
}

// ---------------------------------------------------------------------------
// Conditional Yes/No -> text input for Diagnosed condition or medicine (Q12)
// ---------------------------------------------------------------------------
const qzDiagState = {};

function qzDiagSync(qid) {
    const state = qzDiagState[qid];
    const hid = document.getElementById('hidDiag_' + qid);
    const input = document.getElementById('diagTextInput_' + qid);
    if (!state || !hid) return;

    if (state.choice === 'No') {
        hid.value = 'No';
        if (input) input.value = '';
        hideErr(qid);
        return;
    }

    if (state.choice !== 'Yes') {
        hid.value = '';
        return;
    }

    const details = input ? input.value.trim() : '';
    hid.value = details;
    if (details !== '') {
        hideErr(qid);
    }
}

function qzDiagSelectYesNo(qid, choice, chipEl) {
    const row = document.getElementById('diagYesNoRow_' + qid);
    const followup = document.getElementById('diagFollowup_' + qid);
    const input = document.getElementById('diagTextInput_' + qid);
    if (!qzDiagState[qid]) {
        qzDiagState[qid] = { choice: '' };
    }
    const state = qzDiagState[qid];

    if (row) {
        row.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
    }
    if (chipEl) {
        chipEl.classList.add('selected');
    }

    state.choice = choice;
    if (choice === 'Yes') {
        if (followup) followup.classList.add('show');
        if (input) input.focus();
    } else {
        if (followup) followup.classList.remove('show');
    }

    qzDiagSync(qid);
}

function qzDiagTextChanged(qid) {
    if (!qzDiagState[qid]) {
        qzDiagState[qid] = { choice: 'Yes' };
    }
    qzDiagState[qid].choice = 'Yes';
    qzDiagSync(qid);
}

// ---------------------------------------------------------------------------
// Food-frequency snapshot dropdown + Rarely/Daily selector (Q19)
// ---------------------------------------------------------------------------
const qzFoodFreqState = {};

function qzFoodFreqSync(qid) {
    const state = qzFoodFreqState[qid];
    const hid = document.getElementById('hidFoodFreq_' + qid);
    const tagsEl = document.getElementById('foodFreqTags_' + qid);
    if (!state || !hid) return;

    const entries = Object.entries(state.items || {});
    if (tagsEl) {
        tagsEl.innerHTML = '';
        entries.forEach(([food, freq]) => {
            const tag = document.createElement('span');
            tag.className = 'qz-diag-tag';
            const label = document.createElement('span');
            label.textContent = food + ': ' + freq;
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'qz-diag-tag-remove';
            rm.setAttribute('aria-label', 'Remove ' + food);
            rm.textContent = '×';
            rm.addEventListener('click', () => qzFoodFreqRemove(qid, food));
            tag.appendChild(label);
            tag.appendChild(rm);
            tagsEl.appendChild(tag);
        });
    }

    if (entries.length === 0) {
        hid.value = '';
    } else {
        hid.value = entries.map(([food, freq]) => food + ' - ' + freq).join(' | ');
        hideErr(qid);
    }
}

function qzFoodFreqRefreshBtns(qid) {
    const state = qzFoodFreqState[qid];
    const wrap = document.getElementById('foodFreqBtns_' + qid);
    if (!state || !wrap) return;

    if (!state.activeFood) {
        wrap.classList.remove('show');
        wrap.querySelectorAll('.qz-diag-freq-btn').forEach(btn => btn.classList.remove('selected'));
        return;
    }

    wrap.classList.add('show');
    const selectedFreq = state.items[state.activeFood] || '';
    wrap.querySelectorAll('.qz-diag-freq-btn').forEach(btn => {
        btn.classList.toggle('selected', btn.dataset.freq === selectedFreq);
    });
}

function qzFoodFreqChanged(qid, food) {
    if (!qzFoodFreqState[qid]) {
        qzFoodFreqState[qid] = { activeFood: '', items: {} };
    }
    qzFoodFreqState[qid].activeFood = food || '';
    qzFoodFreqRefreshBtns(qid);
}

function qzFoodFreqSelect(qid, freq) {
    if (!qzFoodFreqState[qid]) {
        qzFoodFreqState[qid] = { activeFood: '', items: {} };
    }
    const state = qzFoodFreqState[qid];
    if (!state.activeFood) return;

    state.items[state.activeFood] = freq;
    qzFoodFreqRefreshBtns(qid);
    qzFoodFreqSync(qid);
}

function qzFoodFreqRemove(qid, food) {
    const state = qzFoodFreqState[qid];
    if (!state) return;
    delete state.items[food];
    qzFoodFreqRefreshBtns(qid);
    qzFoodFreqSync(qid);
}

// ---------------------------------------------------------------------------
// Q32 Periods started? (girls): Not yet / Yes -> started age
// ---------------------------------------------------------------------------
const qzPeriodsState = {};

function qzPeriodsSync(qid) {
    const choice = qzPeriodsState[qid] || '';
    const hid = document.getElementById('hidPeriods_' + qid);
    const ageInput = document.getElementById('periodsAgeInput_' + qid);
    if (!hid) return;

    if (choice === 'Not yet') {
        hid.value = 'Not yet';
        if (ageInput) ageInput.value = '';
        hideErr(qid);
        return;
    }

    if (choice !== 'Yes') {
        hid.value = '';
        return;
    }

    const age = ageInput ? ageInput.value.trim() : '';
    if (age !== '') {
        hid.value = 'Yes (Age: ' + age + ')';
        hideErr(qid);
    } else {
        hid.value = '';
    }
}

function qzPeriodsSelect(qid, choice, chipEl) {
    const row = document.getElementById('periodsRow_' + qid);
    const wrap = document.getElementById('periodsAgeWrap_' + qid);
    const ageInput = document.getElementById('periodsAgeInput_' + qid);

    if (row) {
        row.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
    }
    if (chipEl) {
        chipEl.classList.add('selected');
    }

    qzPeriodsState[qid] = choice;
    if (choice === 'Yes') {
        if (wrap) wrap.classList.add('show');
        if (ageInput) ageInput.focus();
    } else {
        if (wrap) wrap.classList.remove('show');
    }

    qzPeriodsSync(qid);
}

function qzPeriodsAgeChanged(qid) {
    qzPeriodsState[qid] = 'Yes';
    qzPeriodsSync(qid);
}

// ---------------------------------------------------------------------------
// Q17 Favourite / must-have foods multi-select + Other input + exclusive chip
// ---------------------------------------------------------------------------
function qzFavSync(qid) {
    const row = document.getElementById('favRow_' + qid);
    const otherWrap = document.getElementById('favOtherWrap_' + qid);
    const otherInput = document.getElementById('favOtherInput_' + qid);
    const hid = document.getElementById('hidFav_' + qid);
    if (!row || !hid) return;

    const selectedChips = [...row.querySelectorAll('.qz-choice-chip.selected')];
    const hasOther = selectedChips.some(c => c.dataset.val === 'Other (Please specify)');

    if (otherWrap) {
        otherWrap.classList.toggle('show', hasOther);
    }
    if (!hasOther && otherInput) {
        otherInput.value = '';
    }

    const values = [];
    selectedChips.forEach(c => {
        const val = c.dataset.val || '';
        if (val === 'Other (Please specify)') {
            const custom = otherInput ? otherInput.value.trim() : '';
            if (custom !== '') {
                values.push(custom);
            } else if (selectedChips.length > 1) {
                values.push('Other');
            }
        } else if (val !== '') {
            values.push(val);
        }
    });

    hid.value = values.length ? JSON.stringify(values) : '';
    if (hid.value !== '') hideErr(qid);
}

function qzFavSelectChip(el, qid) {
    const row = document.getElementById('favRow_' + qid);
    if (!row) return;
    const wasSelected = el.classList.contains('selected');
    const isExclusive = el.dataset.qzExclusiveChip === 'true';

    if (isExclusive) {
        row.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
        if (!wasSelected) el.classList.add('selected');
    } else {
        row.querySelectorAll('.qz-choice-chip').forEach(c => {
            if (c.dataset.qzExclusiveChip === 'true') c.classList.remove('selected');
        });
        el.classList.toggle('selected');
    }

    qzFavSync(qid);

    if (!isExclusive && el.dataset.val === 'Other (Please specify)' && el.classList.contains('selected')) {
        const otherInput = document.getElementById('favOtherInput_' + qid);
        if (otherInput) otherInput.focus();
    }
}

// ---------------------------------------------------------------------------
// Q29 Nutritional supplements Yes/No -> multi-select + Other + optional dosage
// ---------------------------------------------------------------------------
function qzSuppSync(qid) {
    const yesNoRow = document.getElementById('suppYesNoRow_' + qid);
    const suppRow = document.getElementById('suppRow_' + qid);
    const otherWrap = document.getElementById('suppOtherWrap_' + qid);
    const otherInput = document.getElementById('suppOtherInput_' + qid);
    const detailsInput = document.getElementById('suppDetailsInput_' + qid);
    const hid = document.getElementById('hidSupp_' + qid);
    if (!yesNoRow || !hid) return;

    const selectedYesNo = yesNoRow.querySelector('.qz-choice-chip.selected');
    const choice = selectedYesNo ? selectedYesNo.dataset.val : '';

    if (choice === 'No') {
        hid.value = 'No';
        hideErr(qid);
        return;
    }

    if (choice !== 'Yes') {
        hid.value = '';
        return;
    }

    const selectedChips = suppRow ? [...suppRow.querySelectorAll('.qz-choice-chip.selected')] : [];
    const hasOther = selectedChips.some(c => c.dataset.val === 'Other (Please specify)');

    if (otherWrap) {
        otherWrap.style.display = hasOther ? 'block' : 'none';
    }
    if (!hasOther && otherInput) {
        otherInput.value = '';
    }

    const items = [];
    selectedChips.forEach(c => {
        const val = c.dataset.val || '';
        if (val === 'Other (Please specify)') {
            const custom = otherInput ? otherInput.value.trim() : '';
            if (custom !== '') {
                items.push('Other: ' + custom);
            } else if (selectedChips.length > 1) {
                items.push('Other');
            }
        } else if (val !== '') {
            items.push(val);
        }
    });

    if (!items.length) {
        hid.value = '';
        return;
    }

    let summary = 'Yes: ' + items.join(', ');
    const details = detailsInput ? detailsInput.value.trim() : '';
    if (details !== '') {
        summary += ' | Details: ' + details;
    }

    hid.value = summary;
    hideErr(qid);
}

function qzSuppSelectYesNo(qid, choice, chipEl) {
    const yesNoRow = document.getElementById('suppYesNoRow_' + qid);
    const followup = document.getElementById('suppFollowup_' + qid);
    const suppRow = document.getElementById('suppRow_' + qid);
    const otherWrap = document.getElementById('suppOtherWrap_' + qid);
    const otherInput = document.getElementById('suppOtherInput_' + qid);
    const detailsInput = document.getElementById('suppDetailsInput_' + qid);

    if (yesNoRow) {
        yesNoRow.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
    }
    if (chipEl) {
        chipEl.classList.add('selected');
    }

    if (choice === 'Yes') {
        if (followup) followup.classList.add('show');
    } else {
        if (followup) followup.classList.remove('show');
        if (suppRow) {
            suppRow.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
        }
        if (otherWrap) otherWrap.style.display = 'none';
        if (otherInput) otherInput.value = '';
        if (detailsInput) detailsInput.value = '';
    }

    qzSuppSync(qid);
}

function qzSuppToggleChip(el, qid) {
    el.classList.toggle('selected');
    qzSuppSync(qid);

    if (el.dataset.val === 'Other (Please specify)' && el.classList.contains('selected')) {
        const otherInput = document.getElementById('suppOtherInput_' + qid);
        if (otherInput) otherInput.focus();
    }
}

function qzGrowthSelectMain(qid, choice, chipEl) {
    const mainRow = document.getElementById('growthMainRow_' + qid);
    const peerWrap = document.getElementById('growthPeerWrap_' + qid);
    const peerRow = document.getElementById('growthPeerRow_' + qid);
    const hid = document.getElementById('hidGrowth_' + qid);

    if (mainRow) {
        mainRow.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
    }
    if (chipEl) {
        chipEl.classList.add('selected');
    }

    const isLostWeight = String(choice).toLowerCase().includes('lost weight');
    if (isLostWeight) {
        if (peerWrap) peerWrap.classList.add('show');
        const activePeer = peerRow ? peerRow.querySelector('.qz-choice-chip.selected') : null;
        if (hid) {
            hid.value = activePeer ? ('Lost weight (vs peers: ' + activePeer.dataset.val + ')') : '';
        }
        if (activePeer) hideErr(qid);
    } else {
        if (peerWrap) peerWrap.classList.remove('show');
        if (peerRow) {
            peerRow.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
        }
        if (hid) hid.value = choice;
        hideErr(qid);
    }
}

function qzGrowthSelectPeer(qid, peerChoice, chipEl) {
    const peerRow = document.getElementById('growthPeerRow_' + qid);
    const hid = document.getElementById('hidGrowth_' + qid);

    if (peerRow) {
        peerRow.querySelectorAll('.qz-choice-chip').forEach(c => c.classList.remove('selected'));
    }
    if (chipEl) {
        chipEl.classList.add('selected');
    }
    if (hid) {
        hid.value = 'Lost weight (vs peers: ' + peerChoice + ')';
    }
    hideErr(qid);
}

function qzUpdateStepper(to) {
    const QZ_STEPS = getQZSteps();
    for (let i = 1; i <= QZ_STEPS; i++) {
        const sp = document.getElementById('qzSp' + i);
        if (sp) {
            sp.classList.remove('active', 'done');
            sp.removeAttribute('aria-current');
            if (i < to) {
                sp.classList.add('done');
            } else if (i === to) {
                sp.classList.add('active');
                sp.setAttribute('aria-current', 'step');
            }
        }
        const ln = document.getElementById('qzLine' + i);
        if (ln) ln.style.width = i < to ? '100%' : '0%';
    }
}

function qzGetActiveStep() {
    const activePanel = document.querySelector('.qz-step-panel.active');
    if (activePanel && activePanel.id && activePanel.id.startsWith('qzPanel')) {
        const num = parseInt(activePanel.id.replace('qzPanel', ''), 10);
        if (!isNaN(num)) return num;
    }
    return 1;
}

function qzGoToStep(to, options = {}) {
    const QZ_STEPS = getQZSteps();
    const targetStep = parseInt(to, 10);
    if (isNaN(targetStep) || targetStep < 1 || targetStep > QZ_STEPS) return;

    const targetPanel = document.getElementById('qzPanel' + targetStep);
    if (!targetPanel) return;

    qzAutoApplyHeights();

    document.querySelectorAll('.qz-step-panel.active').forEach(p => p.classList.remove('active'));
    targetPanel.classList.add('active');
    qzUpdateStepper(targetStep);

    if (options.scroll !== false) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

// ---------------------------------------------------------------------------
// Height auto-apply
// ---------------------------------------------------------------------------
function qzAutoApplyHeights() {
    if (typeof qzHeightState === 'undefined') return;
    Object.keys(qzHeightState).forEach(function (qid) {
        var state = qzHeightState[qid];
        if (!state || !state.customActive) return;
        var hidEl = document.getElementById('h_hid_' + qid);
        if (hidEl && hidEl.value && hidEl.value.trim() !== '') return;
        if (typeof qzApplyCustomHeight === 'function') qzApplyCustomHeight(qid);
    });
}

// ---------------------------------------------------------------------------
// C7-FIX-A: Helper — return true if a form field should be ignored because
// it lives inside a hidden question block (.qz-question-block with
// style="display:none" or the qz-hidden-for-boy class with display none).
// ---------------------------------------------------------------------------
function qzFieldIsHidden(field) {
    const block = field.closest('.qz-question-block');
    if (!block) return false;
    // Check inline display:none (set by qzUpdatePeriodsVisibility)
    if (block.style.display === 'none') return true;
    // Check computed style as a fallback
    if (window.getComputedStyle(block).display === 'none') return true;
    return false;
}

// ---------------------------------------------------------------------------
// C7-FIX-A: Validate required fields in a panel, skipping hidden blocks.
// Returns true if valid, false if any visible required field is empty.
// Shows the .qz-error element for each failing field and scrolls to the first.
// ---------------------------------------------------------------------------
function qzValidatePanel(panel, options = {}) {
    if (!panel) return true;
    let valid = true;
    let firstInvalid = null;
    panel.querySelectorAll('.qz-form-field[required]').forEach(f => {
        // Skip fields inside a hidden question block
        if (qzFieldIsHidden(f)) return;
        if (!f.value.trim()) {
            valid = false;
            const e = document.getElementById('qzErr_' + f.dataset.qid);
            if (e) e.classList.add('show');
            const block = f.closest('.qz-question-block') || f;
            if (!firstInvalid) firstInvalid = e || block;
        }
    });
    if (!valid && firstInvalid && options.scroll !== false) {
        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    return valid;
}

function qzValidateAllPanels() {
    const QZ_STEPS = getQZSteps();
    let firstInvalidStep = null;

    for (let step = 1; step <= QZ_STEPS; step++) {
        const panel = document.getElementById('qzPanel' + step);
        if (!panel) continue;
        const ok = qzValidatePanel(panel, { scroll: false });
        if (!ok && firstInvalidStep === null) {
            firstInvalidStep = step;
        }
    }

    if (firstInvalidStep !== null) {
        qzGoToStep(firstInvalidStep, { scroll: false });
        const invalidPanel = document.getElementById('qzPanel' + firstInvalidStep);
        const firstErr = invalidPanel
            ? (invalidPanel.querySelector('.qz-error.show') || invalidPanel.querySelector('.qz-form-field[required]'))
            : null;
        if (firstErr) {
            firstErr.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        qzNotify('Please fill in all required details in Section ' + firstInvalidStep + ' before submitting.', 'warning', 'Form Incomplete');
        return false;
    }

    return true;
}

function qzGo(from, to) {
    qzGoToStep(to);
}

function qzCollect() {
    qzAutoApplyHeights();
    const form = document.getElementById('questionnaireForm');
    const data = {
        plan_slug: form.querySelector('input[name="plan_slug"]').value,
        cycle: form.querySelector('input[name="cycle"]').value,
        _token: form.querySelector('input[name="_token"]').value
    };
    const childId = form.querySelector('input[name="child_id"]');
    if (childId) data.child_id = childId.value;
    document.querySelectorAll('.qz-form-field').forEach(f => {
        if (!f.dataset.qid) return;
        // C7-FIX-A: skip fields in hidden blocks
        if (qzFieldIsHidden(f)) return;
        // C7-FIX-B: skip the __file_pending__ placeholder value; files handled separately
        if (f.id && f.id.startsWith('hidFile_') && f.dataset.pendingFile) return;
        const key = 'q_' + f.dataset.qid;
        if (f.dataset.qzJson && f.value) {
            try {
                data[key] = JSON.parse(f.value);
            } catch (err) {
                data[key] = f.value;
            }
        } else if (!f.dataset.qzScalar && f.type === 'hidden' && f.value.includes(',')) {
            data[key] = f.value.split(',').map(value => value.trim()).filter(Boolean);
        } else {
            data[key] = f.value;
        }
    });
    return data;
}

// ---------------------------------------------------------------------------
// C7-FIX-B: Check whether the user has chosen a file for any Q31-style input.
// Returns the first {qid, file} found, or null.
// ---------------------------------------------------------------------------
function qzFindChosenFile() {
    var result = null;
    document.querySelectorAll('.qz-form-field[id^="hidFile_"]').forEach(function (hid) {
        if (!hid.dataset.pendingFile) return;
        if (qzFieldIsHidden(hid)) return;  // skip hidden blocks
        const qid = hid.id.replace('hidFile_', '');
        const input = document.getElementById('fileInput_' + qid);
        if (input && input.files && input.files[0]) {
            result = { qid: qid, file: input.files[0] };
        }
    });
    return result;
}

// ---------------------------------------------------------------------------
// C7-FIX-B: Build a FormData payload for multipart submission (file present).
// No Content-Type header — browser sets it with the boundary.
// ---------------------------------------------------------------------------
function qzBuildFormData(data, fileInfo) {
    const fd = new FormData();
    for (const [key, val] of Object.entries(data)) {
        if (Array.isArray(val)) {
            val.forEach(v => fd.append(key + '[]', v));
        } else {
            fd.append(key, val ?? '');
        }
    }
    fd.append('q_' + fileInfo.qid, fileInfo.file);
    return fd;
}

// ---------------------------------------------------------------------------
// Toast Notification Helper (Top-Right Widget)
// ---------------------------------------------------------------------------
function qzNotify(msg, type = 'warning', title = '') {
    if (typeof window.nbToast === 'function') {
        window.nbToast(msg, type, title);
        return;
    }
    if (typeof window.toastr !== 'undefined' && typeof window.toastr[type] === 'function') {
        window.toastr[type](msg, title);
        return;
    }
    if (typeof window.showToast === 'function') {
        window.showToast(msg);
        return;
    }
    // Fallback: create floating toast at top-right
    let wrap = document.getElementById('nb-toast-wrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'nb-toast-wrap';
        wrap.style.cssText = 'position:fixed;top:22px;right:22px;z-index:99999;display:flex;flex-direction:column;gap:12px;pointer-events:none;';
        document.body.appendChild(wrap);
    }
    const t = document.createElement('div');
    t.style.cssText = 'pointer-events:all;padding:14px 18px;border-radius:12px;background:#fff;border-left:5px solid ' + (type === 'warning' ? '#f59e0b' : '#ef4444') + ';box-shadow:0 8px 30px rgba(0,0,0,0.15);font-family:sans-serif;font-size:14px;color:#1f2937;max-width:380px;';
    t.innerHTML = '<strong>' + (title || (type === 'warning' ? 'Notice' : 'Alert')) + '</strong><div style="margin-top:4px;">' + msg + '</div>';
    wrap.appendChild(t);
    setTimeout(() => { t.remove(); }, 4000);
}

// ---------------------------------------------------------------------------
// C7-FIX-B: Show server 422 validation errors to the user inline or as alert.
// ---------------------------------------------------------------------------
function qzShowServerErrors(errors) {
    const errorMessages = [];
    let firstErrEl = null;

    for (const [key, messages] of Object.entries(errors || {})) {
        const msg = Array.isArray(messages) ? messages[0] : messages;
        if (!msg) continue;
        // Try to show inline next to the field
        const match = key.match(/^q_(\d+)(?:\.\*)?$/);
        if (match) {
            const errEl = document.getElementById('qzErr_' + match[1]);
            if (errEl) {
                errEl.textContent = msg;
                errEl.classList.add('show');
                if (!firstErrEl) firstErrEl = errEl;
                continue;
            }
        }
        errorMessages.push(msg);
    }

    if (firstErrEl) {
        const errPanel = firstErrEl.closest('.qz-step-panel');
        if (errPanel && errPanel.id && errPanel.id.startsWith('qzPanel')) {
            const errStep = parseInt(errPanel.id.replace('qzPanel', ''), 10);
            if (!isNaN(errStep)) {
                qzGoToStep(errStep, { scroll: false });
            }
        }
        firstErrEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    if (errorMessages.length > 0) {
        qzNotify('Please fix the following:\n' + errorMessages.join('\n'), 'warning', 'Form Incomplete');
    } else if (firstErrEl) {
        qzNotify('Please check the highlighted required field(s).', 'warning', 'Form Incomplete');
    }
}

function qzPromptLoginBeforeForm(onSuccess = null) {
    if (window.isUserLoggedIn !== false) return false;

    if (typeof openLoginModal === 'function') {
        const titleEl = document.getElementById('loginModalTitle');
        const subEl = document.getElementById('loginModalSub');
        if (titleEl) titleEl.textContent = 'Account Required';
        if (subEl) subEl.textContent = 'Please log in or sign up before filling out the diet chart form.';

        openLoginModal(function (loginData) {
            window.isUserLoggedIn = true;
            if (typeof onSuccess === 'function') {
                onSuccess(loginData);
            } else {
                window.location.reload();
            }
        }, { googleRedirect: window.location.href });
    } else {
        const form = document.getElementById('questionnaireForm');
        const planSlug = form?.querySelector('input[name="plan_slug"]')?.value || '';
        const cycle = form?.querySelector('input[name="cycle"]')?.value || 'monthly';
        if (typeof qzNotify === 'function') {
            qzNotify('Please log in or create an account before filling out the diet chart form.', 'warning', 'Account Required');
        }
        window.location.href = window.loginUrlBase + '?plan=' + encodeURIComponent(planSlug) + '&cycle=' + encodeURIComponent(cycle);
    }

    return true;
}

async function qzSubmit(btn) {
    qzAutoApplyHeights();
    if (!qzValidateAllPanels()) return;

    const defaultLabel = btn.dataset.defaultLabel || (window.qzSkipPayment ? 'Submit' : 'Submit & Pay');
    const consentEl = document.getElementById('qzParentalConsent');
    const consentErrEl = document.getElementById('qzParentalConsentErr');
    if (consentEl) {
        if (!consentEl.checked) {
            if (consentErrEl) consentErrEl.classList.add('show');
            consentEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            qzNotify('Please confirm parental consent before submitting.', 'warning', 'Consent Required');
            return;
        }
        if (consentErrEl) consentErrEl.classList.remove('show');
    }

    const data = qzCollect();
    if (consentEl) {
        data.consent_form_rendered = 1;
        data.parental_consent = consentEl.checked ? 1 : 0;
        data.consent_version = consentEl.dataset.consentVersion || '1.0';
    }

    if (window.isUserLoggedIn === false) {
        // C7-FIX-B: File cannot survive localStorage. Save text answers only
        // and show a note that the file must be re-attached after login.
        const fileInfo = qzFindChosenFile();
        if (fileInfo) {
            qzNotify('Note: your file attachment (blood report) cannot be saved during login. Please attach it again after logging in.', 'info', 'Notice');
        }
        qzPromptLoginBeforeForm(function () {
            qzSubmit(btn);
        });
        return;
    }
    btn.disabled = true; btn.textContent = 'Saving...';
    try {
        // C7-FIX-B: Use multipart FormData when a file is chosen, JSON otherwise.
        const fileInfo = qzFindChosenFile();
        let res;
        if (fileInfo) {
            const fd = qzBuildFormData(data, fileInfo);
            res = await fetch('/api/nutrition/questionnaire/submit', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': data._token },
                // No Content-Type: let browser set multipart boundary
                body: fd
            });
        } else {
            res = await fetch('/api/nutrition/questionnaire/submit', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': data._token },
                body: JSON.stringify(data)
            });
        }
        const result = await res.json();
        if (!res.ok || !result.success) {
            if (result.errors) {
                qzShowServerErrors(result.errors);
            } else {
                qzNotify(result.message || 'Error submitting questionnaire', 'error', 'Submission Error');
            }
            btn.disabled = false; btn.textContent = defaultLabel;
            return;
        }
        // Success path
        if (window.qzSkipPayment) {
            const mealPlanBase = window.qzMealPlanBase || '/user/pages/nutrition/child';
            window.location.href = mealPlanBase + '/' + encodeURIComponent(result.child_id);
            return;
        }
        qzInitiatePayment(data.plan_slug, data.cycle, result.child_id, btn);
    } catch (e) {
        console.error(e); qzNotify('An unexpected error occurred.', 'error');
        btn.disabled = false; btn.textContent = defaultLabel;
    }
}

async function qzInitiatePayment(planSlug, cycle, childId, btn) {
    btn.textContent = 'Initializing Payment...';
    try {
        const consentEl = document.getElementById('qzParentalConsent');
        const payload = { plan_slug: planSlug, gateway: 'cashfree', cycle: cycle, child_id: childId };
        if (consentEl && consentEl.checked) {
            payload.consent_form_rendered = 1;
            payload.parental_consent = 1;
            payload.consent_version = consentEl.dataset.consentVersion || '1.0';
        }
        const cr = await fetch('/diet-chart/payment/create', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value },
            body: JSON.stringify(payload)
        });
        const cd = await cr.json();
        if (!cr.ok || !cd.success) {
            const isAlreadyActive = cd.message && (cd.message.toLowerCase().includes('already has an active') || cd.message.toLowerCase().includes('active subscription'));
            qzNotify(
                cd.message || 'Failed to initialize payment.',
                isAlreadyActive ? 'warning' : 'error',
                isAlreadyActive ? 'Plan Already Active' : 'Payment Error'
            );
            btn.textContent = 'Submit & Pay'; btn.disabled = false; return;
        }
        if (cd.gateway === 'free') { window.location.href = '/user/pages/nutrition/child/' + encodeURIComponent(childId); return; }

        if (cd.gateway === 'cashfree') {
            btn.textContent = 'Redirecting...';
            const loadCF = () => {
                try {
                    const cfMode = (window.nutribuddyConfig && window.nutribuddyConfig.cashfreeEnv === 'production') ? 'production' : (cd.mode || 'sandbox');
                    const cashfree = Cashfree({ mode: cfMode });
                    const sessionId = cd.subscription_session_id || cd.subs_session_id || cd.subsSessionId || cd.payment_session_id;

                    if (cd.subscription_session_id || cd.subs_session_id || cd.subsSessionId) {
                        cashfree.subscriptionsCheckout({
                            subsSessionId: sessionId,
                            subscriptionSessionId: sessionId,
                            redirectTarget: '_self'
                        }).then(function (result) {
                            if (result && result.error) {
                                console.error('Cashfree subscription error:', result.error);
                                qzNotify(result.error.message || 'Payment initiation failed.', 'error', 'Payment Error');
                                btn.textContent = 'Submit & Pay';
                                btn.disabled = false;
                            }
                        }).catch(function (err) {
                            console.error('Subscription checkout error:', err);
                            qzNotify('Checkout error: ' + (err.message || err), 'error', 'Checkout Error');
                            btn.textContent = 'Submit & Pay';
                            btn.disabled = false;
                        });
                    } else if (cd.payment_session_id) {
                        cashfree.checkout({ paymentSessionId: cd.payment_session_id, redirectTarget: '_self' });
                    } else {
                        throw new Error('No valid payment session ID received from server.');
                    }
                } catch (err) {
                    console.error('loadCF error:', err);
                    qzNotify('Unable to open payment gateway: ' + (err.message || err), 'error', 'Gateway Error');
                    btn.textContent = 'Submit & Pay';
                    btn.disabled = false;
                }
            };

            if (typeof Cashfree === 'undefined') {
                const s = document.createElement('script');
                s.src = 'https://sdk.cashfree.com/js/v3/cashfree.js';
                s.onload = loadCF;
                s.onerror = function () {
                    qzNotify('Failed to load Cashfree Payment SDK. Please check your internet connection.', 'error', 'Network Error');
                    btn.textContent = 'Submit & Pay';
                    btn.disabled = false;
                };
                document.body.appendChild(s);
            } else {
                loadCF();
            }
        }
    } catch (e) {
        console.error(e); qzNotify('An error occurred during payment init.', 'error');
        btn.textContent = 'Submit & Pay'; btn.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const qzMain = document.querySelector('.qz-main');
    if (qzMain) {
        const guardUnauthenticatedForm = (event) => {
            if (window.isUserLoggedIn !== false) return;
            event.preventDefault();
            event.stopPropagation();
            if (event.target && typeof event.target.blur === 'function') {
                event.target.blur();
            }
            qzPromptLoginBeforeForm();
        };
        qzMain.addEventListener('click', guardUnauthenticatedForm, true);
        qzMain.addEventListener('focusin', guardUnauthenticatedForm, true);
    }

    if (window.isUserLoggedIn === false) {
        qzPromptLoginBeforeForm();
    }

    document.querySelectorAll('.qz-form-field').forEach(field => {
        const clear = () => {
            if (field.dataset.qid && field.value.trim() !== '') {
                hideErr(field.dataset.qid);
            }
        };
        field.addEventListener('input', clear);
        field.addEventListener('change', clear);
    });

    if (window.isUserLoggedIn === true) {
        const pending = localStorage.getItem('pendingQzData');
        if (pending) {
            localStorage.removeItem('pendingQzData');
            const data = JSON.parse(pending);
            const btn = document.getElementById('qzSubmitBtn');
            if (btn) {
                // Jump to last step so user sees loading state
                const QZ_STEPS = getQZSteps();
                for (let i = 1; i <= QZ_STEPS; i++) {
                    const p = document.getElementById('qzPanel' + i);
                    if (p) p.classList.remove('active');
                }
                const lastPanel = document.getElementById('qzPanel' + QZ_STEPS);
                if (lastPanel) lastPanel.classList.add('active');
                qzUpdateStepper(QZ_STEPS);

                // Trigger submission with restored data
                qzSubmitPending(btn, data);
            }
        }
    }
});

async function qzSubmitPending(btn, data) {
    // C7-FIX-B: qzSubmitPending is the post-login localStorage restore path.
    // Files cannot be stored in localStorage so there is never a file here.
    // Always use JSON (no file to send).
    btn.disabled = true; btn.textContent = 'Saving...';
    try {
        const res = await fetch('/api/nutrition/questionnaire/submit', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': data._token },
            body: JSON.stringify(data)
        });
        const result = await res.json();
        if (!res.ok || !result.success) {
            if (result.errors) {
                qzShowServerErrors(result.errors);
            } else {
                qzNotify(result.message || 'Error submitting questionnaire', 'error', 'Submission Error');
            }
            btn.disabled = false; btn.textContent = 'Submit & Pay';
            return;
        }
        qzInitiatePayment(data.plan_slug, data.cycle, result.child_id, btn);
    } catch (e) {
        console.error(e); qzNotify('An unexpected error occurred.', 'error');
        btn.disabled = false; btn.textContent = 'Submit & Pay';
    }
}
