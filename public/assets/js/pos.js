import { api, toast, confirmAction } from './app.js';

// Per-tab cart state; server drafts remain the source of truth after saving.
const posConfig = JSON.parse(document.querySelector('#pos-config').dataset.config);
const orderForm = document.querySelector('#pos-form');
const formatMoney = (value) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(value));
let order = posConfig.order;
let createKey = posConfig.createKey;
let hasUnsavedChanges = false;
let isBusy = false;
let paymentMethod = 'CASH';
const menusById = new Map(posConfig.menus.map((menu) => [String(menu.id_menu), menu]));
const quantityInputs = new Map(
    [...orderForm.querySelectorAll('[data-qty]')].map((input) => [input.dataset.qty, input]),
);
const snapshotPrices = new Map(
    [...menusById].map(([id, menu]) => [
        id,
        String(
            order?.items.find((item) => String(item.id_menu) === id)?.harga_satuan ?? menu.harga,
        ),
    ]),
);
let storageKey = `tehsari:cart:${posConfig.userId}:${order?.id_pesanan ?? 'new'}`;
const cartError = document.querySelector('#pos-error');
restoreCart();

const getCartItems = () =>
    [...quantityInputs]
        .filter(([, input]) => Number(input.value) > 0)
        .map(([id, input]) => ({
            id_menu: Number(id),
            jumlah: Number(input.value),
            harga_satuan: snapshotPrices.get(id),
        }));
const getCartTotal = () =>
    getCartItems().reduce(
        (sum, item) => sum + Math.round(Number(item.harga_satuan) * 100) * item.jumlah,
        0,
    ) / 100;
// Tab recovery and persistence keep each cashier and draft isolated.
function restoreCart() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        if (saved && (!order || saved.version === order.version_no)) {
            for (const [id, savedQuantity] of Object.entries(saved.quantities ?? {})) {
                if (quantityInputs.has(id)) {
                    quantityInputs.get(id).value = savedQuantity;
                }
            }
            createKey = saved.createKey ?? createKey;
            for (const [id, storedPrice] of Object.entries(saved.prices ?? {})) {
                if (snapshotPrices.has(id)) {
                    snapshotPrices.set(id, storedPrice);
                }
            }
            hasUnsavedChanges = true;
        }
    } catch {
        // An unavailable or corrupt tab snapshot must not prevent using the POS.
    }
}

function persistCart() {
    try {
        sessionStorage.setItem(
            storageKey,
            JSON.stringify({
                quantities: Object.fromEntries(
                    [...quantityInputs].map(([id, input]) => [id, input.value]),
                ),
                prices: Object.fromEntries(snapshotPrices),
                createKey,
                version: order?.version_no,
            }),
        );
    } catch {
        toast('Penyimpanan tab tidak tersedia. Simpan draft sebelum menutup halaman.');
    }
}
// Cart rendering and quantity controls.
function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) {
        element.className = className;
    }
    if (text !== undefined) {
        element.textContent = text;
    }
    return element;
}
function changeQuantity(id, delta) {
    const input = quantityInputs.get(String(id));
    if (!input || (input.disabled && delta > 0)) {
        return;
    }
    input.value = Math.max(0, Math.min(9999, Number(input.value || 0) + delta));
    hasUnsavedChanges = true;
    cartError.hidden = true;
    renderCart();
    persistCart();
}
function createCartRow(item) {
    const id = String(item.id_menu);
    const menu = menusById.get(id);
    const row = createElement('div', 'cart-item');
    const top = createElement('div', 'cart-item-top');
    const title = createElement('div');
    title.append(
        createElement('strong', null, menu.nama_menu),
        createElement('small', null, formatMoney(item.harga_satuan) + ' / gelas'),
    );
    const remove = createElement('button', 'icon-button', '×');
    remove.type = 'button';
    remove.setAttribute('aria-label', 'Hapus ' + menu.nama_menu);
    remove.addEventListener('click', () => changeQuantity(id, -item.jumlah));
    top.append(title, remove);
    const bottom = createElement('div', 'cart-item-bottom');
    const quantityControl = createElement('div', 'quantity-control');
    for (const delta of [-1, 0, 1]) {
        if (delta === 0) {
            quantityControl.append(createElement('span', null, String(item.jumlah)));
            continue;
        }
        const button = createElement('button', null, delta < 0 ? '−' : '+');
        button.type = 'button';
        button.disabled = delta > 0 && quantityInputs.get(id).disabled;
        button.setAttribute('aria-label', (delta < 0 ? 'Kurangi ' : 'Tambah ') + menu.nama_menu);
        button.addEventListener('click', () => changeQuantity(id, delta));
        quantityControl.append(button);
    }
    bottom.append(
        quantityControl,
        createElement('b', null, formatMoney(Number(item.harga_satuan) * item.jumlah)),
    );
    row.append(top, bottom);
    return row;
}

