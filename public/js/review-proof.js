document.addEventListener('DOMContentLoaded', () => {
    // Live preflight overall result calculator on PreflightReviewPage
    const preflightForm = document.getElementById('preflight-form');
    if (preflightForm) {
        const resultSelect = preflightForm.querySelector('#preflight-overall-result');
        const checkSelects = Array.from(preflightForm.querySelectorAll('.preflight-check-status'));

        const syncOverallResult = () => {
            if (!resultSelect || checkSelects.length === 0) return;
            const statuses = checkSelects.map((select) => select.value);
            if (statuses.includes('fail')) {
                resultSelect.value = 'failed';
            } else if (statuses.includes('warning')) {
                resultSelect.value = 'warning';
            } else {
                resultSelect.value = 'passed';
            }
        };

        checkSelects.forEach((select) => {
            select.addEventListener('change', syncOverallResult);
        });
    }

    // Inline comment edit toggle on DesignFeedbackPanel
    document.querySelectorAll('.feedback-edit-toggle').forEach((button) => {
        button.addEventListener('click', () => {
            const commentId = button.dataset.commentId;
            const form = document.getElementById(`edit-comment-form-${commentId}`);
            if (!form) return;
            form.hidden = !form.hidden;
            if (!form.hidden) {
                const textarea = form.querySelector('textarea');
                if (textarea) textarea.focus();
            }
        });
    });

    // Version/state filter on DesignFeedbackPanel
    const filterButtons = Array.from(document.querySelectorAll('.feedback-filter-btn'));
    const threadCards = Array.from(document.querySelectorAll('.feedback-thread-card'));
    if (filterButtons.length > 0 && threadCards.length > 0) {
        filterButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const filter = btn.dataset.filter || 'all';
                filterButtons.forEach((item) => item.classList.toggle('active', item === btn));
                threadCards.forEach((card) => {
                    const state = card.dataset.state || '';
                    const isSelectedVersion = card.dataset.selectedVersion === '1';
                    let visible = true;
                    if (filter === 'open') visible = state === 'open';
                    if (filter === 'resolved') visible = state === 'resolved';
                    if (filter === 'selected') visible = isSelectedVersion;
                    card.hidden = !visible;
                });
            });
        });
    }

    // Proof decision confirmation guard on ProofApprovalPage
    document.querySelectorAll('form[data-confirm-message]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.dataset.confirmMessage;
            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
});
