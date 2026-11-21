const initializeArticleFilters = (root = document) => {
    const form = root.querySelector('.article-filter-panel');
    const category = form?.querySelector('#article-category');
    const preference = form?.querySelector('#article-preference');

    if (!(form instanceof HTMLFormElement)
        || !(category instanceof HTMLSelectElement)
        || !(preference instanceof HTMLSelectElement)) return;

    const groups = [...preference.querySelectorAll('optgroup[data-preference-group]')];

    const syncPreferenceOptions = ({ clearPreference = false } = {}) => {
        if (clearPreference) preference.value = '';

        const selectedCategory = category.value;
        groups.forEach((group) => {
            const unavailable = selectedCategory !== ''
                && group.dataset.preferenceGroup !== selectedCategory;
            group.hidden = unavailable;
            group.disabled = unavailable;
        });

        const selectedOption = preference.selectedOptions[0];
        const selectedGroup = selectedOption?.closest('optgroup')?.dataset.preferenceGroup;
        if (preference.value !== '' && selectedGroup !== selectedCategory && selectedCategory !== '') {
            preference.value = '';
        }
    };

    category.addEventListener('change', () => syncPreferenceOptions({ clearPreference: true }));
    preference.addEventListener('change', () => syncPreferenceOptions());
    form.addEventListener('submit', () => syncPreferenceOptions());
    syncPreferenceOptions();
};

initializeArticleFilters();

export { initializeArticleFilters };