function renderCart() {
    const cart = document.querySelector('#cart-items');
    cart.replaceChildren();
    const list = getCartItems();
    let count = 0;
    for (const item of list) {
        count += item.jumlah;
        cart.append(createCartRow(item));
    }
    if (!list.length) {
        const empty = createElement('div', 'empty');
        empty.classList.add('cart-empty');
        empty.append(
            createElement('span', 'status-illustration', 'TS'),
            createElement('h3', null, 'Satu gelas untuk memulai.'),
            createElement('p', null, 'Pilih minuman di katalog. Pesanan akan tampil di sini.'),
        );
        cart.append(empty);
    }
    document.querySelectorAll('[data-card-count]').forEach((badge) => {
        const input = quantityInputs.get(badge.dataset.cardCount);
        const selectedQuantity = Number(input?.value || 0);
        badge.textContent = selectedQuantity;
        badge.hidden = selectedQuantity === 0;
        badge.closest('[data-menu]').classList.toggle('is-selected', selectedQuantity > 0);
    });
    document.querySelector('#cart-count').textContent = count;
    document.querySelector('#mobile-cart-count').textContent = '(' + count + ')';
    for (const id of ['cart-subtotal', 'cart-total', 'mobile-cart-total']) {
        document.getElementById(id).textContent = formatMoney(getCartTotal());
    }
    document.querySelector('#continue-payment').disabled = !list.length || isBusy;
    document.querySelector('#save-draft').disabled = !list.length || isBusy;
}
orderForm.querySelectorAll('[data-add]').forEach((button) =>
    button.addEventListener('click', () => {
        changeQuantity(button.dataset.add, 1);
        document.querySelector('#pos-announcement').textContent =
            menusById.get(button.dataset.add).nama_menu + ' ditambahkan ke keranjang';
    }),
);
quantityInputs.forEach((input) =>
    input.addEventListener('input', () => {
        hasUnsavedChanges = true;
        renderCart();
        persistCart();
    }),
);
document.querySelector('#clear-cart').addEventListener('click', async () => {
    if (
        getCartItems().length &&
        (await confirmAction(
            'Kosongkan seluruh keranjang pada tab ini? Draft tersimpan tidak dibatalkan.',
        ))
    ) {
        quantityInputs.forEach((input) => (input.value = 0));
        hasUnsavedChanges = true;
        renderCart();
        persistCart();
    }
});
// Persist the draft before opening the payment review.
async function saveDraft() {
    if (!getCartItems().length) {
        throw new Error('Tambahkan minuman terlebih dahulu.');
    }
    const body = {
        create_key: createKey,
        version_no: order?.version_no ?? 1,
        items: getCartItems(),
    };
    const result = await api(order ? `/pesanan/${order.id_pesanan}/update` : '/pesanan', body);
    order = result;
    hasUnsavedChanges = false;
    document.querySelector('#draft-label').textContent = 'Draft #' + order.id_pesanan;
    orderForm.action = `/pesanan/${order.id_pesanan}/update`;
    orderForm.querySelector('[name="version_no"]').value = order.version_no;
    orderForm.querySelector('[name="_return"]').value = '/pos?edit=' + order.id_pesanan;
    history.replaceState(null, '', `/pos?edit=${order.id_pesanan}`);
    sessionStorage.removeItem(storageKey);
    storageKey = `tehsari:cart:${posConfig.userId}:${order.id_pesanan}`;
    return result;
}
let pendingButton = null;
function setBusy(value) {
    if (value) {
        pendingButton = document.activeElement?.closest('button');
        pendingButton?.classList.add('is-loading');
    } else {
        pendingButton?.classList.remove('is-loading');
        pendingButton = null;
    }
    isBusy = value;
    orderForm.setAttribute('aria-busy', String(value));
    document.querySelector('#confirm-payment').disabled = value;
    renderCart();
}
function showError(error, element = cartError) {
    element.textContent = error.message;
    element.hidden = false;
    if (element === cartError && error.status === 409) {
        document.querySelector('#refresh-catalogue').hidden = false;
    }
    if (error.status === 401) {
        const loginLink = createElement('a', 'text-link', ' Masuk kembali');
        loginLink.href = '/login';
        element.append(loginLink);
    }
    if (posConfig.canManage && /resep/i.test(error.message)) {
        const link = createElement('a', 'text-link', ' Lengkapi resep');
        link.href = '/resep';
        element.append(link);
    }
    if (error.status === 403 && /formulir/.test(error.message)) {
        const link = createElement('a', 'text-link', ' Muat ulang');
        link.href = location.href;
        element.append(link);
    }
    element.scrollIntoView({
        block: 'nearest',
        behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
    });
}
orderForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (isBusy) {
        return;
    }
    setBusy(true);
    try {
        await saveDraft();
        toast('Draft #' + order.id_pesanan + ' berhasil disimpan.');
    } catch (error) {
        showError(error);
    } finally {
        setBusy(false);
    }
});
document.querySelector('#continue-payment').addEventListener('click', async () => {
    if (isBusy) {
        return;
    }
    setBusy(true);
    try {
        if (hasUnsavedChanges || !order) {
            await saveDraft();
        }
        const list = document.querySelector('#payment-items');
        list.replaceChildren();
        for (const item of order.items) {
            const row = createElement('div');
            row.append(
                createElement('span', null, item.jumlah + ' × ' + item.nama_menu),
                createElement('strong', null, formatMoney(item.subtotal)),
            );
            list.append(row);
        }
        document.querySelector('#payment-total').textContent = formatMoney(order.total);
        document.querySelector('#payment-order-label').textContent =
            'Pesanan #' + order.id_pesanan + ' · ' + posConfig.menus.length + ' menu tersedia';
        document.querySelector('#cash-received').value = '';
        document.querySelector('#cash-change').textContent = formatMoney(0);
        document.querySelector('#qris-confirmed').checked = false;
        document.querySelector('#payment-error').hidden = true;
        closeCart();
        document.querySelector('#payment-dialog').showModal();
    } catch (error) {
        showError(error);
    } finally {
        setBusy(false);
    }
});
document.querySelectorAll('[data-method]').forEach((button) =>
    button.addEventListener('click', () => {
        paymentMethod = button.dataset.method;
        document.querySelectorAll('[data-method]').forEach((tab) => {
            tab.classList.toggle('selected', tab === button);
            tab.setAttribute('aria-selected', String(tab === button));
            tab.tabIndex = tab === button ? 0 : -1;
        });
        document.querySelector('#cash-fields').hidden = paymentMethod !== 'CASH';
        document.querySelector('#qris-fields').hidden = paymentMethod !== 'QRIS';
    }),
);
document
    .querySelector('#cash-received')
    .addEventListener(
        'input',
        (event) =>
            (document.querySelector('#cash-change').textContent = formatMoney(
                Math.max(0, Number(event.target.value) - Number(order.total)),
            )),
    );
