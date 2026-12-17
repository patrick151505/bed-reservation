// Auto-lock: after N minutes with no mouse / keyboard / scroll / touch activity, show the lock
// overlay and tell the server (which then refuses other requests until unlocked).
// Activity in any tab of the app counts (shared through localStorage).

const LAST = 'ikf-last-activity';
const LOCKED = 'ikf-locked';
const UNLOCKED = 'ikf-unlocked';

export function initAutoLock(overlay) {
    const limit = Number(overlay.dataset.minutes) * 60_000;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const form = overlay.querySelector('[data-unlock-form]');
    const error = overlay.querySelector('[data-lock-error]');
    let locked = false;
    let lastPing = Date.now();
    let lastWrite = 0;

    const post = (url, body) => fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body,
        credentials: 'same-origin',
    });

    const lastActivity = () => Number(localStorage.getItem(LAST)) || Date.now();

    function activity() {
        if (locked) return;
        const now = Date.now();
        if (now - lastWrite > 2000) { // no need to write on every mouse move
            localStorage.setItem(LAST, String(now));
            lastWrite = now;
        }
        // Keep the server's timer in step while the user works on one page without loading another.
        if (now - lastPing > 60_000) {
            lastPing = now;
            post(overlay.dataset.activityUrl).then((res) => { if (res.status === 423) lock(false); }).catch(() => {});
        }
    }

    function show() {
        locked = true;
        overlay.classList.remove('hidden');
        overlay.classList.add('flex');
        document.body.style.overflow = 'hidden';
        clearForm();
        (overlay.querySelector('[data-pin-digit]') ?? overlay.querySelector('[data-lock-password]'))?.focus();
    }

    function lock(tellServer = true) {
        if (locked) return;
        show();
        if (tellServer) {
            post(overlay.dataset.lockUrl).catch(() => {});
            localStorage.setItem(LOCKED, String(Date.now()));
        }
    }

    function unlock() {
        locked = false;
        overlay.classList.add('hidden');
        overlay.classList.remove('flex');
        document.body.style.overflow = '';
        localStorage.setItem(LAST, String(Date.now()));
        lastPing = Date.now();
    }

    function clearForm() {
        overlay.querySelectorAll('[data-pin-digit], [data-pin-value], [data-lock-password]').forEach((el) => { el.value = ''; });
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            const res = await post(form.action, new FormData(form));
            const data = await res.json().catch(() => ({}));
            if (res.ok) {
                error.classList.add('hidden');
                localStorage.setItem(UNLOCKED, String(Date.now()));
                unlock();
            } else if (res.status === 419 || res.status === 401 || data.redirect) {
                // Session ended (or too many wrong tries): go to the login page.
                location.href = data.redirect ?? overlay.dataset.loginUrl;
            } else {
                error.textContent = data.message ?? 'Could not unlock. Please try again.';
                error.classList.remove('hidden');
                clearForm();
                (overlay.querySelector('[data-pin-digit]') ?? overlay.querySelector('[data-lock-password]'))?.focus();
            }
        } catch {
            error.textContent = 'No connection. Please try again.';
            error.classList.remove('hidden');
        } finally {
            button.disabled = false;
        }
    });

    ['mousemove', 'mousedown', 'keydown', 'wheel', 'scroll', 'touchstart'].forEach((type) =>
        window.addEventListener(type, activity, { passive: true, capture: true }));

    // Other tabs: lock or unlock together.
    window.addEventListener('storage', (e) => {
        if (e.key === LOCKED) lock(false);
        if (e.key === UNLOCKED && locked) unlock(); // the server lock is already lifted; keep this page as it is
    });

    localStorage.setItem(LAST, String(Date.now()));
    setInterval(() => {
        if (!locked && Date.now() - lastActivity() >= limit) lock();
    }, 5000);
}
