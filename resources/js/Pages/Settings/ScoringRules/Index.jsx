import FlashNoticeModal from '@/Components/FlashNoticeModal';
import PrimaryButton from '@/Components/PrimaryButton';
import WorkflowSettingsLayout from '@/Layouts/WorkflowSettingsLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const FLASH_MESSAGES = {
    'scoring-rules-updated': 'Scoring rules saved.',
};

export default function ScoringRulesIndex({ rules: initialRules = [] }) {
    const { flash } = usePage().props;
    const [rows, setRows] = useState(initialRules);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        setRows(initialRules);
    }, [initialRules]);

    const dirty = useMemo(() => {
        return rows.some((row, index) => {
            const original = initialRules[index];
            if (!original || original.id !== row.id) {
                return true;
            }
            return Number(original.points) !== Number(row.points);
        });
    }, [rows, initialRules]);

    const setPoints = (id, value) => {
        const next = value === '' ? '' : Math.max(0, Number(value) || 0);
        setRows((current) =>
            current.map((row) =>
                row.id === id ? { ...row, points: next } : row,
            ),
        );
    };

    const save = (event) => {
        event.preventDefault();
        setProcessing(true);
        router.put(
            route('settings.scoring-rules.update'),
            {
                rules: rows.map((row) => ({
                    id: row.id,
                    points: Number(row.points) || 0,
                })),
            },
            {
                preserveScroll: true,
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <WorkflowSettingsLayout
            moduleKey="scoring-rules"
            header={
                <h2 className="text-xl font-semibold leading-tight text-[#323338] dark:text-white">
                    Scoring Rules
                </h2>
            }
        >
            <Head title="Scoring Rules" />
            <FlashNoticeModal messages={FLASH_MESSAGES} />

            <form onSubmit={save} className="space-y-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <p className="max-w-2xl text-sm text-[#676879] dark:text-slate-400">
                        Points awarded by job/revision type. Admins can update
                        these values anytime. Changes apply to future scoring
                        calculations that use these rules.
                    </p>
                    <PrimaryButton
                        type="submit"
                        disabled={processing || !dirty}
                        className="shrink-0"
                    >
                        {processing ? 'Saving…' : 'Save points'}
                    </PrimaryButton>
                </div>

                {flash?.status === 'scoring-rules-updated' && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-950/40 dark:text-emerald-200">
                        Scoring rules saved.
                    </div>
                )}

                <div className="overflow-hidden rounded-2xl border border-[#e6e9ef] bg-white shadow-sm dark:border-[#2f3347] dark:bg-[#1a1b2e]">
                    <table className="min-w-full divide-y divide-[#e6e9ef] text-left text-sm dark:divide-[#2f3347]">
                        <thead className="bg-[#e8f1fb] dark:bg-[#151622]">
                            <tr>
                                <th className="px-4 py-3 text-[11px] font-semibold uppercase tracking-wide text-[#323338] dark:text-slate-300">
                                    Type
                                </th>
                                <th className="px-4 py-3 text-[11px] font-semibold uppercase tracking-wide text-[#323338] dark:text-slate-300">
                                    Points
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-[#e6e9ef] dark:divide-[#2f3347]">
                            {rows.map((row) => (
                                <tr key={row.id}>
                                    <td className="px-4 py-3 font-semibold text-[#323338] dark:text-slate-100">
                                        {row.type}
                                    </td>
                                    <td className="px-4 py-3">
                                        <input
                                            type="number"
                                            min="0"
                                            max="9999"
                                            step="1"
                                            value={row.points}
                                            onChange={(event) =>
                                                setPoints(
                                                    row.id,
                                                    event.target.value,
                                                )
                                            }
                                            className="w-28 rounded-lg border border-[#c5c7d0] bg-white px-3 py-2 text-sm font-medium text-[#323338] shadow-sm focus:border-[#0073ea] focus:outline-none focus:ring-1 focus:ring-[#0073ea] dark:border-[#2f3347] dark:bg-[#151622] dark:text-slate-100"
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </form>
        </WorkflowSettingsLayout>
    );
}
