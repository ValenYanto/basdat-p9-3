let toastTimer;

export function toast(message) {
    const element = document.querySelector('#toast');
    element.textContent = message;
    element.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => (element.hidden = true), 4200);
}
export async function confirmAction(message) {
    const dialog = document.querySelector('#confirm-dialog');
    const previouslyFocusedElement = document.activeElement;
    document.querySelector('#confirm-message').textContent = message;
    dialog.returnValue = 'cancel';
    dialog.showModal();
    return new Promise((resolve) =>
        dialog.addEventListener(
            'close',
            () => {
                if (previouslyFocusedElement?.isConnected) {
                    previouslyFocusedElement.focus();
                }
                resolve(dialog.returnValue === 'confirm');
            },
            { once: true },
        ),
    );
}
export async function api(path, data) {
    let response;
    try {
        response = await fetch(path, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(data),
        });
    } catch {
        throw new Error(
            'Koneksi belum tersedia. Pesanan tetap di keranjang; coba kembali setelah koneksi pulih. Retry pembayaran aman.',
        );
    }
    let body;
    try {
        body = await response.json();
    } catch {
        throw new Error('Respons server belum dapat dibaca. Coba kembali dengan aman.');
    }
    if (!body.ok) {
        const error = new Error(body.message || 'Permintaan belum dapat diproses.');
        error.status = response.status;
        throw error;
    }
    return body.data;
}
// Responsive navigation and its keyboard focus boundary.
document.documentElement.classList.add('js-enabled');
const sidebar = document.querySelector('#sidebar');
const menuButton = document.querySelector('[data-sidebar]');
const navBackdrop = document.querySelector('[data-nav-close]');
const sidebarMediaQuery = window.matchMedia('(max-width:1050px)');
function syncSidebar() {
    if (!sidebar) {
        return;
    }
    const open = sidebarMediaQuery.matches && sidebar.classList.contains('open');
    sidebar.inert = sidebarMediaQuery.matches && !open;
    navBackdrop.hidden = !open;
    menuButton.setAttribute('aria-expanded', String(open));
    document.querySelector('.app-shell').inert = open;
    if (open) {
        sidebar.setAttribute('role', 'dialog');
        sidebar.setAttribute('aria-modal', 'true');
    } else {
        sidebar.removeAttribute('role');
        sidebar.removeAttribute('aria-modal');
    }
}
function closeNavigation() {
    sidebar?.classList.remove('open');
    syncSidebar();
}
menuButton?.addEventListener('click', () => {
    sidebar.classList.toggle('open');
    syncSidebar();
    if (sidebar.classList.contains('open')) {
        (sidebar.querySelector('.nav-link.active') || sidebar.querySelector('a')).focus();
    }
});
navBackdrop?.addEventListener('click', () => {
    closeNavigation();
    menuButton.focus();
});
sidebarMediaQuery.addEventListener('change', closeNavigation);
syncSidebar();
function togglePasswordVisibility(passwordToggle) {
    const input = document.getElementById(passwordToggle.dataset.password);
    input.type = input.type === 'password' ? 'text' : 'password';
    passwordToggle.textContent = input.type === 'password' ? 'Lihat' : 'Sembunyikan';
    passwordToggle.setAttribute(
        'aria-label',
        input.type === 'password' ? 'Tampilkan password' : 'Sembunyikan password',
    );
}

function openStockDialog(stock) {
    const form = document.querySelector('#stock-form');
    document.querySelector('#stock-title').textContent = 'Mutasi ' + stock.dataset.stockName;
    form.action = `/bahan/${stock.dataset.stockId}/stock`;
    document.querySelector('#stock-unit').textContent = 'Satuan: ' + stock.dataset.stockUnit;
    form.querySelector('[name=_return]').value = `/bahan?stock=${stock.dataset.stockId}`;
    document.querySelector('#stock-dialog').showModal();
}

document.addEventListener('click', (event) => {
    const passwordToggle = event.target.closest('[data-password]');
    if (passwordToggle) {
        togglePasswordVisibility(passwordToggle);
    }
    const close = event.target.closest('[data-close-dialog]');
    if (close) {
        close.closest('dialog').close();
    }
    const stock = event.target.closest('[data-stock-id]');
    if (stock) {
        openStockDialog(stock);
    }
    if (event.target.closest('[data-print]')) {
        window.print();
    }
    if (event.target.closest('[data-remove-recipe]')) {
        event.target.closest('.recipe-row').remove();
    }
});
// Native forms retain CSRF validation while preventing accidental repeated submits.
document.addEventListener('submit', async (event) => {
    if (event.defaultPrevented) {
        return;
    }
    const form = event.target;
    if (form.method === 'dialog') {
        return;
    }
    if (form.dataset.submitting === 'yes') {
        event.preventDefault();
        return;
    }
    if (form.dataset.confirm && form.dataset.confirmed !== 'yes') {
        event.preventDefault();
        if (await confirmAction(form.dataset.confirm)) {
            form.dataset.confirmed = 'yes';
            form.requestSubmit(event.submitter);
        }
        return;
    }
    if (form.matches('[data-loading], [data-confirm]')) {
        form.dataset.submitting = 'yes';
        form.classList.add('is-loading');
        form.setAttribute('aria-busy', 'true');
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach(
            (button) => (button.disabled = true),
        );
    }
});
document.querySelector('#add-recipe')?.addEventListener('click', () => {
    const source =
        document.querySelector('.recipe-row') ||
        document.querySelector('#recipe-template')?.content.firstElementChild;
    if (!source) {
        return;
    }
    const row = source.cloneNode(true);
    row.querySelectorAll('input').forEach((input) => (input.value = ''));
    row.querySelector('select').value = '';
    document.querySelector('#recipe-rows').append(row);
    row.querySelector('select').focus();
});
document.addEventListener('keydown', (event) => {
    if (!sidebar?.classList.contains('open')) {
        return;
    }
    if (event.key === 'Escape') {
        closeNavigation();
        menuButton.focus();
    }
    if (event.key === 'Tab') {
        const controls = [...sidebar.querySelectorAll('a,button')].filter(
            (element) => element.offsetParent !== null,
        );
        const first = controls[0];
        const last = controls.at(-1);
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }
});
// Progressively enhance existing server-rendered forms into drawers.
const editor = document.querySelector('#editor');
if (editor) {
    const dialog = document.createElement('dialog');
    dialog.className = 'editor-drawer';
    dialog.id = 'editor-dialog';
    const heading = editor.querySelector('h2');
    heading.id = 'editor-title';
    dialog.setAttribute('aria-labelledby', heading.id);
    const back = editor.querySelector('[data-editor-close]')?.href || location.pathname;
    dialog.append(editor);
    document.body.append(dialog);
    dialog.showModal();
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        location.assign(back);
    });
    (
        editor.querySelector('[aria-invalid="true"]') ||
        editor.querySelector('input:not([type=hidden]),select')
    )?.focus();
}
const stockRecoveryDialog = document.querySelector('#stock-dialog[data-open]');
if (stockRecoveryDialog) {
    stockRecoveryDialog.showModal();
}
const clock = document.querySelector('#wib-clock');
if (clock) {
    const update = () =>
        (clock.textContent =
            new Intl.DateTimeFormat('id-ID', {
                dateStyle: 'medium',
                timeStyle: 'short',
                timeZone: 'Asia/Jakarta',
            }).format(new Date()) + ' WIB');
    update();
    setInterval(update, 30000);
}
window.addEventListener('offline', () =>
    toast('Koneksi terputus. Periksa kembali sebelum menyimpan perubahan.'),
);
