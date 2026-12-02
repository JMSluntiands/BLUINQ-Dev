import DateRangePicker from '@/Components/DateRangePicker';
import Modal from '@/Components/Modal';
import UserAvatar from '@/Components/UserAvatar';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { philippineNow } from '@/utils/philippineTime';
import { Head, router } from '@inertiajs/react';
import { FunnelIcon, TrophyIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { useEffect, useMemo, useState } from 'react';

function formatPoints(value) {
    return Number(value || 0).toLocaleString();
}

function currentMonthRange() {
    const now = philippineNow();
    const year = now.getFullYear();
    const month = now.getMonth();
    const start = `${year}-${String(month + 1).padStart(2, '0')}-01`;
    const endDay = new Date(year, month + 1, 0).getDate();
    const end = `${year}-${String(month + 1).padStart(2, '0')}-${String(endDay).padStart(2, '0')}`;

    return { start, end };
}

function podiumTone(rank) {
    if (rank === 1) {
        return {
            shell: 'border-amber-200/80 bg-gradient-to-b from-amber-50 to-white dark:border-amber-500/30 dark:from-amber-500/10 dark:to-[#151622]',
            badge: 'bg-amber-400 text-amber-950',
            bar: 'bg-amber-400',
            order: 'lg:order-2 lg:-mt-4',
        };
    }
    if (rank === 2) {
        return {
            shell: 'border-slate-200 bg-gradient-to-b from-slate-50 to-white dark:border-slate-600 dark:from-slate-500/10 dark:to-[#151622]',
            badge: 'bg-slate-300 text-slate-800',
            bar: 'bg-slate-400',
            order: 'lg:order-1',
        };
    }
    return {
        shell: 'border-orange-200/80 bg-gradient-to-b from-orange-50 to-white dark:border-orange-500/30 dark:from-orange-500/10 dark:to-[#151622]',
        badge: 'bg-orange-300 text-orange-950',
        bar: 'bg-orange-400',
        order: 'lg:order-3',
    };
}

const DETAIL_PAGE_SIZE = 10;

function PointsDetailModal({ row, onClose }) {
    const items = row?.items ?? [];
    const [page, setPage] = useState(1);
    const pageCount = Math.max(1, Math.ceil(items.length / DETAIL_PAGE_SIZE));
    const currentPage = Math.min(page, pageCount);
    const start = (currentPage - 1) * DETAIL_PAGE_SIZE;
    const visible = items.slice(start, start + DETAIL_PAGE_SIZE);
    const from = items.length === 0 ? 0 : start + 1;
    const to = start + visible.length;

    useEffect(() => {
        setPage(1);
    }, [row]);

    return (
        <Modal show={row !== null} maxWidth="2xl" onClose={onClose}>
            {row && (
                <div className="p-6">
                    <div className="flex items-start justify-between gap-4">
                        <div className="flex min-w-0 items-center gap-3">
                            <UserAvatar
                                user={row}
                                className="h-11 w-11 text-xs"
                            />
                            <div className="min-w-0">
                                <p className="truncate text-lg font-semibold text-[#323338] dark:text-white">
                                    {row.name}
                                </p>
                                <p className="text-sm text-[#676879] dark:text-slate-400">
                                    Rank {row.rank} · {formatPoints(row.points)}{' '}
                                    pts ·{' '}
                                    {row.revisions === 1
                                        ? '1 revision'
                                        : `${row.revisions} revisions`}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={onClose}
                            className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            aria-label="Close"
                        >
                            <XMarkIcon className="h-5 w-5" />
                        </button>
                    </div>

                    <div className="mt-5 max-h-[min(22rem,calc(100vh-18rem))] overflow-auto rounded-xl border border-[#e6e9ef] dark:border-[#2f3347]">
                        <table className="min-w-full text-left text-sm">
                            <thead className="sticky top-0 bg-[#f7f9fc] text-xs uppercase tracking-wide text-[#676879] dark:bg-[#151622] dark:text-slate-400">
                                <tr>
                                    <th className="px-3 py-2 font-medium">
                                        Date Out
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Job
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Type
                                    </th>
                                    <th className="px-3 py-2 text-right font-medium">
                                        Points
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-[#eef1f6] dark:divide-[#2f3347]">
                                {visible.map((item, index) => (
                                    <tr key={`${item.code}-${item.date_out}-${start + index}`}>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-[#323338] dark:text-slate-100">
                                            {item.date_out_label}
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <p className="font-medium text-[#323338] dark:text-slate-100">
                                                {item.job_no}
                                            </p>
                                            <p className="text-xs text-[#676879] dark:text-slate-400">
                                                {item.code}
                                                {item.job && item.job !== '—'
                                                    ? ` · ${item.job}`
                                                    : ''}
                                            </p>
                                        </td>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-[#40506b] dark:text-slate-300">
                                            {item.type}
                                        </td>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-right font-semibold tabular-nums text-[#0073ea] dark:text-sky-400">
                                            {formatPoints(item.points)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {items.length > DETAIL_PAGE_SIZE && (
                        <nav
                            className="mt-3 flex flex-col gap-2"
                            aria-label="Point details pagination"
                        >
                            <p className="whitespace-nowrap text-sm text-[#676879] dark:text-slate-400">
                                Showing{' '}
                                <span className="font-semibold text-[#323338] dark:text-white">
                                    {from}
                                </span>
                                {' to '}
                                <span className="font-semibold text-[#323338] dark:text-white">
                                    {to}
                                </span>
                                {' of '}
                                <span className="font-semibold text-[#323338] dark:text-white">
                                    {items.length}
                                </span>
                            </p>
                            <div className="flex flex-wrap items-center justify-end gap-1">
                                <button
                                    type="button"
                                    onClick={() =>
                                        setPage((value) => Math.max(1, value - 1))
                                    }
                                    disabled={currentPage === 1}
                                    className="inline-flex min-h-[2.25rem] items-center justify-center rounded-lg border border-[#e6e9ef] px-3 py-1 text-sm text-[#323338] disabled:cursor-not-allowed disabled:opacity-40 dark:border-[#2f3347] dark:text-slate-100"
                                >
                                    Previous
                                </button>
                                {Array.from({ length: pageCount }, (_, index) => {
                                    const number = index + 1;

                                    return (
                                        <button
                                            key={number}
                                            type="button"
                                            onClick={() => setPage(number)}
                                            aria-current={
                                                number === currentPage
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className={
                                                'inline-flex min-h-[2.25rem] min-w-[2.25rem] items-center justify-center rounded-lg px-2 py-1 text-sm ' +
                                                (number === currentPage
                                                    ? 'bg-[#0073ea] font-semibold text-white'
                                                    : 'border border-[#e6e9ef] text-[#323338] dark:border-[#2f3347] dark:text-slate-100')
                                            }
                                        >
                                            {number}
                                        </button>
                                    );
                                })}
                                <button
                                    type="button"
                                    onClick={() =>
                                        setPage((value) =>
                                            Math.min(pageCount, value + 1),
                                        )
                                    }
                                    disabled={currentPage === pageCount}
                                    className="inline-flex min-h-[2.25rem] items-center justify-center rounded-lg border border-[#e6e9ef] px-3 py-1 text-sm text-[#323338] disabled:cursor-not-allowed disabled:opacity-40 dark:border-[#2f3347] dark:text-slate-100"
                                >
                                    Next
                                </button>
                            </div>
                        </nav>
                    )}
                </div>
            )}
        </Modal>
    );
}

function PodiumCard({ row, topPoints, onOpen }) {
    const tone = podiumTone(row.rank);
    const width =
        topPoints > 0
            ? Math.max(12, Math.round((row.points / topPoints) * 100))
            : 0;

    return (
        <button
            type="button"
            onClick={() => onOpen(row)}
            className={
                'rounded-2xl border p-5 text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-md ' +
                tone.shell +
                ' ' +
                tone.order
            }
        >
            <div className="flex items-start justify-between gap-3">
                <span
                    className={
                        'inline-flex h-9 w-9 items-center justify-center rounded-full text-sm font-bold ' +
                        tone.badge
                    }
                >
                    {row.rank}
                </span>
                {row.rank === 1 && (
                    <TrophyIcon className="h-5 w-5 text-amber-500" aria-hidden />
                )}
            </div>
            <div className="mt-4 flex flex-col items-center text-center">
                <UserAvatar
                    user={row}
                    className="h-14 w-14 text-sm"
                    ringClassName="ring-2 ring-white dark:ring-slate-700"
                />
                <p className="mt-3 line-clamp-2 text-sm font-semibold text-[#323338] dark:text-white">
                    {row.name}
                </p>
                <p className="mt-0.5 text-xs uppercase tracking-wide text-[#676879] dark:text-slate-400">
                    {row.initials}
                </p>
                <p className="mt-3 text-3xl font-bold tabular-nums tracking-tight text-[#323338] dark:text-white">
                    {formatPoints(row.points)}
                </p>
                <p className="text-xs text-[#676879] dark:text-slate-400">
                    {row.revisions === 1
                        ? '1 revision'
                        : `${row.revisions} revisions`}
                </p>
                <div className="mt-4 h-1.5 w-full overflow-hidden rounded-full bg-white/80 dark:bg-slate-800">
                    <div
                        className={'h-full rounded-full ' + tone.bar}
                        style={{ width: `${width}%` }}
                    />
                </div>
            </div>
        </button>
    );
}

const TYPE_HEADER_TONES = {
    WD: 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-200',
    DA: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-200',
    SD: 'bg-orange-100 text-orange-800 dark:bg-orange-500/20 dark:text-orange-200',
    SK: 'bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-200',
    FX: 'bg-teal-100 text-teal-800 dark:bg-teal-500/20 dark:text-teal-200',
    VO: 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200',
    ID: 'bg-fuchsia-100 text-fuchsia-800 dark:bg-fuchsia-500/20 dark:text-fuchsia-200',
    PS: 'bg-pink-100 text-pink-800 dark:bg-pink-500/20 dark:text-pink-200',
    ST: 'bg-sky-100 text-sky-800 dark:bg-sky-500/20 dark:text-sky-200',
    OTHER: 'bg-slate-100 text-slate-700 dark:bg-slate-600/40 dark:text-slate-200',
};

function TypeCell({ count = 0, points = 0 }) {
    if (!count && !points) {
        return <span className="text-slate-300 dark:text-slate-600">—</span>;
    }

    return (
        <span className="inline-flex flex-col items-center leading-tight">
            <span className="text-[11px] text-[#94a3b8] dark:text-slate-500">
                {formatPoints(count)}
            </span>
            <span className="font-semibold tabular-nums text-[#323338] dark:text-slate-100">
                {formatPoints(points)}
            </span>
        </span>
    );
}

export default function Ranking({ ranking = null }) {
    const defaults = currentMonthRange();
    const from = ranking?.from ?? defaults.start;
    const to = ranking?.to ?? defaults.end;
    const rangeLabel = ranking?.label ?? `${from} – ${to}`;
    const rows = ranking?.ranking ?? [];
    const types = ranking?.types ?? [];

    const [startDate, setStartDate] = useState(from);
    const [endDate, setEndDate] = useState(to);

    useEffect(() => {
        setStartDate(from);
        setEndDate(to);
    }, [from, to]);

    const applyRange = (start, end) => {
        if (!start || !end) {
            return;
        }

        router.get(
            route('job.ranking', { from: start, to: end }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['ranking'],
            },
        );
    };

    const resetThisMonth = () => {
        const month = currentMonthRange();
        setStartDate(month.start);
        setEndDate(month.end);
        applyRange(month.start, month.end);
    };

    const isThisMonth =
        startDate === defaults.start && endDate === defaults.end;

    const topPoints = rows[0]?.points ?? 0;
    const podium = useMemo(() => rows.slice(0, 3), [rows]);
    const [selected, setSelected] = useState(null);

    return (
        <AuthenticatedLayout
            header={
                <div className="min-w-0">
                    <h2 className="text-xl font-semibold leading-tight text-[#323338] dark:text-white">
                        Ranking
                    </h2>
                    <p className="mt-1 text-sm text-[#676879] dark:text-[#94a3b8]">
                        Highest points per drafter using Scoring Rules.
                    </p>
                </div>
            }
        >
            <Head title="Ranking" />

            <div className="space-y-5">
                <div className="flex flex-col gap-3 rounded-2xl border border-[#e6e9ef] bg-white/90 p-4 shadow-sm backdrop-blur dark:border-[#2f3347] dark:bg-[#1a1b2e] sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p className="text-sm font-semibold text-[#323338] dark:text-slate-100">
                            {rangeLabel}
                        </p>
                        <p className="text-xs text-[#676879] dark:text-slate-400">
                            Defaults to this month. Revisions count by Date Out.
                            Total Points = revision count + Scoring Rules points.
                        </p>
                    </div>
                    <div className="flex w-full flex-col gap-2 sm:w-auto sm:min-w-[22rem] sm:flex-row sm:items-center">
                        <DateRangePicker
                            id="ranking-date-range"
                            className="w-full flex-1"
                            startDate={startDate}
                            endDate={endDate}
                            placeholder="Select start and end date"
                            onChange={({ start, end }) => {
                                setStartDate(start);
                                setEndDate(end);
                                if (start && end) {
                                    applyRange(start, end);
                                }
                            }}
                        />
                        <button
                            type="button"
                            onClick={resetThisMonth}
                            disabled={isThisMonth}
                            className="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-2 text-xs font-medium text-slate-600 transition hover:bg-slate-50 disabled:cursor-default disabled:opacity-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800"
                            aria-label="Jump to this month"
                        >
                            <FunnelIcon className="h-3.5 w-3.5" aria-hidden />
                            This month
                        </button>
                    </div>
                </div>

                {rows.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-[#d5dbe7] bg-white px-6 py-20 text-center dark:border-[#2f3347] dark:bg-[#1a1b2e]">
                        <TrophyIcon className="h-10 w-10 text-slate-300 dark:text-slate-600" />
                        <p className="text-sm font-medium text-[#323338] dark:text-slate-200">
                            No ranked drafters for {rangeLabel}
                        </p>
                        <p className="max-w-md text-sm text-[#676879] dark:text-slate-400">
                            Points come from revision types (WD, DA, SD, …)
                            matched to Scoring Rules.
                        </p>
                    </div>
                ) : (
                    <>
                        <div className="grid gap-4 md:grid-cols-3">
                            {podium.map((row) => (
                                <PodiumCard
                                    key={row.user_id}
                                    row={row}
                                    topPoints={topPoints}
                                    onOpen={setSelected}
                                />
                            ))}
                        </div>

                        <div className="overflow-hidden rounded-2xl border border-[#e6e9ef] bg-white shadow-sm dark:border-[#2f3347] dark:bg-[#1a1b2e]">
                            <div className="flex items-center justify-between border-b border-[#e6e9ef] px-4 py-3 dark:border-[#2f3347]">
                                <p className="text-sm font-semibold text-[#323338] dark:text-slate-100">
                                    Full standings
                                </p>
                                <p className="text-xs text-[#676879] dark:text-slate-400">
                                    {rows.length === 1
                                        ? '1 drafter'
                                        : `${rows.length} drafters`}
                                </p>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="min-w-full border-collapse text-left text-sm">
                                    <thead className="bg-[#f7f9fc] text-[11px] uppercase tracking-wide text-[#676879] dark:bg-[#151622] dark:text-slate-400">
                                        <tr>
                                            <th className="whitespace-nowrap px-3 py-2.5 font-semibold">
                                                Drafter
                                            </th>
                                            <th className="whitespace-nowrap px-2 py-2.5 font-semibold">
                                                Initials
                                            </th>
                                            {types.map((type) => (
                                                <th
                                                    key={type}
                                                    className="px-2 py-2.5 text-center font-semibold"
                                                >
                                                    <span
                                                        className={
                                                            'inline-flex min-w-[2.25rem] items-center justify-center rounded px-1.5 py-0.5 ' +
                                                            (TYPE_HEADER_TONES[
                                                                type
                                                            ] ??
                                                                TYPE_HEADER_TONES.OTHER)
                                                        }
                                                    >
                                                        {type}
                                                    </span>
                                                </th>
                                            ))}
                                            <th className="whitespace-nowrap bg-sky-50 px-3 py-2.5 text-center font-semibold text-sky-800 dark:bg-sky-500/10 dark:text-sky-200">
                                                Total Points
                                            </th>
                                            <th className="whitespace-nowrap px-3 py-2.5 text-center font-semibold text-rose-600 dark:text-rose-300">
                                                Ranking
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-[#eef1f6] dark:divide-[#2f3347]">
                                        {rows.map((row) => (
                                            <tr
                                                key={row.user_id}
                                                className="cursor-pointer transition hover:bg-[#f7f9fc] dark:hover:bg-[#151622]"
                                                onClick={() => setSelected(row)}
                                            >
                                                <td className="whitespace-nowrap px-3 py-2.5 font-semibold text-[#323338] dark:text-slate-100">
                                                    {row.name}
                                                </td>
                                                <td className="whitespace-nowrap px-2 py-2.5 text-[#676879] dark:text-slate-400">
                                                    {row.initials}
                                                </td>
                                                {types.map((type) => (
                                                    <td
                                                        key={`${row.user_id}-${type}`}
                                                        className="px-2 py-2 text-center"
                                                    >
                                                        <TypeCell
                                                            count={
                                                                row.counts?.[
                                                                    type
                                                                ] ?? 0
                                                            }
                                                            points={
                                                                row.breakdown?.[
                                                                    type
                                                                ] ?? 0
                                                            }
                                                        />
                                                    </td>
                                                ))}
                                                <td className="whitespace-nowrap bg-sky-50/80 px-3 py-2.5 text-center text-base font-bold tabular-nums text-[#0073ea] dark:bg-sky-500/5 dark:text-sky-300">
                                                    {formatPoints(row.points)}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-2.5 text-center text-base font-bold tabular-nums text-rose-600 dark:text-rose-300">
                                                    {row.rank}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </>
                )}
            </div>

            <PointsDetailModal
                row={selected}
                onClose={() => setSelected(null)}
            />
        </AuthenticatedLayout>
    );
}
