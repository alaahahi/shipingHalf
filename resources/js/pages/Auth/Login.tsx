import { Form, Head } from '@inertiajs/react';

export default function Login() {
    return (
        <div dir="rtl" className="flex min-h-screen items-center justify-center bg-slate-100 p-4 dark:bg-slate-950">
            <Head title="تسجيل الدخول"/>
            <div className="w-full max-w-md">
                <div className="mb-8 text-center">
                    <div className="mb-4 inline-flex size-16 items-center justify-center rounded-2xl bg-indigo-600 text-white shadow-lg">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} className="size-8">
                            <rect x={2} y={7} width={20} height={14} rx={2}/>
                            <path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>
                        </svg>
                    </div>
                    <h1 className="text-2xl font-black text-slate-900 dark:text-white">تسجيل الدخول</h1>
                    <p className="mt-1 text-sm text-slate-500">نظام إدارة اللوجستيات</p>
                </div>
                <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <Form action="/login" method="post">
                        {({ processing, errors }) => (
                            <div className="space-y-4">
                                <label className="block">
                                    <span className="mb-1.5 block text-xs font-bold text-slate-600 dark:text-slate-300">البريد الإلكتروني</span>
                                    <input name="email" type="email" required autoFocus className="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm outline-none focus:border-indigo-600 dark:border-slate-600 dark:bg-slate-800 dark:text-white"/>
                                    {errors.email && <p className="mt-1 text-xs text-red-600">{errors.email}</p>}
                                </label>
                                <label className="block">
                                    <span className="mb-1.5 block text-xs font-bold text-slate-600 dark:text-slate-300">كلمة المرور</span>
                                    <input name="password" type="password" required className="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm outline-none focus:border-indigo-600 dark:border-slate-600 dark:bg-slate-800 dark:text-white"/>
                                </label>
                                <label className="flex cursor-pointer items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                    <input name="remember" type="checkbox" className="h-4 w-4 rounded border-slate-300"/>
                                    تذكرني
                                </label>
                                <button disabled={processing} className="w-full rounded-xl bg-indigo-600 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-700 disabled:opacity-50">
                                    {processing ? 'جارٍ الدخول...' : 'دخول'}
                                </button>
                            </div>
                        )}
                    </Form>
                </div>
                <p className="mt-4 text-center text-xs text-slate-400">
                    admin@haulauto.local · كلمة المرور الافتراضية: password
                </p>
            </div>
        </div>
    );
}