document.querySelector('#confirm-payment').addEventListener('click', async () => {
    if (isBusy) {
        return;
    }
    setBusy(true);
    try {
        await api(`/pesanan/${order.id_pesanan}/checkout`, {
            version_no: order.version_no,
            method: paymentMethod,
            received: document.querySelector('#cash-received').value || '0',
            confirmed: document.querySelector('#qris-confirmed').checked ? '1' : '0',
        });
        hasUnsavedChanges = false;
        sessionStorage.removeItem(storageKey);
        sessionStorage.removeItem(`tehsari:cart:${posConfig.userId}:${order.id_pesanan}`);
        location.assign(`/pesanan/${order.id_pesanan}`);
    } catch (error) {
        showError(error, document.querySelector('#payment-error'));
    } finally {
        setBusy(false);
    }
});
// Catalogue search, availability and ordering.
const menuSearch = document.querySelector('#menu-search');
let availability = 'all';
function filterMenus() {
    let visible = 0;
    document.querySelectorAll('[data-menu]').forEach((card) => {
        const ready = card.dataset.ready === '1';
        card.hidden =
            !card.dataset.name.includes(menuSearch.value.toLocaleLowerCase('id')) ||
            (availability === 'ready' && !ready) ||
            (availability === 'attention' && ready);
        if (!card.hidden) {
            visible++;
        }
    });
    document.querySelector('#menu-empty').hidden = visible > 0;
    document.querySelector('#visible-menu-count').textContent = visible + ' menu';
}
menuSearch.addEventListener('input', filterMenus);
document.querySelectorAll('[data-availability]').forEach((button) =>
    button.addEventListener('click', () => {
        availability = button.dataset.availability;
        document.querySelectorAll('[data-availability]').forEach((tab) => {
            tab.classList.toggle('selected', tab === button);
            tab.setAttribute('aria-pressed', String(tab === button));
        });
        filterMenus();
    }),
);
document.querySelector('#reset-menu-search').addEventListener('click', () => {
    menuSearch.value = '';
    document.querySelector('[data-availability=all]').click();
    menuSearch.focus();
});
document.querySelector('#menu-sort').addEventListener('change', (event) => {
    const grid = document.querySelector('#menu-grid');
    [...grid.children]
        .sort((a, b) =>
            event.target.value === 'price'
                ? Number(a.dataset.price) - Number(b.dataset.price)
                : a.dataset.name.localeCompare(b.dataset.name, 'id'),
        )
        .forEach((card) => grid.append(card));
});
document.addEventListener('keydown', (event) => {
    if (
        (event.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) ||
        ((event.ctrlKey || event.metaKey) && event.key === 'k')
    ) {
        event.preventDefault();
        menuSearch.focus();
    }
});
window.addEventListener('beforeunload', (event) => {
    if (hasUnsavedChanges && getCartItems().length) {
        event.preventDefault();
        event.returnValue = '';
    }
});
renderCart();

