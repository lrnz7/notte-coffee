<script>
    function watchOrder(url, lastStatus, onChange) {
        const active = ['pending_payment', 'waiting_verification', 'processing'];
        let timer, request;

        function pause() {
            clearInterval(timer);
            request?.abort();
            request = null;
        }

        function stop() {
            pause();
            document.removeEventListener('visibilitychange', resume);
        }

        async function poll() {
            if (document.hidden || request) return;
            const current = request = new AbortController();
            const timeout = setTimeout(() => current.abort(), 9000);
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: current.signal,
                });
                if (current.signal.aborted) return;
                if ([401, 403, 404].includes(response.status)) return stop();
                if (!response.ok) return;
                const data = await response.json();
                if (current.signal.aborted || !data.status || data.status === lastStatus) return;
                lastStatus = data.status;
                if (!active.includes(lastStatus)) stop();
                onChange(data, stop);
            } catch {
                // Interval berikutnya mencoba lagi bila koneksi terputus.
            } finally {
                clearTimeout(timeout);
                // Respons tab lama tidak boleh melepas kunci permintaan yang baru.
                if (request === current) request = null;
            }
        }

        function resume() {
            pause();
            if (!document.hidden) {
                timer = setInterval(poll, 3000);
                poll();
            }
        }

        document.addEventListener('visibilitychange', resume);
        resume();
        return stop;
    }
</script>
