import intlTelInput from 'intl-tel-input';
import ur from 'intl-tel-input/locale/ur';

const input = document.querySelector('[data-registration-phone]');
if (input) {
    const form = input.closest('form');
    const country = form.querySelector('#phone_country');
    const error = document.getElementById('contact_phone-error');
    const initialCountry = country.value.toLowerCase();
    const instance = intlTelInput(input, {
        initialCountry: intlTelInput.getAllCountries().some((item) => item.iso2 === initialCountry) ? initialCountry : 'pk',
        separateDialCode: true,
        countrySearch: true,
        countryNameLocale: document.documentElement.lang === 'ur' ? 'ur' : 'en',
        uiTranslations: document.documentElement.lang === 'ur' ? ur : {},
        countryOrder: ['pk', 'gb', 'us', 'ae', 'sa', 'ca', 'au'],
        allowedNumberTypes: ['MOBILE', 'FIXED_LINE_OR_MOBILE'],
        placeholderNumberType: 'MOBILE',
        placeholderNumberPolicy: 'AGGRESSIVE',
        strictMode: true,
        formatAsYouType: true,
        loadUtils: () => import('intl-tel-input/utils'),
    });
    const syncCountry = () => { country.value = instance.getSelectedCountry()?.iso2.toUpperCase() ?? 'PK'; };
    const clearError = () => {
        input.setCustomValidity('');
        input.removeAttribute('aria-invalid');
        error.textContent = '';
    };
    const check = () => {
        const invalid = input.value.trim() !== '' && instance.isValidNumber() === false;
        input.setCustomValidity(invalid ? input.dataset.invalidMessage : '');
        if (invalid) {
            input.setAttribute('aria-invalid', 'true');
            error.textContent = input.dataset.invalidMessage;
        } else {
            input.removeAttribute('aria-invalid');
            error.textContent = '';
        }
        return !invalid;
    };
    input.addEventListener('countrychange', () => { syncCountry(); clearError(); });
    input.addEventListener('input', clearError);
    input.addEventListener('blur', check);
    instance.promise.then(() => {
        syncCountry();
        input.dataset.phoneReady = 'true';
    }).catch(() => {
        // Country selection remains available; server-side validation is authoritative.
        syncCountry();
    });
    form.addEventListener('submit', (event) => {
        syncCountry();
        if (!check()) {
            event.preventDefault();
            input.reportValidity();
            input.focus();
        }
    }, { capture: true });
    window.addEventListener('pagehide', () => instance.destroy(), { once: true });
}
