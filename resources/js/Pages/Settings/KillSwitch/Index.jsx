import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function KillSwitchIndex({ active = false, enabled_at = null }) {
    const { flash } = usePage().props;
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);

    const toggle = () => {
        if (!confirming && !active) {
            setConfirming(true);
            return;
        }

        setProcessing(true);
        router.post(
            route(
                active
                    ? 'settings.kill-switch.disable'
                    : 'settings.kill-switch.enable',
            ),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setProcessing(false);
                    setConfirming(false);
                },
            },
        );
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-[#323338] dark:text-white">
                    Kill switch
                </h2>
            }
        >
            <Head title="Kill switch" />

            <div className="w-full space-y-5">
                {flash?.status && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-950/40 dark:text-emerald-200">
                        {flash.status}
                    </div>
                )}

                <div className="grid gap-5 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)]">
                    <div
                        className={
                            'rounded-2xl border p-5 shadow-sm ' +
                            (active
                                ? 'border-rose-300 bg-rose-50 dark:border-rose-500/50 dark:bg-rose-950/30'
                                : 'border-[#e6e9ef] bg-white dark:border-[#2f3347] dark:bg-[#1a1b2e]')
                        }
                    >
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            Status
                        </p>
                        <p
                            className={
                                'mt-1 text-2xl font-bold ' +
                                (active
                                    ? 'text-rose-700 dark:text-rose-300'
                                    : 'text-emerald-700 dark:text-emerald-300')
                            }
                        >
                            {active ? 'ON — locked down' : 'OFF — open'}
                        </p>
                        <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">
                            Emergency lock for the whole BLUiNQ workspace.
                            Super Admin only.
                        </p>
                        {active && enabled_at && (
                            <p className="mt-2 text-xs text-rose-700/80 dark:text-rose-300/80">
                                Enabled at {enabled_at}
                            </p>
                        )}

                        <div className="mt-5 flex flex-wrap gap-2">
                            <button
                                type="button"
                                disabled={processing}
                                onClick={toggle}
                                className={
                                    'inline-flex items-center justify-center rounded-xl px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition disabled:opacity-60 ' +
                                    (active
                                        ? 'bg-emerald-600 hover:bg-emerald-500'
                                        : confirming
                                          ? 'bg-rose-700 hover:bg-rose-600'
                                          : 'bg-rose-600 hover:bg-rose-500')
                                }
                            >
                                {processing
                                    ? 'Working…'
                                    : active
                                      ? 'Turn OFF kill switch'
                                      : confirming
                                        ? 'Confirm: lock now'
                                        : 'Turn ON kill switch'}
                            </button>
                            {confirming && !active && (
                                <button
                                    type="button"
                                    disabled={processing}
                                    onClick={() => setConfirming(false)}
                                    className="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                                >
                                    Cancel
                                </button>
                            )}
                        </div>
                    </div>

                    <div className="rounded-2xl border border-[#e6e9ef] bg-white p-5 shadow-sm dark:border-[#2f3347] dark:bg-[#1a1b2e]">
                        <h3 className="text-base font-semibold text-slate-900 dark:text-white">
                            What is the kill switch?
                        </h3>
                        <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-400">
                            The kill switch is an emergency control that freezes
                            the system for everyone except Super Admin. Use it
                            when you need to stop all processing right away —
                            for example during an incident, wrong data risk, or
                            maintenance where nobody should save or update
                            records.
                        </p>
                        <p className="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-400">
                            It does not delete jobs, users, comments, or any
                            other data. It only blocks actions until you turn it
                            OFF again.
                        </p>
                    </div>
                </div>

                <div className="grid gap-5 md:grid-cols-2">
                    <div className="rounded-2xl border border-rose-200 bg-rose-50/70 p-5 shadow-sm dark:border-rose-500/40 dark:bg-rose-950/20">
                        <h3 className="text-base font-semibold text-rose-900 dark:text-rose-200">
                            When you turn it ON
                        </h3>
                        <p className="mt-2 text-sm text-rose-900/80 dark:text-rose-200/80">
                            This is what happens across the system:
                        </p>
                        <ul className="mt-3 list-disc space-y-2 ps-5 text-sm text-rose-950 dark:text-rose-100/90">
                            <li>
                                Every non–Super Admin user sees a lock modal in
                                the middle of the page:{' '}
                                <span className="font-semibold">
                                    “Please contact admin to activate”
                                </span>
                                .
                            </li>
                            <li>
                                They can still open pages from the sidebar, but
                                the main content is locked and cannot be used.
                            </li>
                            <li>
                                No data can be changed — save, edit, delete,
                                clock-in/out, status updates, comments,
                                approvals, leave requests, and other processing
                                are all blocked.
                            </li>
                            <li>
                                Even if someone tries to bypass the UI, the
                                server rejects write requests
                                (POST/PUT/PATCH/DELETE).
                            </li>
                            <li>
                                You (Super Admin) stay fully unlocked so you can
                                still work and turn the kill switch OFF anytime.
                            </li>
                        </ul>
                    </div>

                    <div className="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-5 shadow-sm dark:border-emerald-500/40 dark:bg-emerald-950/20">
                        <h3 className="text-base font-semibold text-emerald-900 dark:text-emerald-200">
                            When you turn it OFF
                        </h3>
                        <p className="mt-2 text-sm text-emerald-900/80 dark:text-emerald-200/80">
                            The system returns to normal operation:
                        </p>
                        <ul className="mt-3 list-disc space-y-2 ps-5 text-sm text-emerald-950 dark:text-emerald-100/90">
                            <li>
                                The lock modal disappears for everyone on the
                                next page load / navigation.
                            </li>
                            <li>
                                Users can process again based on their normal
                                roles and permissions.
                            </li>
                            <li>
                                Existing data is unchanged — the kill switch
                                only froze activity; it did not remove or alter
                                records.
                            </li>
                            <li>
                                Boards, forms, attendance, leave, and settings
                                work again as usual.
                            </li>
                        </ul>
                    </div>
                </div>

                <div className="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950 shadow-sm dark:border-amber-500/40 dark:bg-amber-950/30 dark:text-amber-100">
                    <p className="font-semibold">Important</p>
                    <ul className="mt-2 list-disc space-y-1.5 ps-5">
                        <li>
                            Only Super Admin can see and control this page.
                            Regular Administrators cannot turn it on or off.
                        </li>
                        <li>
                            Turn it ON only for real emergencies or planned
                            freezes — while it is ON, the rest of the team cannot
                            process work.
                        </li>
                        <li>
                            After you turn it OFF, tell the team they can
                            continue — their pages will unlock as they navigate.
                        </li>
                    </ul>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
