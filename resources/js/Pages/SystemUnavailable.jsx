import AppLogo from '@/Components/AppLogo';
import ThemeToggle from '@/Components/ThemeToggle';
import { Head, Link, usePage } from '@inertiajs/react';

export default function SystemUnavailable({ authenticated = false }) {
    const { logo_url: logoUrl } = usePage().props;

    return (
        <>
            <Head title="Unavailable" />
            <div className="relative flex min-h-screen flex-col items-center justify-center bg-slate-50 px-6 dark:bg-slate-950">
                <div className="absolute right-4 top-4">
                    <ThemeToggle />
                </div>
                <div className="w-full max-w-md text-center">
                    <div className="mb-8 flex justify-center">
                        <AppLogo
                            logoUrl={logoUrl}
                            alt="Bluinq"
                            className="block h-auto max-h-12 w-auto object-contain"
                            fallback={
                                <span className="text-2xl font-extrabold tracking-tight text-[#0094FF]">
                                    Bluinq
                                </span>
                            }
                        />
                    </div>
                    <h1 className="text-2xl font-semibold text-slate-900 dark:text-white">
                        System temporarily unavailable
                    </h1>
                    <p className="mt-3 text-sm text-slate-600 dark:text-slate-400">
                        Access is limited right now. Please try again later or
                        contact an administrator.
                    </p>
                    {authenticated ? (
                        <Link
                            href={route('logout')}
                            method="post"
                            as="button"
                            className="mt-8 inline-flex items-center justify-center rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-white"
                        >
                            Log out
                        </Link>
                    ) : (
                        <Link
                            href={route('login')}
                            className="mt-8 inline-flex items-center justify-center rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-white"
                        >
                            Back to sign in
                        </Link>
                    )}
                </div>
            </div>
        </>
    );
}