// Mobile cart sheet: focus, Escape and scroll handling.
const cartPanel = document.querySelector('#cart');
const cartToggle = document.querySelector('#mobile-cart-toggle');
function closeCart() {
    cartPanel.classList.remove('cart-open');
    cartPanel.removeAttribute('role');
    cartPanel.removeAttribute('aria-modal');
    document.querySelector('#cart-backdrop').hidden = true;
    cartToggle.setAttribute('aria-expanded', 'false');
    document.body.style.overflow = '';
}
cartToggle.addEventListener('click', () => {
    cartPanel.classList.add('cart-open');
    cartPanel.setAttribute('role', 'dialog');
    cartPanel.setAttribute('aria-modal', 'true');
    cartPanel.setAttribute('aria-label', 'Keranjang pesanan');
    document.querySelector('#cart-backdrop').hidden = false;
    cartToggle.setAttribute('aria-expanded', 'true');
    document.body.style.overflow = 'hidden';
    document.querySelector('#close-mobile-cart').focus();
});
for (const element of ['close-mobile-cart', 'cart-backdrop']) {
    document.getElementById(element).addEventListener('click', () => {
        closeCart();
        cartToggle.focus();
    });
}
document.addEventListener('keydown', (event) => {
    if (!cartPanel.classList.contains('cart-open')) {
        return;
    }
    if (event.key === 'Escape') {
        closeCart();
        cartToggle.focus();
    }
    if (event.key === 'Tab') {
        const focusable = [
            ...cartPanel.querySelectorAll('button:not([disabled]),a,input:not([type=hidden])'),
        ].filter((element) => element.offsetParent !== null);
        const first = focusable[0];
        const last = focusable.at(-1);
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }
});
window.matchMedia('(max-width: 640px)').addEventListener('change', () => closeCart());

document.querySelector('#refresh-catalogue').addEventListener('click', async (event) => {
    const button = event.currentTarget;
    button.disabled = true;
    try {
        const response = await fetch('/pos/katalog', { headers: { Accept: 'application/json' } });
        const body = await response.json();
        if (!body.ok) {
            throw new Error(body.message);
        }
        for (const menu of body.data) {
            const id = String(menu.id_menu);
            menusById.set(id, menu);
            const oldItem = order?.items.find((item) => String(item.id_menu) === id);
            snapshotPrices.set(id, String(oldItem?.harga_satuan ?? menu.harga));
            const card = document.querySelector(`[data-menu="${id}"]`);
            if (card) {
                card.querySelector('.menu-bottom strong').textContent = formatMoney(
                    snapshotPrices.get(id),
                );
                const input = card.querySelector(`[name="price[${id}]"]`);
                if (input) {
                    input.value = snapshotPrices.get(id);
                }
            }
        }
        hasUnsavedChanges = true;
        persistCart();
        renderCart();
        cartError.textContent =
            'Katalog diperbarui. Periksa item dan total, lalu simpan lagi. Jika versi draft berubah, buka ulang draft dari daftar Pesanan.';
        button.hidden = true;
    } catch (error) {
        showError(error);
    } finally {
        button.disabled = false;
    }
});

document.querySelector('.payment-tabs').addEventListener('keydown', (event) => {
    if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
        event.preventDefault();
        const tabs = [...document.querySelectorAll('[data-method]')];
        let next;
        if (event.key === 'Home') {
            next = tabs[0];
        } else if (event.key === 'End') {
            next = tabs[1];
        } else {
            next = tabs.find((tab) => tab !== document.activeElement);
        }
        next.click();
        next.focus();
    }
});

for (const card of document.querySelectorAll('[data-menu]')) {
    card.addEventListener('click', (event) => {
        if (!event.target.closest('button,input,label')) {
            changeQuantity(card.dataset.menu, 1);
        }
    });
}
for (const button of document.querySelectorAll('[data-cash]')) {
    button.addEventListener('click', () => {
        const input = document.querySelector('#cash-received');
        input.value = button.dataset.cash === 'exact' ? order.total : button.dataset.cash;
        input.dispatchEvent(new Event('input'));
        input.focus();
    });
}
