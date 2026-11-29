'use strict';

const confirmation = document.querySelector('[name="password_confirmation"]');
if (confirmation) {
    const form = confirmation.form;
    const password = form.elements.namedItem('password');
    const feedback = document.getElementById('password-match');
    function validatePasswords() {
        const mismatch = confirmation.value !== '' && password.value !== confirmation.value;
        confirmation.setCustomValidity(mismatch ? feedback.dataset.mismatch : '');
        confirmation.setAttribute('aria-invalid', String(mismatch));
        feedback.textContent = mismatch ? feedback.dataset.mismatch : '';
        return !mismatch;
    }
    password.addEventListener('input', validatePasswords);
    confirmation.addEventListener('input', validatePasswords);
    password.addEventListener('change', validatePasswords);
    confirmation.addEventListener('change', validatePasswords);
    form.addEventListener('submit', (event) => {
        if (!validatePasswords()) {
            event.preventDefault();
            confirmation.reportValidity();
        }
    });
}
