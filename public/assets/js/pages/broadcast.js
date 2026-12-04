(() => {
    const toggle = document.querySelector('[data-broadcast-toggle]');
    const extraVideos = document.getElementById('broadcast-extra-videos');

    if (!toggle || !extraVideos) {
        return;
    }

    toggle.addEventListener('click', () => {
        const expanded = toggle.getAttribute('aria-expanded') === 'true';

        extraVideos.hidden = expanded;
        toggle.setAttribute('aria-expanded', String(!expanded));
        toggle.textContent = expanded ? 'View More' : 'View Less';
    });
})();

(() => {
    const form = document.querySelector('[data-nb-podcast-question-form]');
    const feedback = document.querySelector('[data-nb-podcast-question-feedback]');

    if (!form) {
        return;
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        const questionInput = form.querySelector('input[name="question"]');
        const question = questionInput ? questionInput.value.trim() : '';

        if (!question) {
            if (typeof window.nbToast === 'function') {
                window.nbToast('Please enter your question or topic of interest.', 'warning', 'Topic Needed');
            }
            if (questionInput) {
                questionInput.focus();
            }
            return;
        }

        const successMessage = 'Thank you! Your question has been noted for our next podcast episode.';

        if (feedback) {
            feedback.textContent = successMessage;
            feedback.hidden = false;
        }

        if (typeof window.nbToast === 'function') {
            window.nbToast(successMessage, 'success', 'Question Submitted');
        }

        form.reset();
    });
})();

(() => {
    const initTopicFilter = ({
        filterSelector,
        cardSelector,
        filterAttr,
        categoryAttr,
        viewAllSelector,
        gridSelector,
        emptyNoticeSelector
    }) => {
        const filterButtons = Array.from(document.querySelectorAll(filterSelector));
        const cards = Array.from(document.querySelectorAll(cardSelector));
        const viewAllButton = viewAllSelector ? document.querySelector(viewAllSelector) : null;
        const grid = gridSelector ? document.querySelector(gridSelector) : null;
        const emptyNotice = emptyNoticeSelector ? document.querySelector(emptyNoticeSelector) : null;

        if (!cards.length) {
            return;
        }

        const applyFilter = (category) => {
            filterButtons.forEach((button) => {
                const active = button.dataset[filterAttr] === category;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-selected', String(active));
            });

            let visibleCount = 0;
            cards.forEach((card) => {
                const categories = (card.dataset[categoryAttr] || '').split(/\s+/).filter(Boolean);
                const matches = category === 'all' || categories.includes(category);
                card.hidden = !matches;
                if (matches) {
                    visibleCount += 1;
                }
            });

            if (emptyNotice) {
                emptyNotice.hidden = visibleCount > 0;
            }
        };

        filterButtons.forEach((button) => {
            button.addEventListener('click', () => {
                applyFilter(button.dataset[filterAttr] || 'all');
            });
        });

        if (viewAllButton) {
            viewAllButton.addEventListener('click', () => {
                applyFilter('all');
                if (grid) {
                    grid.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        }
    };

    initTopicFilter({
        filterSelector: '[data-nb-shorts-filter]',
        cardSelector: '[data-nb-short-card]',
        filterAttr: 'nbShortsFilter',
        categoryAttr: 'nbShortCategories',
        viewAllSelector: '[data-nb-shorts-view-all]',
        gridSelector: '[data-nb-shorts-grid]',
        emptyNoticeSelector: '[data-nb-shorts-empty]'
    });

    initTopicFilter({
        filterSelector: '[data-nb-library-filter]',
        cardSelector: '[data-nb-library-card]',
        filterAttr: 'nbLibraryFilter',
        categoryAttr: 'nbEpisodeCategories',
        viewAllSelector: '[data-nb-library-view-all]',
        gridSelector: '[data-nb-library-grid]'
    });
})();

(() => {
    const form = document.querySelector('[data-nb-guest-form]');
    const feedback = document.querySelector('[data-nb-guest-feedback]');

    if (!form) {
        return;
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        const nameInput = form.querySelector('input[name="guest_name"]');
        const expertiseInput = form.querySelector('input[name="expertise"]');
        const emailInput = form.querySelector('input[name="email"]');
        const phoneInput = form.querySelector('input[name="phone"]');
        const topicInput = form.querySelector('textarea[name="topic"]');

        const requiredInputs = [nameInput, expertiseInput, emailInput, phoneInput, topicInput];
        const firstMissing = requiredInputs.find((input) => !input || !input.value.trim());

        if (firstMissing) {
            if (typeof window.nbToast === 'function') {
                window.nbToast('Please complete all required guest application fields.', 'warning', 'Missing Details');
            }
            firstMissing.focus();
            return;
        }

        const successMessage = 'Thank you! Your guest application has been received. Our team will reach out soon.';

        if (feedback) {
            feedback.textContent = successMessage;
            feedback.hidden = false;
        }

        if (typeof window.nbToast === 'function') {
            window.nbToast(successMessage, 'success', 'Application Submitted');
        }

        form.reset();
    });
})();
