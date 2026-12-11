(async function () {
    const el = id => document.getElementById(id);
    const shift = Number(sessionStorage.getItem('pos-shift'));
    const cashier = Number(sessionStorage.getItem('pos-user'));
    if (!shift || !cashier) {
        el('ticket').hidden = true;
        el('status').textContent = 'Masuk ke shift saat tersambung untuk menggunakan terminal ini.';
        return;
    }
    const engine = window.posOfflineEngine;
    await engine.ready;
    const catalog = await engine.getCachedMenus();
    for (const menu of catalog) el('menu').add(new Option(menu.name, menu.id));
    const lines = [];
    el('add').onclick = () => {
        const menu = catalog.find(row => row.id === Number(el('menu').value));
        if (!menu || !el('qty').reportValidity()) return;
        const quantity = Number(el('qty').value);
        if (!Number.isInteger(quantity) || quantity < 1) return;
        lines.push({menu_id:menu.id, price:Number(menu.selling_price), quantity, ice_level:el('ice').value, sugar_level:el('sugar').value});
        const li = document.createElement('li');
        li.textContent = quantity+' × '+menu.name;
        el('items').append(li);
        el('amount').textContent = 'Rp'+lines.reduce((n,row) => n+row.price*row.quantity,0).toLocaleString('id-ID');
    };
    el('ticket').onsubmit = async event => {
        event.preventDefault();
        if (!lines.length || el('save').disabled) return;
        el('save').disabled = true;
        try {
            const row = await engine.saveOfflineOrder({client_id:crypto.randomUUID(), timestamp:new Date().toISOString(),
                shift_id:shift,cashier_id:cashier,customer_name:el('buyer').value,order_channel:el('channel').value,
                payment_method:el('method').value,items:lines});
            lines.length = 0;
            el('items').replaceChildren();
            el('ticket').reset();
            el('amount').textContent = 'Rp0';
            el('status').textContent = 'Menunggu sinkronisasi · '+row.client_id;
        } catch {
            el('status').textContent = 'Penyimpanan gagal. Pertahankan halaman ini dan coba kembali.';
        } finally { el('save').disabled = false; }
    };
    window.addEventListener('online', () => { if (!lines.length) location.reload(); });
})();
