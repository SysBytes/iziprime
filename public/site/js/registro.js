(() => {
  const form = document.getElementById('registro');
  const err = document.getElementById('rerr');
  if (!form || !err) return;

  const syncField = (input) => {
    if (!input.hasAttribute('required')) return true;
    const invalid = !input.checkValidity();
    input.closest('label')?.classList.toggle('bad', invalid);
    return !invalid;
  };

  form.addEventListener('input', (event) => {
    const target = event.target;
    if (target instanceof HTMLElement && target.closest('label.bad')) {
      syncField(target);
    }
  });

  form.addEventListener('change', (event) => {
    const target = event.target;
    if (target instanceof HTMLElement && target.closest('label.bad')) {
      syncField(target);
    }
  });

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    let ok = true;
    form.querySelectorAll('[required]').forEach((input) => {
      if (!syncField(input)) ok = false;
    });
    err.hidden = ok;
    if (!ok) {
      form.querySelector('.bad input, .bad select')?.focus();
      return;
    }
    window.location.href = form.dataset.thanksUrl || '/gracias';
  });
})();
