/**
 * Asks for confirmation before a form is submitted, when the form has a
 * data-confirm attribute:
 *
 *   <form method="POST" action="…" data-confirm="Sign out of the Admin Panel?">
 *
 * Used for sign-out now and, in later stages, for every delete button.
 * This is only a convenience: the server still checks every request.
 */
export function initConfirmations() {
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-confirm]');
        if (form && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
}
