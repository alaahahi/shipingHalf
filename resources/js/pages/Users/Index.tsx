import { router, useForm, usePage } from '@inertiajs/react';
import { Edit2, KeyRound, Plus, Trash2, UserCog, X } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../components/AppLayout';
import { Button, Mono } from '../../components/UI';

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
        <div className="scrim" onClick={onClose}>
            <div className="modal max-w-md p-6" onClick={e => e.stopPropagation()}>
                <div className="mb-5 flex items-center justify-between">
                    <h2 className="modal-title">
                        {mode === 'create' ? 'إضافة مستخدم جديد' : 'تعديل المستخدم'}
                    </h2>
                    <button onClick={onClose} className="ibtn" aria-label="إغلاق النافذة"><X size={18}/></button>
                </div>

                <form onSubmit={submit} className="space-y-4">
                    <div>
                        <label className="field-label">الاسم</label>
                        <input
                            value={data.name}
                            onChange={e => setData('name', e.target.value)}
                            className="input"
                            placeholder="اسم المستخدم"
                        />
                        {errors.name && <p className="mt-1 text-xs text-red-600">{errors.name}</p>}
                    </div>

                    <div>
                        <label className="field-label">البريد الإلكتروني</label>
                        <input
                            type="email"
                            value={data.email}
                            onChange={e => setData('email', e.target.value)}
                            className="input"
                            placeholder="email@example.com"
                            dir="ltr"
                        />
                        {errors.email && <p className="mt-1 text-xs text-red-600">{errors.email}</p>}
                    </div>

                    <div>
                        <label className="field-label !flex items-center gap-1.5">
                            <KeyRound size={14}/>
                            {mode === 'edit' ? 'كلمة مرور جديدة (اتركها فارغة للإبقاء)' : 'كلمة المرور'}
                        </label>
                        <input
                            type="password"
                            value={data.password}
                            onChange={e => setData('password', e.target.value)}
                            className="input"
                            placeholder="••••••••"
                            dir="ltr"
                        />
                        {errors.password && <p className="mt-1 text-xs text-red-600">{errors.password}</p>}
                    </div>

                    <div>
                        <label className="field-label">تأكيد كلمة المرور</label>
                        <input
                            type="password"
                            value={data.password_confirmation}
                            onChange={e => setData('password_confirmation', e.target.value)}
                            className="input"
                            placeholder="••••••••"
                            dir="ltr"
                        />
                    </div>

                    <div className="flex justify-end gap-3 pt-2">
                        <button type="button" onClick={onClose} className="btn btn-ghost">إلغاء</button>
                        <button type="submit" disabled={processing} className="btn btn-primary">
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
                <Button type="button" onClick={() => setModal({ mode: 'create' })}><Plus size={17}/> مستخدم جديد</Button>
            }
        >
            <div className="card overflow-hidden">
                {users.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 py-16 text-slate-400">
                        <UserCog size={40} className="opacity-30"/>
                        <p className="text-sm">لا يوجد مستخدمون</p>
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className="px-5 py-4">الاسم</th>
                                    <th className="px-5 py-4">البريد الإلكتروني</th>
                                    <th className="px-5 py-4">تاريخ الإنشاء</th>
                                    <th className="px-5 py-4">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.map(user => (
                                    <tr key={user.id}>
                                        <td className="px-5 py-4">
                                            <div className="flex items-center gap-3">
                                                <Mono name={user.name} round/>
                                                <span className="font-semibold">
                                                    {user.name}
                                                    {user.id === currentUserId && (
                                                        <span className="pill pill-accent ms-2">أنت</span>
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
                                                    className="ibtn ibtn-accent"
                                                    title="تعديل"
                                                >
                                                    <Edit2 size={15}/>
                                                </button>
                                                {user.id !== currentUserId && (
                                                    <button
                                                        onClick={() => deleteUser(user)}
                                                        className="ibtn ibtn-bad"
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
