import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ArrowDownTrayIcon } from '@heroicons/react/24/outline';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function KillSwitchIndex({
    active = false,
    enabled_at = null,
    database = '',
}) {
    const { flash, errors } = usePage().props;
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

            <div className="w-full max-w-xl space-y-4">
                {flash?.status && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-950/40 dark:text-emerald-200">
                        {flash.status}
                    </div>
                )}

                {errors?.database_download && (
                    <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-500/40 dark:bg-rose-950/40 dark:text-rose-200">
                        {errors.database_download}
                    </div>
                )}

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
                        {active
                            ? 'ON — Add item blocked'
                            : 'OFF — Add item open'}
                    </p>
                    <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">
                        Blocks Masterlist encode and Add item on APM/DPM.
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
                        <a
                            href={route('settings.kill-switch.download-db')}
                            className="inline-flex items-center justify-center gap-2 rounded-xl bg-[#0073ea] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#0060c2]"
                            title={
                                database
                                    ? `Download ${database}.sql`
                                    : 'Download database'
                            }
                        >
                            <ArrowDownTrayIcon
                                className="h-4 w-4"
                                aria-hidden
                            />
                            Download DB
                        </a>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
