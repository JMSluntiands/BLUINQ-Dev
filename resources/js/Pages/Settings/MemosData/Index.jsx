import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

function BluinqButton({ remotes }) {
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);
    const active = remotes.some((site) => site.active === true);
    const unlinked = remotes.filter((site) => site.linked !== true);

    const send = (nextActive) => {
        if (nextActive && !confirming) {
            setConfirming(true);
            return;
        }

        setProcessing(true);
        router.post(
            route('settings.memosdata.update'),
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
        <div className="relative mx-auto w-full max-w-sm">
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
                <span className="text-2xl font-bold tracking-tight">Bluinq.net</span>
                <span
                    className={
                        'mt-1 text-xs ' +
                        (active || confirming
                            ? 'text-white/80'
                            : 'text-slate-500 dark:text-slate-400')
                    }
                >
                    bluinq.net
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
                {unlinked.length > 0 && (
                    <span
                        className={
                            'mt-4 flex flex-col gap-1 text-xs leading-5 ' +
                            (active || confirming
                                ? 'text-white/80'
                                : 'text-rose-600 dark:text-rose-300')
                        }
                    >
                        {unlinked.map((site) => (
                            <span key={site.host} className="whitespace-nowrap">
                                {site.http_status
                                    ? `${site.host} · HTTP ${site.http_status}`
                                    : `${site.host} · Not linked`}
                            </span>
                        ))}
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

            <div className="relative flex min-h-screen w-full items-center justify-center">
                <Link
                    href={route('logout')}
                    method="post"
                    as="button"
                    className="absolute right-4 top-4 rounded-lg px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-white sm:right-8 sm:top-6 dark:text-slate-200 dark:hover:bg-slate-800"
                >
                    Log out
                </Link>
                <div className="w-full max-w-3xl space-y-6 px-4">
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

                    {errors?.database_download && (
                        <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-500/40 dark:bg-rose-950/40 dark:text-rose-200">
                            {errors.database_download}
                        </div>
                    )}

                    {remotes.length > 0 ? (
                        <BluinqButton remotes={remotes} />
                    ) : (
                        <p className="text-center text-sm text-slate-600 dark:text-slate-400">
                            No sites are listed in MEMOSDATA_REMOTE_URL.
                        </p>
                    )}

                    <div className="mx-auto flex w-full max-w-sm flex-col gap-2">
                        <a
                            href={route('settings.memosdata.download-db')}
                            className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-center text-sm font-semibold text-slate-800 hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800"
                        >
                            Download this site
                        </a>
                        {remotes.map((site) => (
                            <a
                                key={site.host}
                                href={route(
                                    'settings.memosdata.sites.download-db',
                                    site.host,
                                )}
                                className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-center text-sm font-semibold text-slate-800 hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800"
                            >
                                Download {site.host}
                            </a>
                        ))}
                    </div>
                </div>
            </div>
        </>
    );
}
