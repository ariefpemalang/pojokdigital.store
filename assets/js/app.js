/**
 * Keranjang belanja interaktif & helper storefront Pojok Digital Store.
 */
(function () {
    const CART_KEY = 'pojokdigital_cart_v1';

    function loadCart() {
        try {
            const raw = localStorage.getItem(CART_KEY);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function saveCart(cart) {
        localStorage.setItem(CART_KEY, JSON.stringify(cart));
        renderCartUI();
    }

    function formatRupiah(num) {
        return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    window.Cart = {
        getAll: loadCart,
        add: function (product, openDrawer = true) {
            const cart = loadCart();
            const existing = cart.find(item => Number(item.id) === Number(product.id));
            if (!existing) {
                cart.push({
                    id: Number(product.id),
                    title: product.title,
                    slug: product.slug,
                    price: Number(product.price),
                    original_price: product.original_price ? Number(product.original_price) : null,
                    thumbnail: product.thumbnail || '',
                    category: product.category || 'Produk Digital'
                });
                saveCart(cart);
                showToast('Ditambahkan ke keranjang!');
            } else {
                showToast('Produk sudah ada di keranjang.');
            }
            if (openDrawer) {
                openCartDrawer();
            }
        },
        buyNow: function (product) {
            const cart = loadCart();
            const existing = cart.find(item => Number(item.id) === Number(product.id));
            if (!existing) {
                cart.push({
                    id: Number(product.id),
                    title: product.title,
                    slug: product.slug,
                    price: Number(product.price),
                    original_price: product.original_price ? Number(product.original_price) : null,
                    thumbnail: product.thumbnail || '',
                    category: product.category || 'Produk Digital'
                });
                saveCart(cart);
            }
            window.location.href = '/checkout';
        },
        remove: function (id) {
            const cart = loadCart().filter(item => Number(item.id) !== Number(id));
            saveCart(cart);
        },
        clear: function () {
            localStorage.removeItem(CART_KEY);
            renderCartUI();
        }
    };

    window.openCartDrawer = function () {
        const drawer = document.getElementById('cart-drawer');
        if (drawer) {
            drawer.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
            renderCartUI();
        }
    };

    window.closeCartDrawer = function () {
        const drawer = document.getElementById('cart-drawer');
        if (drawer) {
            drawer.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }
    };

    window.showToast = function (msg) {
        let toast = document.getElementById('pd-toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'pd-toast';
            toast.className = 'fixed bottom-5 right-5 z-50 bg-slate-900 text-white text-sm font-medium px-4 py-3 rounded-xl shadow-xl transition-opacity duration-300';
            document.body.appendChild(toast);
        }
        toast.textContent = msg;
        toast.classList.remove('opacity-0', 'pointer-events-none');
        clearTimeout(window.__toastTimer);
        window.__toastTimer = setTimeout(() => {
            toast.classList.add('opacity-0', 'pointer-events-none');
        }, 2500);
    };

    function renderCartUI() {
        const cart = loadCart();
        const badges = document.querySelectorAll('[data-cart-count]');
        badges.forEach(b => {
            b.textContent = cart.length;
            b.classList.toggle('hidden', cart.length === 0);
        });

        const container = document.getElementById('cart-items-container');
        const totalEl = document.getElementById('cart-subtotal');
        const checkoutBtn = document.getElementById('cart-checkout-btn');

        if (!container) return;

        if (cart.length === 0) {
            container.innerHTML = `
                <div class="text-center py-12 px-4">
                    <div class="text-4xl mb-3">🛒</div>
                    <p class="text-slate-700 font-semibold">Keranjang masih kosong</p>
                    <p class="text-slate-500 text-sm mt-1">Pilih template, e-book, atau tool AI favorit Anda di katalog.</p>
                </div>
            `;
            if (totalEl) totalEl.textContent = formatRupiah(0);
            if (checkoutBtn) checkoutBtn.classList.add('opacity-50', 'pointer-events-none');
            return;
        }

        let subtotal = 0;
        container.innerHTML = cart.map(item => {
            subtotal += Number(item.price);
            const thumb = item.thumbnail
                ? `<img src="${escapeHtml(item.thumbnail)}" alt="" class="w-16 h-12 object-cover rounded-lg border border-slate-200 flex-shrink-0">`
                : `<div class="w-16 h-12 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-xs flex-shrink-0">DIGITAL</div>`;

            return `
                <div class="flex items-start gap-3 p-3 bg-slate-50 rounded-xl border border-slate-100">
                    ${thumb}
                    <div class="flex-1 min-w-0">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-indigo-600">${escapeHtml(item.category)}</span>
                        <h4 class="text-sm font-semibold text-slate-900 line-clamp-2 leading-snug">${escapeHtml(item.title)}</h4>
                        <div class="mt-1 flex items-center justify-between">
                            <span class="text-sm font-bold text-slate-900">${formatRupiah(item.price)}</span>
                            <button type="button" onclick="Cart.remove(${Number(item.id)})" class="text-xs text-rose-500 hover:text-rose-700 font-medium">Hapus</button>
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        if (totalEl) totalEl.textContent = formatRupiah(subtotal);
        if (checkoutBtn) checkoutBtn.classList.remove('opacity-50', 'pointer-events-none');
    }

    document.addEventListener('DOMContentLoaded', renderCartUI);
})();
