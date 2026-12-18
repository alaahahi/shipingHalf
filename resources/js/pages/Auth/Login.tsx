import { Form, Head, usePage } from '@inertiajs/react';
import { Boxes } from 'lucide-react';
import { Button } from '../../components/UI';

export default function Login() {
    const { props } = usePage<{ branding?: { app_name?: string; logo_url?: string | null } }>();
    const appName = props.branding?.app_name || 'هاف أوتو';

    return (
        <div className="grid min-h-screen place-items-center p-5">
            <Head title="تسجيل الدخول"/>
            <div className="auth-card page-enter">
                <div className="mb-5 flex items-center gap-2.5 text-[21px] font-bold text-[var(--ink)]">
                    <span className="brand-mark">{props.branding?.logo_url ? <img src={props.branding.logo_url} alt={`شعار ${appName}`}/> : <Boxes size={20}/>}</span>
                    {appName}
                </div>
                <h1 className="text-[26px] font-semibold leading-tight">تسجيل الدخول</h1>
                <p className="mb-5 mt-1.5 text-slate-500 dark:text-slate-400">نظام إدارة اللوجستيات</p>
                <Form action="/login" method="post">
                    {({ processing, errors }) => (
                        <div className="space-y-4">
                            <label className="block">
                                <span className="field-label">البريد الإلكتروني</span>
                                <input name="email" type="email" required autoFocus dir="ltr" className="input"/>
                                {errors.email && <p className="mt-1 text-xs text-red-600">{errors.email}</p>}
                            </label>
                            <label className="block">
                                <span className="field-label">كلمة المرور</span>
                                <input name="password" type="password" required dir="ltr" className="input"/>
                            </label>
                            <label className="flex cursor-pointer items-center gap-2 text-sm">
                                <input name="remember" type="checkbox"/>
                                تذكرني
                            </label>
                            <Button disabled={processing} className="w-full">{processing ? 'جارٍ الدخول...' : 'دخول'}</Button>
                        </div>
                    )}
                </Form>
                <p className="mt-4 text-center text-xs text-slate-400">
                    admin@haulauto.local · كلمة المرور الافتراضية: password
                </p>
            </div>
        </div>
    );
}
