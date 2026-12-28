import './navigation-loading';

function bindLoginForm(form) {
    const password = form.querySelector('#password');
    const toggle = form.querySelector('[data-login-password-toggle]');
    const submit = form.querySelector('[data-login-submit]');
    const spinner = form.querySelector('[data-login-spinner]');
    const label = form.querySelector('[data-login-submit-label]');
    const submitText = label.textContent;
    let submitting = false;

    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        const reveal = password.type === 'password';

        password.type = reveal ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(reveal));
    });

    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;

        if (submitting) {
            event.preventDefault();
            return;
        }

        submitting = true;
        form.setAttribute('aria-busy', 'true');
        submit.disabled = true;
        spinner.hidden = false;
        label.textContent = 'Memproses...';
    });

    function resetSubmission() {
        submitting = false;
        form.removeAttribute('aria-busy');
        submit.disabled = false;
        spinner.hidden = true;
        label.textContent = submitText;
    }

    window.addEventListener('pageshow', resetSubmission);
    window.navigation?.addEventListener('navigateerror', resetSubmission);
}

bindLoginForm(document.querySelector('[data-login-form]'));
