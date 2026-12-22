// Livewire bundles Alpine; no other client framework is loaded.
// Keep the theme in sync with the system setting when the user chose "system".
const media = window.matchMedia('(prefers-color-scheme: dark)');
media.addEventListener('change', () => {
    if (document.documentElement.dataset.theme === 'system') {
        document.documentElement.classList.toggle('dark', media.matches);
    }
});

// Copy buttons: data-copy holds the text. Without scripts the address stays visible to copy by hand.
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        const label = button.textContent;
        button.textContent = 'Copied';
        setTimeout(() => { button.textContent = label; }, 1500);
    } catch {
        window.prompt('Copy the address', button.dataset.copy);
    }
});

// New link form: show the exact public address while the alias is typed.
document.querySelectorAll('[data-alias-input]').forEach((input) => {
    const preview = document.querySelector('[data-alias-preview]');
    if (!preview) return;
    const domain = document.querySelector('[data-domain-select]');
    const update = () => {
        const alias = input.value.trim().toLowerCase();
        const base = domain ? domain.selectedOptions[0].dataset.base : preview.dataset.base;
        preview.textContent = base + (alias || preview.dataset.random);
    };
    input.addEventListener('input', update);
    domain?.addEventListener('change', update);
    update();
});
