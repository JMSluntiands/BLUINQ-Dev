import Modal from '@/Components/Modal';

export const KILL_SWITCH_BLOCKED_EVENT = 'bluinq:kill-switch-blocked';

export function openKillSwitchBlockedModal() {
    if (typeof window === 'undefined') {
        return;
    }
    window.dispatchEvent(new CustomEvent(KILL_SWITCH_BLOCKED_EVENT));
}

export default function KillSwitchBlockedModal({ show = false, onClose }) {
    return (
        <Modal show={show} onClose={onClose} maxWidth="md" closeable>
            <div className="p-6 text-center sm:p-8">
                <p className="text-xl font-semibold text-slate-900 dark:text-white">
                    Please contact admin to activate
                </p>
                <p className="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-400">
                    Adding jobs is temporarily blocked (Masterlist + APM/DPM Add
                    item). Please contact admin to activate.
                </p>
                <button
                    type="button"
                    onClick={onClose}
                    className="mt-6 inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                >
                    OK
                </button>
            </div>
        </Modal>
    );
}
