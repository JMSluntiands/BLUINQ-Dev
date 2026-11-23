import { router } from '@inertiajs/react';
import { useEffect } from 'react';

const LOCK_MESSAGE = 'Please contact admin to activate.';
const SAFE_METHODS = new Set(['get', 'head']);

function isLogoutVisit(visit) {
    const url = String(visit?.url ?? '');
    return /logout/i.test(url);
}

function isInsideSidebar(target) {
    return Boolean(target?.closest?.('aside'));
}

function isLockUi(target) {
    return Boolean(target?.closest?.('[data-kill-switch-lock]'));
}

/**
 * Hard-blocks any data change while the kill switch locks the user:
 * - cancels Inertia write visits
 * - blocks form submits / button clicks outside the sidebar
 * - rejects axios write calls
 */
export default function KillSwitchLockGuard({ active = false }) {
    const locked = Boolean(active);

    useEffect(() => {
        if (!locked) {
            return undefined;
        }

        const removeBefore = router.on('before', (event) => {
            const visit = event.detail.visit;
            const method = String(visit.method ?? 'get').toLowerCase();
            if (SAFE_METHODS.has(method) || isLogoutVisit(visit)) {
                return;
            }
            event.preventDefault();
            window.alert(LOCK_MESSAGE);
        });

        const onSubmit = (event) => {
            if (isInsideSidebar(event.target) || isLockUi(event.target)) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            window.alert(LOCK_MESSAGE);
        };

        const onClick = (event) => {
            if (isInsideSidebar(event.target) || isLockUi(event.target)) {
                return;
            }

            const interactive = event.target.closest(
                'button, a[href], [role="button"], input[type="submit"], input[type="button"], input[type="checkbox"], input[type="radio"], select, textarea, input:not([type="hidden"])',
            );
            if (!interactive) {
                return;
            }

            // Allow plain GET navigation links only if they are in the sidebar
            // (already returned). Everything in the page content is blocked.
            event.preventDefault();
            event.stopPropagation();
            window.alert(LOCK_MESSAGE);
        };

        const onKeyDown = (event) => {
            if (event.key !== 'Enter' && event.key !== ' ') {
                return;
            }
            if (isInsideSidebar(event.target) || isLockUi(event.target)) {
                return;
            }
            const tag = event.target?.tagName?.toLowerCase();
            if (
                tag === 'input' ||
                tag === 'textarea' ||
                tag === 'select' ||
                tag === 'button' ||
                event.target?.isContentEditable
            ) {
                event.preventDefault();
                event.stopPropagation();
                window.alert(LOCK_MESSAGE);
            }
        };

        document.addEventListener('submit', onSubmit, true);
        document.addEventListener('click', onClick, true);
        document.addEventListener('keydown', onKeyDown, true);

        const axios = window.axios;
        let ejectRequest = null;
        if (axios?.interceptors?.request) {
            ejectRequest = axios.interceptors.request.use((config) => {
                const method = String(config.method ?? 'get').toLowerCase();
                if (SAFE_METHODS.has(method)) {
                    return config;
                }
                const url = String(config.url ?? '');
                if (url.includes('/logout')) {
                    return config;
                }
                return Promise.reject(new Error(LOCK_MESSAGE));
            });
        }

        return () => {
            removeBefore();
            document.removeEventListener('submit', onSubmit, true);
            document.removeEventListener('click', onClick, true);
            document.removeEventListener('keydown', onKeyDown, true);
            if (axios?.interceptors?.request && ejectRequest !== null) {
                axios.interceptors.request.eject(ejectRequest);
            }
        };
    }, [locked]);

    return null;
}
