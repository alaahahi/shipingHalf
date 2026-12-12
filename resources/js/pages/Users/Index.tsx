import { router, useForm, usePage } from '@inertiajs/react';
import { Edit2, KeyRound, Plus, Trash2, UserCog, X } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../components/AppLayout';

interface User {
    id: number;
    name: string;
    email: string;
    created_at: string;
}

interface Props {
    users: User[];
}

function UserModal({
    mode,
    user,
    onClose,
}: {
    mode: 'create' | 'edit';
    user?: User;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        password: '',
        password_confirmation: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (mode === 'create') {
            post('/users', {
                onSuccess: () => { reset(); onClose(); },
            });
        } else {
            put(`/users/${user!.id}`, {
                onSuccess: () => { reset(); onClose(); },
            });
        }
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onClick={onClose}>
            <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl dark:bg-slate-900" onClick={e => e.stopPropagation()}>
                <div className="mb-5 flex items-center justify-between">
                    <h2 className="text-lg font-black text-slate-900 dark:text-white">
                        {mode === 'create' ? 'إضافة مستخدم جديد' : 'تعديل المستخدم'}
                    </h2>
                    <button onClick={onClose} className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800"><X size={18}/></button>
                </div>

                <form onSubmit={submit} className="space-y-4" dir="rtl">
                    <div>
                        <label className="mb-1.5 block text-sm font-bold text-slate-700 dark:text-slate-300">الاسم</label>
                        <input
                            value={data.name}
                            onChange={e => setData('name', e.target.value)}
                            className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            placeholder="اسم المستخدم"
                        />
                        {errors.name && <p className="mt-1 text-xs text-red-600">{errors.name}</p>}
                    </div>

                    <div>
                        <label className="mb-1.5 block text-sm font-bold text-slate-700 dark:text-slate-300">البريد الإلكتروني</label>
                        <input
                            type="email"
                            value={data.email}
                            onChange={e => setData('email', e.target.value)}
                            className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            placeholder="email@example.com"
                            dir="ltr"
                        />
                        {errors.email && <p className="mt-1 text-xs text-red-600">{errors.email}</p>}
                    </div>

                    <div>
                        <label className="mb-1.5 flex items-center gap-1.5 text-sm font-bold text-slate-700 dark:text-slate-300">
                            <KeyRound size={14}/>
                            {mode === 'edit' ? 'كلمة مرور جديدة (اتركها فارغة للإبقاء)' : 'كلمة المرور'}
                        </label>
                        <input
                            type="password"
                            value={data.password}
                            onChange={e => setData('password', e.target.value)}
                            className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            placeholder="••••••••"
                            dir="ltr"
                        />
                        {errors.password && <p className="mt-1 text-xs text-red-600">{errors.password}</p>}
                    </div>

                    <div>
                        <label className="mb-1.5 block text-sm font-bold text-slate-700 dark:text-slate-300">تأكيد كلمة المرور</label>
                        <input
                            type="password"
                            value={data.password_confirmation}
                            onChange={e => setData('password_confirmation', e.target.value)}
                            className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            placeholder="••••••••"
                            dir="ltr"
                        />
                    </div>

                    <div className="flex justify-end gap-3 pt-2">
                        <button type="button" onClick={onClose} className="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">إلغاء</button>
                        <button type="submit" disabled={processing} className="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-indigo-700 disabled:opacity-60">
                            {processing ? 'جارٍ الحفظ…' : mode === 'create' ? 'إنشاء' : 'حفظ'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}

export default function UsersIndex({ users }: Props) {
    const { props } = usePage<{ auth?: { user: { id: number } | null } }>();
    const currentUserId = (props.auth?.user as any)?.id;
    const [modal, setModal] = useState<null | { mode: 'create' } | { mode: 'edit'; user: User }>(null);

    const deleteUser = (user: User) => {
        if (!confirm(`حذف المستخدم "${user.name}" نهائياً؟`)) return;
        router.delete(`/users/${user.id}`, { preserveScroll: true });
    };

    const fmt = (iso: string) => new Date(iso).toLocaleDateString('ar', { year: 'numeric', month: 'short', day: 'numeric' });

    return (
        <AppLayout
            title="إدارة المستخدمين"
            description="إضافة وتعديل وحذف حسابات المستخدمين"
            action={
                <button
                    onClick={() => setModal({ mode: 'create' })}
                    className="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-indigo-700"
                >
                    <Plus size={16}/> مستخدم جديد
                </button>
            }
        >
            <div className="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                {users.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 py-16 text-slate-400">
                        <UserCog size={40} className="opacity-30"/>
                        <p className="text-sm">لا يوجد مستخدمون</p>
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm" dir="rtl">
                            <thead>
                                <tr className="border-b border-slate-100 dark:border-slate-800">
                                    <th className="px-5 py-4 text-right font-bold text-slate-500 dark:text-slate-400">الاسم</th>
                                    <th className="px-5 py-4 text-right font-bold text-slate-500 dark:text-slate-400">البريد الإلكتروني</th>
                                    <th className="px-5 py-4 text-right font-bold text-slate-500 dark:text-slate-400">تاريخ الإنشاء</th>
                                    <th className="px-5 py-4 text-left font-bold text-slate-500 dark:text-slate-400">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.map((user, i) => (
                                    <tr key={user.id} className={`border-b border-slate-100 transition hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50 ${i === users.length - 1 ? 'border-0' : ''}`}>
                                        <td className="px-5 py-4">
                                            <div className="flex items-center gap-3">
                                                <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-sm font-black text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">
                                                    {user.name.charAt(0)}
                                                </span>
                                                <span className="font-bold text-slate-900 dark:text-white">
                                                    {user.name}
                                                    {user.id === currentUserId && (
                                                        <span className="mr-2 rounded-full bg-indigo-100 px-2 py-0.5 text-[10px] font-black text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300">أنت</span>
                                                    )}
                                                </span>
                                            </div>
                                        </td>
                                        <td className="px-5 py-4 text-slate-600 dark:text-slate-300" dir="ltr">{user.email}</td>
                                        <td className="px-5 py-4 text-slate-500 dark:text-slate-400">{fmt(user.created_at)}</td>
                                        <td className="px-5 py-4">
                                            <div className="flex items-center justify-end gap-2">
                                                <button
                                                    onClick={() => setModal({ mode: 'edit', user })}
                                                    className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-indigo-600 dark:hover:bg-slate-800"
                                                    title="تعديل"
                                                >
                                                    <Edit2 size={15}/>
                                                </button>
                                                {user.id !== currentUserId && (
                                                    <button
                                                        onClick={() => deleteUser(user)}
                                                        className="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950"
                                                        title="حذف"
                                                    >
                                                        <Trash2 size={15}/>
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {modal && (
                <UserModal
                    mode={modal.mode}
                    user={modal.mode === 'edit' ? modal.user : undefined}
                    onClose={() => setModal(null)}
                />
            )}
        </AppLayout>
    );
}
