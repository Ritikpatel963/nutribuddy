<div class="modal-backdrop" id="cancelModal">
    <div class="modal" style="max-width: 460px; width: 92%; text-align: left;">
        <h3 style="margin-bottom: 6px;">Cancel Order <span id="cancelOrderId" style="color: var(--pk);"></span></h3>
        <p style="font-size: 0.88rem; color: var(--muted); margin-bottom: 14px;">
            Please let us know why you are cancelling. Any reserved stock and redeemed NB coins on this order will be restored automatically.
        </p>

        <div style="margin-bottom: 12px;">
            <label for="cancelReasonSelect" style="display:block;font-size:0.82rem;font-weight:800;margin-bottom:6px;color:var(--dk);">
                Reason for Cancellation <span style="color:#e11d48;">*</span>
            </label>
            <select id="cancelReasonSelect" class="form-select" style="width:100%;padding:10px 12px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:0.9rem;" onchange="toggleCancelOtherNote()">
                <option value="">Select a reason...</option>
                @foreach(\App\Support\OrderFlow::CANCEL_REASONS as $cancelReason)
                    <option value="{{ $cancelReason }}">{{ $cancelReason }}</option>
                @endforeach
            </select>
        </div>

        <div style="margin-bottom: 12px;">
            <label for="cancelCommentsInput" style="display:block;font-size:0.82rem;font-weight:800;margin-bottom:6px;color:var(--dk);">
                Additional Details <span id="cancelCommentsRequiredMark" style="color:#e11d48;display:none;">*</span>
            </label>
            <textarea id="cancelCommentsInput" rows="3" maxlength="1000" placeholder="Share optional details (required if selecting Other)..." style="width:100%;padding:10px 12px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:0.88rem;resize:vertical;"></textarea>
        </div>

        <label style="display:flex;align-items:flex-start;gap:8px;font-size:0.82rem;font-weight:700;color:#334155;background:#fff7ed;border:1px solid #fed7aa;padding:10px 12px;border-radius:10px;margin-bottom:12px;cursor:pointer;">
            <input type="checkbox" id="cancelConfirmCheckbox" style="margin-top:2px;accent-color:#e11d48;">
            <span>I confirm I want to cancel this order permanently. This action cannot be undone.</span>
        </label>

        <div id="cancelModalError" style="display:none;color:#dc2626;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:8px 10px;font-size:0.82rem;font-weight:700;margin-bottom:12px;"></div>

        <div class="modal-btns">
            <button type="button" class="m-btn-cancel" onclick="closeModal()">Keep Order</button>
            <button type="button" class="m-btn-confirm" id="confirmCancelBtn" onclick="confirmCancel()">Yes, Cancel Order</button>
        </div>
    </div>
</div>
