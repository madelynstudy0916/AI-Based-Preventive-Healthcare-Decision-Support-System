const ratingDescriptions = {
    1: 'Not helpful',
    2: 'Slightly helpful',
    3: 'Moderately helpful',
    4: 'Helpful',
    5: 'Very helpful',
};

export function initializeArticleReview(documentRef = document, options = {}) {
    const form = documentRef.querySelector('[data-review-form]');
    if (!form) return;

    const starRating = form.querySelector('.cp-star-rating');
    const ratingSelection = form.querySelector('[data-rating-selection]');
    const confirmationDialog = documentRef.getElementById('review-confirmation');
    const confirmSubmission = confirmationDialog?.querySelector('[data-confirm-submission]');
    const cancelSubmission = confirmationDialog?.querySelector('[data-cancel-submission]');
    const confirmationRating = confirmationDialog?.querySelector('[data-confirm-rating]');
    const submitButton = form.querySelector('[data-review-submit]');
    const loadingMessage = form.querySelector('[data-review-loading]');
    const resultMessage = form.querySelector('[data-review-result]');
    const feedbackText = form.querySelector('textarea');
    const feedbackCount = form.querySelector('[data-feedback-count]');
    const selectedInput = starRating.querySelector('input:checked');
    const fetchRequest = options.fetchImpl ?? fetch;
    const FormDataClass = options.FormDataClass ?? FormData;
    const AbortControllerClass = options.AbortControllerClass ?? AbortController;
    const setTimer = options.setTimeoutImpl ?? setTimeout;
    const clearTimer = options.clearTimeoutImpl ?? clearTimeout;
    const timeoutMs = options.timeoutMs ?? 20000;
    const windowRef = options.windowRef ?? window;
    let isSubmitting = false;

    const updateFeedbackCount = () => {
        feedbackCount.textContent = `${feedbackText.value.length.toLocaleString()} / 1,000`;
    };

    const updateSelectedRating = (input) => {
        if (!input) return;
        const description = ratingDescriptions[input.value];
        ratingSelection.textContent = `${input.value} out of 5 — ${description}`;
        starRating.dataset.selectedRating = input.value;
        confirmationRating.textContent = `Selected rating: ${input.value} out of 5 — ${description}`;
    };

    const showResult = (message, { uncertain = false } = {}) => {
        resultMessage.replaceChildren(documentRef.createTextNode(message));
        if (uncertain) {
            resultMessage.append(documentRef.createTextNode(' '));
            const refreshLink = documentRef.createElement('a');
            refreshLink.href = windowRef.location.href;
            refreshLink.textContent = 'Refresh this article to check your review.';
            resultMessage.append(refreshLink);
        }
        resultMessage.hidden = false;
    };

    const setLoading = (loading) => {
        loadingMessage.hidden = !loading;
        submitButton.disabled = loading || isSubmitting;
    };

    const showReadOnlyReview = (review, message) => {
        const summary = documentRef.createElement('div');
        summary.className = 'cp-my-review';
        summary.setAttribute('aria-label', 'Your existing feedback');

        const heading = documentRef.createElement('h3');
        heading.textContent = 'Your Article Review';
        summary.append(heading);

        const ratingRow = documentRef.createElement('div');
        ratingRow.className = 'cp-review-summary-rating';
        const stars = documentRef.createElement('span');
        stars.className = 'cp-review-summary-stars';
        stars.setAttribute('aria-label', `${review.rating} out of 5 stars`);
        stars.textContent = `${'★'.repeat(review.rating)}${'☆'.repeat(5 - review.rating)}`;
        const ratingText = documentRef.createElement('strong');
        ratingText.textContent = `${review.rating} out of 5 — ${ratingDescriptions[review.rating]}`;
        ratingRow.append(stars, ratingText);
        summary.append(ratingRow);

        const feedback = documentRef.createElement('div');
        feedback.className = 'cp-review-summary-feedback';
        const feedbackHeading = documentRef.createElement('strong');
        feedbackHeading.textContent = 'Your feedback';
        const feedbackValue = documentRef.createElement('p');
        feedbackValue.textContent = review.feedback_text || 'No written feedback was submitted.';
        feedback.append(feedbackHeading, feedbackValue);
        summary.append(feedback);

        const submitted = documentRef.createElement('p');
        submitted.className = 'cp-review-submitted';
        submitted.textContent = `Submitted on ${new Date(review.created_at).toLocaleString()}.`;
        summary.append(submitted);

        const locked = documentRef.createElement('p');
        locked.className = 'cp-feedback-success';
        locked.setAttribute('role', 'status');
        locked.textContent = 'Thank you for reviewing this article. Your review cannot be edited or submitted again.';
        summary.append(locked);

        form.replaceWith(summary);
        isSubmitting = false;
        setLoading(false);
        showResult(message);
    };

    const showUncertainResult = (message) => {
        isSubmitting = true;
        loadingMessage.hidden = true;
        submitButton.disabled = true;
        showResult(message, { uncertain: true });
    };

    const submitConfirmedReview = async () => {
        if (isSubmitting) return;
        isSubmitting = true;
        confirmationDialog.close();
        resultMessage.hidden = true;
        loadingMessage.hidden = false;
        submitButton.disabled = true;
        confirmSubmission.disabled = true;

        const controller = new AbortControllerClass();
        let timedOut = false;
        const timer = setTimer(() => {
            timedOut = true;
            controller.abort();
        }, timeoutMs);

        try {
            const response = await fetchRequest(form.action, {
                method: form.method || 'POST',
                body: new FormDataClass(form),
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: controller.signal,
            });

            let payload = {};
            try {
                payload = await response.json();
            } catch {
                payload = {};
            }

            if (response.status === 201 && payload.review) {
                showReadOnlyReview(payload.review, payload.message || 'Your review has been submitted.');
                return;
            }

            if (response.ok) {
                showUncertainResult('The server responded, but we could not verify the saved review. Check its status before retrying.');
                return;
            }

            if (response.status === 409 && payload.already_submitted) {
                showUncertainResult(`${payload.message} Refresh the article to view your saved review before doing anything else.`);
                return;
            }

            if (response.status === 422) {
                isSubmitting = false;
                confirmSubmission.disabled = false;
                setLoading(false);
                const messages = Object.values(payload.errors || {}).flat();
                showResult(messages.length ? messages.join(' ') : 'Please check the rating and feedback, then try again.');
                return;
            }

            if (response.status === 429) {
                isSubmitting = false;
                confirmSubmission.disabled = false;
                setLoading(false);
                showResult('Too many review attempts were made. Wait a minute, then try again.');
                return;
            }

            if (response.status >= 500) {
                showUncertainResult('The server returned an error, so we could not confirm whether your review was saved. Check its status before retrying.');
                return;
            }

            isSubmitting = false;
            confirmSubmission.disabled = false;
            setLoading(false);
            showResult(payload.message || 'Your review was not submitted. Refresh the page and try again.');
        } catch (error) {
            const message = timedOut
                ? 'The server took too long to respond. Your review may already have been saved, so check its status before retrying.'
                : 'The connection ended before we could confirm the result. Your review may already have been saved, so check its status before retrying.';
            showUncertainResult(message);
        } finally {
            clearTimer(timer);
        }
    };

    updateSelectedRating(selectedInput);
    updateFeedbackCount();
    submitButton.disabled = false;
    starRating.querySelectorAll('input[name="rating"]').forEach((input) => {
        input.addEventListener('change', () => updateSelectedRating(input));
    });
    starRating.addEventListener('pointerover', (event) => {
        const option = event.target.closest('[data-rating-option]');
        if (option) starRating.dataset.hoverRating = option.dataset.ratingOption;
    });
    starRating.addEventListener('pointerleave', () => { delete starRating.dataset.hoverRating; });
    feedbackText.addEventListener('input', updateFeedbackCount);

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (isSubmitting) return;
        resultMessage.hidden = true;
        updateSelectedRating(starRating.querySelector('input:checked'));
        confirmationDialog.showModal();
        confirmSubmission.focus();
    });

    cancelSubmission.addEventListener('click', () => {
        confirmationDialog.close();
        form.querySelector('[data-review-submit]').focus();
    });
    confirmSubmission.addEventListener('click', submitConfirmedReview);
}

if (typeof document !== 'undefined') {
    initializeArticleReview(document);
}
