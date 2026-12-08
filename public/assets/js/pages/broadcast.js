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
    const notify = (message, type, title) => {
        if (typeof window.nbToast === 'function') {
            window.nbToast(message, type, title);
        }
    };

    const getCsrfToken = (form) => {
        const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const inputToken = form.querySelector('input[name="_token"]')?.value || '';
        return inputToken || metaToken;
    };

    const refreshCsrfToken = async (form) => {
        const pageResponse = await fetch(window.location.href, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'text/html' }
        });
        if (!pageResponse.ok) {
            return '';
        }
        const html = await pageResponse.text();
        const match = html.match(/<meta\s+name=["']csrf-token["']\s+content=["']([^"']+)["']/i);
        const freshToken = match ? match[1] : '';
        if (freshToken) {
            const metaEl = document.querySelector('meta[name="csrf-token"]');
            if (metaEl) metaEl.setAttribute('content', freshToken);
            const inputEl = form.querySelector('input[name="_token"]');
            if (inputEl) inputEl.value = freshToken;
        }
        return freshToken;
    };

    const sendFormPost = (action, form) => {
        const token = getCsrfToken(form);
        return fetch(action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(token ? { 'X-CSRF-TOKEN': token } : {})
            },
            body: new FormData(form)
        });
    };

    const bindPodcastLeadForm = ({
        formSelector,
        feedbackSelector,
        successTitle,
        validate
    }) => {
        const form = document.querySelector(formSelector);
        const feedback = document.querySelector(feedbackSelector);

        if (!form) {
            return;
        }

        const submitButton = form.querySelector('button[type="submit"]');

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            const invalid = validate(form);
            if (invalid) {
                notify(invalid.message, 'warning', invalid.title);
                if (invalid.focusEl) {
                    invalid.focusEl.focus();
                }
                return;
            }

            const action = form.getAttribute('action');
            if (!action) {
                return;
            }

            if (submitButton) {
                submitButton.disabled = true;
            }
            if (feedback) {
                feedback.hidden = true;
                feedback.textContent = '';
            }

            try {
                let response = await sendFormPost(action, form);

                if (response.status === 419) {
                    const freshToken = await refreshCsrfToken(form);
                    if (freshToken) {
                        response = await sendFormPost(action, form);
                    }
                }

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    const firstFieldErrors = payload.errors ? Object.values(payload.errors)[0] : null;
                    const errorMessage = response.status === 419
                        ? 'Your session expired. Please refresh the page and submit again.'
                        : ((Array.isArray(firstFieldErrors) && firstFieldErrors[0])
                            || payload.message
                            || 'Unable to submit right now. Please check your details and try again.');

                    if (feedback) {
                        feedback.textContent = errorMessage;
                        feedback.hidden = false;
                    }
                    notify(errorMessage, 'error', 'Submission Failed');
                    return;
                }

                const successMessage = payload.message || 'Thank you! Your submission has been saved.';

                if (feedback) {
                    feedback.textContent = successMessage;
                    feedback.hidden = false;
                }
                notify(successMessage, 'success', successTitle);
                form.reset();
            } catch (error) {
                const networkMessage = 'Network error while saving your submission. Please try again.';
                if (feedback) {
                    feedback.textContent = networkMessage;
                    feedback.hidden = false;
                }
                notify(networkMessage, 'error', 'Connection Error');
            } finally {
                if (submitButton) {
                    submitButton.disabled = false;
                }
            }
        });
    };

    bindPodcastLeadForm({
        formSelector: '[data-nb-podcast-question-form]',
        feedbackSelector: '[data-nb-podcast-question-feedback]',
        successTitle: 'Question Submitted',
        validate: (form) => {
            const questionInput = form.querySelector('input[name="question"]');
            if (!questionInput || !questionInput.value.trim()) {
                return {
                    message: 'Please enter your question or topic of interest.',
                    title: 'Topic Needed',
                    focusEl: questionInput
                };
            }
            return null;
        }
    });

    bindPodcastLeadForm({
        formSelector: '[data-nb-guest-form]',
        feedbackSelector: '[data-nb-guest-feedback]',
        successTitle: 'Application Submitted',
        validate: (form) => {
            const requiredSelectors = [
                'input[name="guest_name"]',
                'input[name="expertise"]',
                'input[name="email"]',
                'input[name="phone"]',
                'textarea[name="topic"]'
            ];
            const fields = requiredSelectors.map((sel) => form.querySelector(sel));
            const firstMissing = fields.find((el) => !el || !el.value.trim());

            if (firstMissing) {
                return {
                    message: 'Please complete all required guest application fields.',
                    title: 'Missing Details',
                    focusEl: firstMissing
                };
            }
            return null;
        }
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
        emptyNoticeSelector,
        initialLimit = 0,
        expandLabel = 'View All Episodes',
        collapseLabel = 'View Less'
    }) => {
        const filterButtons = Array.from(document.querySelectorAll(filterSelector));
        const cards = Array.from(document.querySelectorAll(cardSelector));
        const viewAllButton = viewAllSelector ? document.querySelector(viewAllSelector) : null;
        const grid = gridSelector ? document.querySelector(gridSelector) : null;
        const emptyNotice = emptyNoticeSelector ? document.querySelector(emptyNoticeSelector) : null;

        if (!cards.length) {
            return;
        }

        let currentCategory = 'all';
        let isExpanded = initialLimit <= 0;

        const updateToggleButton = (matchingCount) => {
            if (!viewAllButton || initialLimit <= 0) {
                return;
            }
            const hasExtra = matchingCount > initialLimit;
            const actionsWrap = viewAllButton.closest('.nb-shorts-actions, .nb-library-actions');
            if (actionsWrap) {
                actionsWrap.hidden = !hasExtra;
            }
            viewAllButton.hidden = !hasExtra;
            viewAllButton.setAttribute('aria-expanded', String(isExpanded));
            const labelEl = viewAllButton.querySelector('[data-nb-library-view-all-label], [data-nb-shorts-view-all-label]') || viewAllButton.querySelector('span');
            const arrowEl = viewAllButton.querySelector('[data-nb-library-view-all-arrow], [data-nb-shorts-view-all-arrow]');
            if (labelEl) {
                labelEl.textContent = isExpanded ? collapseLabel : expandLabel;
            }
            if (arrowEl) {
                arrowEl.textContent = isExpanded ? '‹' : '›';
            }
        };

        const applyFilter = (category) => {
            if (initialLimit > 0 && category !== currentCategory) {
                isExpanded = false;
            }
            currentCategory = category;
            filterButtons.forEach((button) => {
                const active = button.dataset[filterAttr] === category;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-selected', String(active));
            });

            let matchingCount = 0;
            cards.forEach((card) => {
                const categories = (card.dataset[categoryAttr] || '').split(/\s+/).filter(Boolean);
                const matches = category === 'all' || categories.includes(category);
                if (!matches) {
                    card.hidden = true;
                    return;
                }
                matchingCount += 1;
                card.hidden = initialLimit > 0 && !isExpanded && matchingCount > initialLimit;
            });

            if (emptyNotice) {
                emptyNotice.hidden = matchingCount > 0;
            }

            updateToggleButton(matchingCount);
        };

        filterButtons.forEach((button) => {
            button.addEventListener('click', () => {
                applyFilter(button.dataset[filterAttr] || 'all');
            });
        });

        if (viewAllButton) {
            viewAllButton.addEventListener('click', () => {
                if (initialLimit > 0) {
                    isExpanded = !isExpanded;
                    applyFilter(currentCategory);
                    if (!isExpanded && grid) {
                        grid.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                    return;
                }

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
        emptyNoticeSelector: '[data-nb-shorts-empty]',
        initialLimit: 4,
        expandLabel: 'View All Shorts',
        collapseLabel: 'View Less'
    });

    initTopicFilter({
        filterSelector: '[data-nb-library-filter]',
        cardSelector: '[data-nb-library-card]',
        filterAttr: 'nbLibraryFilter',
        categoryAttr: 'nbEpisodeCategories',
        viewAllSelector: '[data-nb-library-view-all]',
        gridSelector: '[data-nb-library-grid]',
        initialLimit: 3
    });
})();
