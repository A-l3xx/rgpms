/* RGPMS accessible show/hide password control. No password values are stored. */
document.addEventListener('click', function (event) {
  const button = event.target.closest('[data-password-toggle]');
  if (!button) return;
  const field = document.getElementById(button.getAttribute('data-password-toggle'));
  if (!field || (field.type !== 'password' && field.type !== 'text')) return;
  const show = field.type === 'password';
  field.type = show ? 'text' : 'password';
  button.textContent = show ? 'Hide' : 'Show';
  button.setAttribute('aria-pressed', show ? 'true' : 'false');
  button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
});
