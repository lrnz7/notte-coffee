/**
 * NOTTE POS Offline-First & Local Sync Engine (IndexedDB)
 * Author: Antigravity / NOTTE ERP
 */

class PosOfflineEngine {
    constructor() {
        this.dbName = 'NottePosDB';
        this.dbVersion = 1;
        this.db = null;
        this.isSyncing = false;
        this.isOnline = navigator.onLine;

        this.ready = this.init();
    }

    async init() {
        await this.openDatabase();
        this.bindNetworkListeners();
        console.log('⚡ [POS Engine] IndexedDB Initialized. Online status:', this.isOnline);
    }

    openDatabase() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(this.dbName, this.dbVersion);

            request.onupgradeneeded = (event) => {
                const db = event.target.result;

                // Store 1: Menu catalog cache
                if (!db.objectStoreNames.contains('menus_cache')) {
                    db.createObjectStore('menus_cache', { keyPath: 'id' });
                }

                // Store 2: Offline orders pending synchronization
                if (!db.objectStoreNames.contains('offline_orders')) {
                    const orderStore = db.createObjectStore('offline_orders', { keyPath: 'client_id' });
                    orderStore.createIndex('status', 'status', { unique: false });
                    orderStore.createIndex('timestamp', 'timestamp', { unique: false });
                }
            };

            request.onsuccess = (event) => {
                this.db = event.target.result;
                resolve(this.db);
            };

            request.onerror = (event) => {
                console.error('❌ [POS Engine] IndexedDB Error:', event.target.error);
                reject(event.target.error);
            };
        });
    }

    bindNetworkListeners() {
        window.addEventListener('online', () => {
            this.isOnline = true;
            console.log('🌐 [POS Engine] Network Restored (ONLINE). Auto-triggering Sync...');
            window.dispatchEvent(new CustomEvent('pos-network-change', { detail: { online: true } }));
            if (document.querySelector('meta[name=csrf-token]')) this.syncOfflineOrders();
        });

        window.addEventListener('offline', () => {
            this.isOnline = false;
            console.warn('⚠️ [POS Engine] Network Lost (OFFLINE). Running on Local IndexedDB.');
            window.dispatchEvent(new CustomEvent('pos-network-change', { detail: { online: false } }));
        });
    }

    /**
     * Cache active menus into IndexedDB
     */
    async cacheMenus(menus) {
        await this.ready;
        if (!menus || !Array.isArray(menus)) return;

        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('menus_cache', 'readwrite');
            const store = tx.objectStore('menus_cache');

            // Clear old cache then insert fresh
            store.clear();
            menus.forEach(menu => store.put({id:menu.id,name:menu.name,selling_price:Number(menu.selling_price),category:menu.category}));

            tx.oncomplete = () => {
                console.log(`📦 [POS Engine] Cached ${menus.length} menus into IndexedDB.`);
                resolve();
            };
            tx.onerror = (e) => reject(e.target.error);
        });
    }

    /**
     * Get cached menus when offline
     */
    async getCachedMenus() {
        if (!this.db) await this.openDatabase();

        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('menus_cache', 'readonly');
            const store = tx.objectStore('menus_cache');
            const request = store.getAll();

            request.onsuccess = () => resolve(request.result || []);
            request.onerror = (e) => reject(e.target.error);
        });
    }

    /**
     * Store offline transaction payload
     */
    async saveOfflineOrder(payload) {
        if (!this.db) await this.openDatabase();

        const clientId = payload.client_id;
        const orderRecord = {...payload, status:'pending_sync'};
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('offline_orders', 'readwrite');
            const store = tx.objectStore('offline_orders');
            store.put(orderRecord);

            tx.oncomplete = () => {
                console.log('💾 [POS Engine] Saved offline order locally:', clientId);
                resolve(orderRecord);
            };
            tx.onerror = (e) => reject(e.target.error);
        });
    }

    /**
     * Fetch all pending offline orders
     */
    async getAllPendingOrders() {
        if (!this.db) await this.openDatabase();

        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('offline_orders', 'readonly');
            const store = tx.objectStore('offline_orders');
            const request = store.getAll();

            request.onsuccess = () => resolve(request.result || []);
            request.onerror = (e) => reject(e.target.error);
        });
    }

    /**
     * Delete synced orders by client_id list
     */
    async removeSyncedOrders(clientIds) {
        if (!this.db || !clientIds.length) return;

        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('offline_orders', 'readwrite');
            const store = tx.objectStore('offline_orders');

            clientIds.forEach(id => store.delete(id));

            tx.oncomplete = () => resolve();
            tx.onerror = (e) => reject(e.target.error);
        });
    }

    /**
     * Batch Sync Offline Orders to Server
     */
    async syncOfflineOrders(csrfToken, syncUrl = '/admin/pos/sync-offline') {
        if (this.isSyncing || !navigator.onLine) return { synced: 0 };
        this.isSyncing = true;

        try {
            const cashier = Number(sessionStorage.getItem('pos-user'));
            const pending = (await this.getAllPendingOrders()).filter(row => !row.cashier_id || row.cashier_id === cashier);
            const token = csrfToken || document.querySelector('meta[name="csrf-token"]')?.content;
            let synced = 0;
            let error = null;
            for (let start = 0; start < pending.length; start += 100) {
                const batch = pending.slice(start,start+100);
                const response = await fetch(syncUrl, {
                    method: 'POST',
                    headers: {'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token || ''},
                    body: JSON.stringify({orders:batch})
                });
                if (!response.ok) throw new Error('Sinkronisasi tertunda. Periksa koneksi dan sesi kasir.');
                const result = await response.json();
                if (!Array.isArray(result.synced) || !Array.isArray(result.failed)) throw new Error('Konfirmasi server belum lengkap.');
                const confirmed = result.synced.map(row => row.client_id);
                await this.removeSyncedOrders(confirmed);
                synced += confirmed.length;
                for (const failure of result.failed) {
                    const order = batch.find(row => row.client_id === failure.client_id);
                    if (order) await this.saveOfflineOrder({...order,conflict:failure.error});
                    error = failure.error;
                }
            }
            window.dispatchEvent(new CustomEvent('pos-sync-complete',{detail:{count:synced,error}}));
            return {synced,error};
        } catch (error) {
            console.error('❌ [POS Engine] Offline Sync failed:', error);
            return { synced: 0, error: error.message };
        } finally {
            this.isSyncing = false;
        }
    }
}

// Global Singleton Instance
window.posOfflineEngine = new PosOfflineEngine();
