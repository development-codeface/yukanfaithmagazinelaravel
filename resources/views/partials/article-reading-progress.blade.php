@auth
<script>
(() => {
    const content = document.querySelector('[data-reading-progress]');
    if (!content) return;
    const endpoint = @json(route('user.article.reading-progress', $article));
    const token = @json(csrf_token());
    let highest = 0, seconds = 0, lastTick = Date.now(), lastActivity = Date.now();
    const measure = () => {
        const rect = content.getBoundingClientRect();
        if (rect.height <= 0) return;
        const visible = Math.max(0, Math.min(rect.height, window.innerHeight - rect.top));
        highest = Math.max(highest, Math.round(visible / rect.height * 100));
    };
    const activity = () => { lastActivity = Date.now(); measure(); };
    ['scroll', 'pointerdown', 'keydown', 'touchstart'].forEach(event => window.addEventListener(event, activity, { passive: true }));
    window.addEventListener('resize', measure);
    const flush = () => {
        if (seconds < 1) return;
        const readingSeconds = Math.min(20, Math.floor(seconds));
        seconds -= readingSeconds;
        fetch(endpoint, {
            method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
            body: JSON.stringify({ progress_percent: highest, reading_seconds: readingSeconds })
        }).catch(() => {});
    };
    measure();
    setInterval(() => {
        const now = Date.now();
        if (document.visibilityState === 'visible' && document.hasFocus() && now - lastActivity < 60000) {
            seconds += Math.min((now - lastTick) / 1000, 2);
            measure();
        }
        lastTick = now;
    }, 1000);
    setInterval(flush, 15000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') flush(); else { lastTick = Date.now(); lastActivity = Date.now(); } });
    window.addEventListener('pagehide', flush);
})();
</script>
@endauth
