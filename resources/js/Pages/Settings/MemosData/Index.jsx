import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

function subdomainLabel(host) {
    const name = String(host ?? '').split('.')[0] || host;

    return name.charAt(0).toUpperCase() + name.slice(1);
}

function SiteButton({ site }) {
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);
    const active = site.active === true;
    const linked = site.linked === true;

    const send = (nextActive) => {
        if (nextActive && !confirming) {
            setConfirming(true);
            return;
        }

        setProcessing(true);
        router.post(
            route('settings.memosdata.sites.update', site.host),
            { active: nextActive },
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
        <div className="relative">
        <button
            type="button"
            disabled={processing}
            onClick={() => send(!active)}
            className={
                'flex min-h-44 w-full flex-col items-center justify-center rounded-3xl border px-6 py-8 text-center shadow-sm transition disabled:opacity-60 ' +
                (active
                    ? 'border-rose-400 bg-rose-600 text-white hover:bg-rose-500'
                    : confirming
                      ? 'border-rose-500 bg-rose-700 text-white hover:bg-rose-600'
                      : 'border-slate-200 bg-white text-slate-900 hover:border-rose-300 hover:bg-rose-50 dark:border-slate-700 dark:bg-slate-900 dark:text-white dark:hover:bg-rose-950/40')
            }
        >
            <span className="text-2xl font-bold tracking-tight">
                {subdomainLabel(site.host)}
            </span>
            <span
                className={
                    'mt-1 text-xs ' +
                    (active || confirming
                        ? 'text-white/80'
                        : 'text-slate-500 dark:text-slate-400')
                }
            >
                {site.host}
            </span>
            <span className="mt-4 text-sm font-semibold uppercase tracking-wide">
                {processing
                    ? 'Working…'
                    : confirming
                      ? 'Confirm lock'
                      : active
                        ? 'On — turn off'
                        : 'Turn on'}
            </span>
            {!linked && (
                <span
                    className={
                        'mt-2 text-xs ' +
                        (active || confirming
                            ? 'text-white/80'
                            : 'text-rose-600 dark:text-rose-300')
                    }
                >
                    {site.http_status
                        ? `Not linked · HTTP ${site.http_status}`
                        : 'Not linked'}
                </span>
            )}
        </button>
        {confirming && !active && (
            <button
                type="button"
                disabled={processing}
                onClick={() => setConfirming(false)}
                className="mt-2 w-full text-center text-xs font-semibold text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200"
            >
                Cancel
            </button>
        )}
        </div>
    );
}

export default function MemosDataIndex({ remotes = [] }) {
    const { flash, errors } = usePage().props;

    return (
        <>
            <Head title="Memosdata" />

            <div className="flex min-h-[calc(100dvh-5rem)] w-full items-center justify-center">
            <div className="w-full max-w-3xl space-y-6">
                {flash?.status && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-950/40 dark:text-emerald-200">
                        {flash.status}
                    </div>
                )}

                {errors?.remote_memosdata && (
                    <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-500/40 dark:bg-rose-950/40 dark:text-rose-200">
                        {errors.remote_memosdata}
                    </div>
                )}

                {remotes.length > 0 ? (
                    <div className="mx-auto grid w-full max-w-3xl grid-cols-1 justify-items-center gap-4 sm:grid-cols-3">
                        {remotes.map((site) => (
                            <SiteButton key={site.host} site={site} />
                        ))}
                    </div>
                ) : (
                    <p className="text-sm text-slate-600 dark:text-slate-400">
                        No sites are listed in MEMOSDATA_REMOTE_URL.
                    </p>
                )}
            </div>
            </div>
        </>
    );
}
